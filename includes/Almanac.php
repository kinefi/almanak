<?php

declare(strict_types=1);

namespace Almanak;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An almanac is an ordinary post in the "Almanak" category. That keeps the site's addresses, theme, search,
 * feeds and statistics working for it; this class adds what sets it apart.
 */
final class Almanac {
	public const IN_HOME  = 'almanak_in_home';
	public const STYLE    = 'almanak_style';
	public const CATEGORY = 'almanak_category';
	public const PAGE     = 'almanak_page';
	public const VERSION  = 'almanak_db';
	public const META     = [ 'almanak_year', 'almanak_period', 'almanak_publisher', 'almanak_kicker', 'almanak_style' ];

	/** Whether the page being shown is the home page, whose post lists leave almanacs out. */
	private bool $front = false;

	public function register(): void {
		add_action( 'init', [ $this, 'register_meta' ] );
		add_action( 'init', [ $this, 'setup' ], 20 );
		add_action( 'admin_init', [ $this, 'register_setting' ] );
		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_filter( 'parent_file', [ $this, 'parent_file' ] );
		add_filter( 'submenu_file', [ $this, 'submenu_file' ] );
		add_action( 'admin_footer-edit.php', [ $this, 'list_buttons' ] );
		add_action( 'pre_get_posts', [ $this, 'leave_out_of_home' ] );
		add_filter( 'default_content', [ $this, 'start' ], 10, 2 );
		add_action( 'template_redirect', [ $this, 'redirect_old_address' ], 1 );
	}

	public static function category(): int {
		return (int) get_option( self::CATEGORY );
	}

	/** The almanac category and its subcategories. */
	public static function categories(): array {
		$id       = self::category();
		$children = $id ? get_term_children( $id, 'category' ) : [];
		return $id ? array_merge( [ $id ], is_array( $children ) ? array_map( 'intval', $children ) : [] ) : [];
	}

	public static function is( int $post_id ): bool {
		return 'post' === get_post_type( $post_id ) && self::category() > 0 && has_category( self::categories(), $post_id );
	}

	/** Whether a single almanac is being shown. */
	public static function viewing(): bool {
		return is_singular( 'post' ) && self::is( (int) get_queried_object_id() );
	}

	/** Almanacs matching the extra query arguments. */
	public static function find( array $args = [] ): array {
		return get_posts( $args + [ 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => -1, 'category__in' => self::categories() ] );
	}

	/** Address of the directory page. */
	public static function directory_url(): string {
		$page = (int) get_option( self::PAGE );
		return $page && 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : (string) get_category_link( self::category() );
	}

	public function register_meta(): void {
		foreach ( self::META as $key ) {
			register_post_meta(
				'post',
				$key,
				[
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => static fn( bool $allowed, string $meta, int $post_id ): bool => current_user_can( 'edit_post', $post_id ),
				]
			);
		}
	}

	/** Creates the category and the directory page once, and turns almanacs of earlier versions into posts. */
	public function setup(): void {
		if ( ! term_exists( self::category(), 'category' ) ) {
			$term = term_exists( 'almanak', 'category' ) ?: wp_insert_term( __( 'Almanak', 'almanak' ), 'category', [ 'slug' => 'almanak' ] );
			if ( is_wp_error( $term ) ) {
				return;
			}
			update_option( self::CATEGORY, (int) $term['term_id'] );
		}
		if ( '2' === get_option( self::VERSION ) ) {
			return;
		}
		update_option( self::VERSION, '2' );

		if ( ! get_page_by_path( 'almanaklar' ) ) {
			$page = wp_insert_post(
				[
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => 'almanaklar',
					'post_title'   => __( 'Almanaklar', 'almanak' ),
					'post_content' => '<!-- wp:almanak/directory /-->',
				]
			);
			update_option( self::PAGE, (int) $page );
		} else {
			update_option( self::PAGE, (int) get_page_by_path( 'almanaklar' )->ID );
		}
		$this->migrate();
		// The old type's addresses must not shadow the directory page.
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Versions before 0.4.0 kept almanacs as their own post type. Only the type and, on a clash, the slug are
	 * written directly, so that saving cannot filter the content.
	 */
	private function migrate(): void {
		global $wpdb;
		foreach ( $wpdb->get_results( "SELECT ID, post_name, post_status FROM {$wpdb->posts} WHERE post_type = 'almanak'" ) as $row ) {
			$id   = (int) $row->ID;
			$slug = '' === $row->post_name ? '' : wp_unique_post_slug( $row->post_name, $id, $row->post_status, 'post', 0 );
			$wpdb->update( $wpdb->posts, [ 'post_type' => 'post', 'post_name' => $slug ], [ 'ID' => $id ] );
			clean_post_cache( $id );
			$categories = array_diff( wp_get_post_categories( $id ), [ (int) get_option( 'default_category' ) ] );
			wp_set_post_categories( $id, array_merge( $categories, [ self::category() ] ) );
		}
	}

	/** Old /almanak/name/ addresses lead to the post. */
	public function redirect_old_address(): void {
		$path = (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only matched against a pattern.
		if ( preg_match( '~/almanak/([^/]+)/?$~', $path, $m ) ) {
			$found = self::find( [ 'name' => sanitize_title( $m[1] ), 'numberposts' => 1 ] );
			// Not only on "not found": a media file of the same name would otherwise answer this address.
			if ( $found && get_queried_object_id() !== $found[0]->ID ) {
				wp_safe_redirect( get_permalink( $found[0] ), 301 );
				exit;
			}
		}
	}

	/** Lists on the home page leave almanacs out unless the setting says otherwise. */
	public function leave_out_of_home( \WP_Query $query ): void {
		if ( is_admin() ) {
			return;
		}
		if ( $query->is_main_query() ) {
			$this->front = $query->is_home() || ( (int) $query->get( 'page_id' ) && (int) $query->get( 'page_id' ) === (int) get_option( 'page_on_front' ) );
		}
		if ( ! $this->front || $query->is_feed() || get_option( self::IN_HOME ) || ! self::category() ) {
			return;
		}
		// Leave queries alone that ask for particular posts or categories, the almanac directory among them.
		foreach ( [ 'p', 'name', 'page_id', 'pagename', 'post__in', 'cat', 'category_name', 'category__in', 'category__and', 'tax_query' ] as $key ) {
			if ( $query->get( $key ) ) {
				return;
			}
		}
		if ( in_array( $query->get( 'post_type' ), [ '', 'post' ], true ) ) {
			$query->set( 'category__not_in', array_merge( (array) $query->get( 'category__not_in' ), self::categories() ) );
		}
	}

	/** Admin address of the post list limited to almanacs; empty until the category exists. */
	private static function list_file(): string {
		$term = get_term( self::category(), 'category' );
		return $term instanceof \WP_Term ? 'edit.php?category_name=' . $term->slug : '';
	}

	/** One "Almanaklar" entry under Posts; adding and uploading are buttons on that list. */
	public function menu(): void {
		$list = self::list_file();
		if ( '' !== $list ) {
			add_submenu_page( 'edit.php', __( 'Almanaklar', 'almanak' ), __( 'Almanaklar', 'almanak' ), 'edit_posts', $list );
		}
	}

	/** Whether the current admin screen belongs to the almanacs: their list, the upload page or one of them. */
	private static function in_admin_section(): bool {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only decides what is highlighted.
		return match ( $pagenow ) {
			'edit.php'     => self::is_list(),
			'admin.php'    => HtmlImport::PAGE === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ),
			'post-new.php' => ! empty( $_GET['almanak'] ),
			'post.php'     => self::is( absint( $_GET['post'] ?? 0 ) ),
			default        => false,
		};
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/** Whether the post list is limited to almanacs, by the menu link or by the category filter. */
	private static function is_list(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Compared only.
		$term = get_term( self::category(), 'category' );
		return $term instanceof \WP_Term && 'post' === ( $_GET['post_type'] ?? 'post' )
			&& ( ( $_GET['category_name'] ?? '' ) === $term->slug || (int) ( $_GET['cat'] ?? 0 ) === $term->term_id );
		// phpcs:enable
	}

	public function parent_file( ?string $file ): ?string {
		global $pagenow, $plugin_page;
		if ( ! self::in_admin_section() ) {
			return $file;
		}
		if ( 'admin.php' === $pagenow ) {
			// The upload page is registered as hidden; without this WordPress looks its parent up again and finds none.
			$plugin_page = self::list_file(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		return 'edit.php';
	}

	public function submenu_file( ?string $file ): ?string {
		return self::in_admin_section() ? self::list_file() : $file;
	}

	/**
	 * The almanac list gets its own heading and "Almanak Ekle" / "Almanak Yükle" buttons in place of "Add Post".
	 * WordPress has no hook for the buttons beside the heading, so they are set in the page.
	 */
	public function list_buttons(): void {
		if ( ! self::is_list() ) {
			return;
		}
		$data = [
			'title'  => __( 'Almanaklar', 'almanak' ),
			'add'    => __( 'Almanak Ekle', 'almanak' ),
			'addUrl' => admin_url( 'post-new.php?almanak=1' ),
			'upload' => current_user_can( 'unfiltered_html' ) ? __( 'Almanak Yükle', 'almanak' ) : '',
			'upUrl'  => admin_url( 'admin.php?page=' . HtmlImport::PAGE ),
		];
		wp_print_inline_script_tag(
			'( ( d ) => {'
			. 'const h = document.querySelector( ".wrap .wp-heading-inline" ); if ( ! h ) { return; }'
			. 'h.textContent = d.title;'
			. 'let add = document.querySelector( ".wrap .page-title-action" );'
			. 'if ( ! add ) { add = document.createElement( "a" ); add.className = "page-title-action"; h.after( add ); }'
			. 'add.href = d.addUrl; add.textContent = d.add;'
			. 'if ( d.upload ) { const up = add.cloneNode(); up.href = d.upUrl; up.textContent = d.upload; add.after( " ", up ); }'
			. '} )( ' . wp_json_encode( $data, JSON_HEX_TAG ) . ' );'
		);
	}

	/** "Almanak Ekle" opens a post in the category, with the sections already in place. */
	public function start( string $content, \WP_Post $post ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only fills the new draft that core is creating.
		if ( 'post' !== $post->post_type || empty( $_GET['almanak'] ) ) {
			return $content;
		}
		wp_set_post_categories( $post->ID, [ self::category() ] );
		return self::markup( self::skeleton() );
	}

	/** Block markup of an empty template. */
	public static function markup( array $blocks ): string {
		$out = '';
		foreach ( $blocks as $block ) {
			$name  = str_replace( 'core/', '', $block[0] );
			$head  = '<!-- wp:' . $name . ( empty( $block[1] ) ? '' : ' ' . serialize_block_attributes( $block[1] ) );
			$inner = 'paragraph' === $name ? "<p></p>\n" : self::markup( $block[2] ?? [] );
			$out  .= '' === $inner ? $head . " /-->\n" : $head . " -->\n" . $inner . '<!-- /wp:' . $name . " -->\n";
		}
		return $out;
	}

	/** Sections a new almanac starts with. Any of them can be renamed, moved or removed. */
	public static function skeleton(): array {
		$section = static fn( string $label, string $nav, string $title, array $inner ): array => [
			'almanak/section',
			[ 'label' => $label, 'navLabel' => $nav, 'title' => $title ],
			$inner,
		];
		$text = [ 'core/paragraph', [] ];

		return [
			$section( __( 'Sunuş / Editoryal Giriş', 'almanak' ), __( 'Sunuş', 'almanak' ), '', [ $text, [ 'almanak/reading', [] ] ] ),
			$section( __( 'Bölüm I', 'almanak' ), __( 'Sayısal Bilanço', 'almanak' ), __( 'Sayısal ve Sınıfsal Bilanço', 'almanak' ), [ $text, [ 'almanak/stats', [] ], [ 'almanak/table', [] ] ] ),
			$section( __( 'Bölüm II', 'almanak' ), __( 'Kronoloji', 'almanak' ), __( 'Dört Çeyrekte Kronoloji', 'almanak' ), [ [ 'almanak/timeline', [] ] ] ),
			$section( __( 'Bölüm III', 'almanak' ), __( 'Beş Dinamik', 'almanak' ), __( 'Beş Yapısal Dinamik', 'almanak' ), [ [ 'almanak/card', [ 'variant' => 'pillar' ] ] ] ),
			$section( __( 'Bölüm IV', 'almanak' ), __( 'Perspektif', 'almanak' ), __( 'Gelecek Yıl Perspektifi', 'almanak' ), [ $text, [ 'almanak/grid', [], [ [ 'almanak/card', [ 'variant' => 'scenario' ] ] ] ] ] ),
			$section( __( 'Arşiv', 'almanak' ), __( 'Arşiv', 'almanak' ), __( 'Yıl Arşivi', 'almanak' ), [ [ 'almanak/reading', [] ] ] ),
			$section( __( 'Kaynakça', 'almanak' ), __( 'Dipnotlar', 'almanak' ), __( 'Dipnotlar', 'almanak' ), [ [ 'core/footnotes', [] ] ] ),
		];
	}

	/** Keeps the old choice for anything but a real category; the default one would turn every post into an almanac. */
	public function sanitize_category( mixed $value ): int {
		$id = absint( $value );
		return $id && (int) get_option( 'default_category' ) !== $id && term_exists( $id, 'category' ) ? $id : self::category();
	}

	public function register_setting(): void {
		register_setting( 'reading', self::CATEGORY, [ 'type' => 'integer', 'sanitize_callback' => [ $this, 'sanitize_category' ] ] );
		add_settings_field(
			self::CATEGORY,
			__( 'Almanak kategorisi', 'almanak' ),
			static function (): void {
				wp_dropdown_categories(
					[
						'name'         => self::CATEGORY,
						'id'           => self::CATEGORY,
						'selected'     => self::category(),
						'hierarchical' => true,
						'hide_empty'   => false,
						'exclude'      => [ (int) get_option( 'default_category' ) ],
					]
				);
				echo '<p class="description">' . esc_html__( 'Bu kategorideki ve alt kategorilerindeki yazılar almanaktır. Kategoriyi değiştirmek yazıları taşımaz; eski kategoride kalanlar almanak sayılmaz.', 'almanak' ) . '</p>';
			},
			'reading'
		);
		register_setting( 'reading', self::IN_HOME, [ 'type' => 'boolean', 'default' => false, 'sanitize_callback' => 'rest_sanitize_boolean' ] );
		add_settings_field(
			self::IN_HOME,
			__( 'Almanaklar', 'almanak' ),
			static function (): void {
				printf(
					'<label><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label>',
					esc_attr( self::IN_HOME ),
					checked( (bool) get_option( self::IN_HOME ), true, false ),
					esc_html__( 'Ana sayfada diğer yazılarla birlikte göster', 'almanak' )
				);
			},
			'reading'
		);
		register_setting( 'reading', self::STYLE, [ 'type' => 'string', 'default' => 'theme', 'sanitize_callback' => static fn( $v ): string => 'design' === $v ? 'design' : 'theme' ] );
		add_settings_field(
			self::STYLE,
			__( 'Almanak görünümü', 'almanak' ),
			static function (): void {
				$value = get_option( self::STYLE, 'theme' );
				foreach ( [ 'theme' => __( 'Site teması', 'almanak' ), 'design' => __( 'Almanak tasarımı (kendi başlığı, yan içindekiler, koyu görünüm)', 'almanak' ) ] as $key => $label ) {
					printf( '<p><label><input type="radio" name="%1$s" value="%2$s" %3$s /> %4$s</label></p>', esc_attr( self::STYLE ), esc_attr( $key ), checked( $value, $key, false ), esc_html( $label ) );
				}
				echo '<p class="description">' . esc_html__( '"Olduğu gibi" yüklenen HTML sayfaları her zaman kendi tasarımıyla görünür.', 'almanak' ) . '</p>';
			},
			'reading'
		);
	}
}

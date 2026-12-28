<?php

declare(strict_types=1);

namespace Almanak;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The full-page design of a single almanac and the directory cards. */
final readonly class Page {
	public function register(): void {
		add_filter( 'template_include', [ $this, 'template' ], 99 );
		add_filter( 'comments_template', [ $this, 'comments' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'assets' ], PHP_INT_MAX );
		add_filter( 'the_content', [ $this, 'embed' ], 30 );
		add_filter( 'body_class', [ $this, 'body_class' ] );
		add_action( 'save_post_post', [ $this, 'clear_reading_cache' ] );
	}

	/** Clears cached reading time whenever an almanac post is updated. */
	public function clear_reading_cache( int $post_id ): void {
		delete_post_meta( $post_id, '_almanak_minutes' );
	}

	/** Whether this request is drawn with the almanac's own full-page design. */
	private static function active(): bool {
		return Almanac::viewing() && ( self::is_upload() || ! self::in_theme( (int) get_queried_object_id() ) );
	}

	/** The site-wide choice, which one almanac may override. */
	public static function in_theme( int $post_id = 0 ): bool {
		$own = $post_id ? (string) get_post_meta( $post_id, 'almanak_style', true ) : '';
		return 'theme' === ( $own ?: get_option( Almanac::STYLE, 'theme' ) );
	}

	/** An uploaded HTML page kept as it is; it always keeps its own design. */
	private static function is_upload(): bool {
		return metadata_exists( 'post', (int) get_queried_object_id(), HtmlImport::HTML ) && ! post_password_required( get_queried_object_id() );
	}

	public function template( string $template ): string {
		if ( is_embed() || ! self::active() ) {
			return $template;
		}
		// A password protected upload falls back to the normal template, which asks for the password.
		if ( self::is_upload() ) {
			return ALMANAK_PLUGIN_DIR . 'templates/html.php';
		}
		return ALMANAK_PLUGIN_DIR . 'templates/single.php';
	}

	/** Lets the stylesheet hide the author and date the theme prints for ordinary posts. */
	public function body_class( array $classes ): array {
		if ( Almanac::viewing() ) {
			$classes[] = 'almanak-single';
		}
		return $classes;
	}

	/** Block themes have no comments.php, so the almanac brings its own. */
	public function comments( string $file ): string {
		return self::active() ? ALMANAK_PLUGIN_DIR . 'templates/comments.php' : $file;
	}

	/** Inside the site theme the content brings its subtitle, facts, table of contents and sibling links along. */
	public function embed( string $content ): string {
		if ( ! Almanac::viewing() || self::active() || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() || post_password_required() ) {
			return $content;
		}
		$post = get_post();
		$kicker = (string) get_post_meta( $post->ID, 'almanak_kicker', true );
		$head   = '' === $kicker ? '' : '<p class="section-label">' . esc_html( $kicker ) . '</p>';
		$head  .= has_excerpt( $post ) ? '<p class="almanak-lead">' . esc_html( $post->post_excerpt ) . '</p>' : '';
		$meta = '';
		foreach ( [ 'period' => __( 'İnceleme Dönemi:', 'almanak' ), 'publisher' => __( 'Yayın:', 'almanak' ) ] as $key => $label ) {
			$value = (string) get_post_meta( $post->ID, 'almanak_' . $key, true );
			$meta .= '' === $value ? '' : '<span><strong>' . esc_html( $label ) . '</strong> ' . esc_html( $value ) . '</span>';
		}
		$head .= $meta ? '<p class="almanak-meta">' . $meta . '</p>' : '';

		$toc = '';
		foreach ( self::contents( $post->post_content ) as $item ) {
			$toc .= '<li><a href="#' . esc_attr( $item['id'] ) . '">' . esc_html( $item['label'] ) . '</a></li>';
		}
		$others = '';
		foreach ( self::siblings( $post->ID ) as $other ) {
			$others .= '<li><a href="' . esc_url( get_permalink( $other ) ) . '">' . esc_html( self::listed_title( $other ) ) . '</a></li>';
		}
		$all   = '<p><a href="' . esc_url( Almanac::directory_url() ) . '">' . esc_html__( 'Tüm Almanaklar', 'almanak' ) . ' →</a></p>';
		$list  = $others ? '<ul>' . $others . '</ul>' : '';
		$head .= $list ? '<details class="almanak-others" open><summary>' . esc_html( self::siblings_heading( $post->ID ) ) . '</summary>' . $list . '</details>' : '';

		// The section menu sits under the title and stays in view while reading.
		$head .= $toc ? '<nav class="almanak-nav" aria-label="' . esc_attr__( 'Bölüm bağlantıları', 'almanak' ) . '"><ul id="tocList">' . $toc . '</ul></nav>' : '';

		return '<div class="almanak-embed"><div class="article-content">' . $head . $content . self::adjacent( $post->ID ) . $all . '</div></div>';
	}

	/** The almanac replaces the theme's page, so the theme's own styles are removed to keep them from leaking in. */
	public function assets(): void {
		if ( ! self::active() ) {
			if ( Almanac::viewing() ) {
				wp_enqueue_style( 'almanak-embed', ALMANAK_PLUGIN_URL . 'assets/css/embed.css', [], ALMANAK_VERSION );
				self::script();
			}
			return;
		}
		if ( is_singular() && self::is_upload() ) {
			self::isolate();
			return;
		}
		$themes = array_unique( [ get_stylesheet_directory_uri(), get_template_directory_uri() ] );
		foreach ( wp_styles()->queue as $handle ) {
			$src = (string) ( wp_styles()->registered[ $handle ]->src ?? '' );
			foreach ( $themes as $uri ) {
				if ( str_starts_with( $src, $uri ) ) {
					wp_dequeue_style( $handle );
				}
			}
		}
		wp_dequeue_style( 'global-styles' );
		wp_dequeue_style( 'classic-theme-styles' );
		wp_enqueue_style( 'almanak', ALMANAK_PLUGIN_URL . 'assets/css/almanak.css', [], ALMANAK_VERSION );
		wp_add_inline_style( 'almanak', self::theme_fonts() );
		self::script();
	}

	/**
	 * The theme's own fonts for the standalone design, whose page does not load the theme's styles.
	 * Block themes declare them; for other themes the system font is used.
	 */
	public static function theme_fonts(): string {
		$families = [];
		foreach ( (array) wp_get_global_settings( [ 'typography', 'fontFamilies' ] ) as $origin ) {
			foreach ( (array) $origin as $font ) {
				if ( isset( $font['slug'], $font['fontFamily'] ) ) {
					$families[ $font['slug'] ] = $font['fontFamily'];
				}
			}
		}
		$resolve = static function ( array $path ) use ( $families ): string {
			$value = wp_get_global_styles( $path );
			$value = is_string( $value ) ? $value : '';
			if ( preg_match( '/font-family(?:\||--)([a-z0-9-]+)/i', $value, $m ) ) {
				$value = $families[ $m[1] ] ?? '';
			}
			return trim( (string) preg_replace( '/[;{}<>]|var\(.*/', '', $value ) );
		};
		$body    = $resolve( [ 'typography', 'fontFamily' ] );
		$heading = $resolve( [ 'elements', 'heading', 'typography', 'fontFamily' ] ) ?: $body;
		$css     = ( $body ? '--almanak-body-font:' . $body . ';' : '' ) . ( $heading ? '--almanak-heading-font:' . $heading . ';' : '' );
		return $css ? 'html.almanak-page{' . $css . '}' : '';
	}

	private static function script(): void {
		wp_enqueue_script( 'almanak', ALMANAK_PLUGIN_URL . 'assets/js/frontend.js', [], ALMANAK_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
	}

	/**
	 * An uploaded document brings its own design and title. Scripts (statistics and the like) stay, everything
	 * that would restyle the page or repeat its head tags is removed.
	 */
	private static function isolate(): void {
		add_filter( 'show_admin_bar', '__return_false' );
		remove_action( 'wp_head', '_wp_render_title_tag', 1 );
		remove_action( 'wp_head', '_block_template_render_title_tag', 1 );
		remove_action( 'wp_head', 'wp_custom_css_cb', 101 );
		remove_action( 'wp_head', 'wp_print_font_faces', 50 );
		remove_action( 'wp_head', 'wp_print_font_faces_from_style_variations', 50 );
		add_action( 'wp_print_styles', [ self::class, 'drop_styles' ], PHP_INT_MAX );
		add_action( 'wp_print_footer_scripts', [ self::class, 'drop_styles' ], 0 );
		self::drop_styles();
	}

	public static function drop_styles(): void {
		foreach ( wp_styles()->queue as $handle ) {
			wp_dequeue_style( $handle );
		}
	}

	/**
	 * Table of contents from the top-level sections and the pillar cards inside them.
	 *
	 * @return array<int, array{id: string, label: string, title: string, children: array<int, array{id: string, label: string}>}>
	 */
	public static function contents( string $post_content ): array {
		$toc = [];
		foreach ( parse_blocks( $post_content ) as $block ) {
			if ( 'almanak/section' !== $block['blockName'] ) {
				continue;
			}
			$a  = $block['attrs'];
			$id = Blocks::anchor( $a );
			if ( '' === $id ) {
				continue;
			}
			$children = [];
			foreach ( $block['innerBlocks'] as $inner ) {
				if ( 'almanak/card' === $inner['blockName'] && 'pillar' === ( $inner['attrs']['variant'] ?? 'pillar' ) && '' !== ( $inner['attrs']['title'] ?? '' ) ) {
					$children[] = [ 'id' => Blocks::anchor( $inner['attrs'] ), 'label' => wp_strip_all_tags( $inner['attrs']['title'] ) ];
				}
			}
			$short = wp_strip_all_tags( (string) ( ( $a['navLabel'] ?? '' ) ?: ( $a['title'] ?? '' ) ) );
			$label = (string) ( $a['label'] ?? '' );
			$toc[] = [
				'id'       => $id,
				'label'    => $short,
				'title'    => preg_match( '/^(Bölüm|Part) /u', $label ) ? $label . ': ' . $short : $short,
				'children' => $children,
			];
		}
		return $toc;
	}

	public static function reading_minutes( string $post_content, int $post_id = 0 ): int {
		if ( $post_id > 0 ) {
			$cached = (int) get_post_meta( $post_id, '_almanak_minutes', true );
			if ( $cached > 0 ) {
				return $cached;
			}
		}
		// Card texts live in block attributes, so the rendered page is what gets counted.
		$words   = preg_split( '/\s+/u', trim( wp_strip_all_tags( str_replace( '<', ' <', do_blocks( $post_content ) ) ) ), -1, PREG_SPLIT_NO_EMPTY );
		$minutes = max( 1, (int) ceil( count( $words ?: [] ) / 200 ) );
		if ( $post_id > 0 ) {
			update_post_meta( $post_id, '_almanak_minutes', $minutes );
		}
		return $minutes;
	}

	public static function footnote_count( int $post_id ): int {
		$notes = json_decode( (string) get_post_meta( $post_id, 'footnotes', true ), true );
		$count = is_array( $notes ) ? count( $notes ) : 0;
		$walk  = static function ( array $blocks ) use ( &$walk, &$count ): void {
			foreach ( $blocks as $block ) {
				$count += 'almanak/notes' === $block['blockName'] ? count( $block['attrs']['items'] ?? [] ) : 0;
				$walk( $block['innerBlocks'] );
			}
		};
		$walk( parse_blocks( (string) get_post_field( 'post_content', $post_id ) ) );
		return $count;
	}

	/** Statuses besides "published" that this visitor may see listed, with their labels. */
	private static function unpublished_labels(): array {
		return current_user_can( 'edit_others_posts' ) ? [
			'draft'   => __( 'Taslak', 'almanak' ),
			'pending' => __( 'İncelemede', 'almanak' ),
			'future'  => __( 'Zamanlanmış', 'almanak' ),
			'private' => __( 'Özel', 'almanak' ),
		] : [];
	}

	/** Other almanacs of the same year, grouped the way the directory groups them. */
	public static function siblings( int $post_id ): array {
		$year = self::year( get_post( $post_id ) );
		$all  = Almanac::find( [ 'post_status' => array_merge( [ 'publish' ], array_keys( self::unpublished_labels() ) ), 'post__not_in' => [ $post_id ], 'orderby' => 'title', 'order' => 'ASC' ] );
		return array_values( array_filter( $all, static fn( $post ): bool => self::year( $post ) === $year ) );
	}

	/** Title of a listed almanac, with its status when it is not published. */
	public static function listed_title( \WP_Post $post ): string {
		$label = self::unpublished_labels()[ $post->post_status ] ?? '';
		return get_the_title( $post ) . ( '' === $label ? '' : ' (' . $label . ')' );
	}

	/** Links to the almanac published just before and just after this one. */
	public static function adjacent( int $post_id ): string {
		$all = Almanac::find( [ 'orderby' => [ 'date' => 'ASC', 'ID' => 'ASC' ] ] );
		$at  = array_search( $post_id, array_column( $all, 'ID' ), true );
		if ( false === $at ) {
			return '';
		}
		$links = '';
		foreach ( [ 'prev' => [ $at - 1, __( '← Önceki almanak', 'almanak' ) ], 'next' => [ $at + 1, __( 'Sonraki almanak →', 'almanak' ) ] ] as $side => [ $i, $label ] ) {
			if ( isset( $all[ $i ] ) ) {
				$links .= '<a class="almanak-' . $side . '" rel="' . $side . '" href="' . esc_url( get_permalink( $all[ $i ] ) ) . '"><span>' . esc_html( $label ) . '</span><strong>' . esc_html( get_the_title( $all[ $i ] ) ) . '</strong></a>';
			}
		}
		return '' === $links ? '' : '<nav class="almanak-adjacent" aria-label="' . esc_attr__( 'Önceki ve sonraki almanak', 'almanak' ) . '">' . $links . '</nav>';
	}

	/** "2026 Almanakları". */
	public static function siblings_heading( int $post_id ): string {
		/* translators: %s: year */
		return sprintf( __( '%s Almanakları', 'almanak' ), self::year( get_post( $post_id ) ) );
	}

	public static function year( \WP_Post $post ): string {
		return (string) get_post_meta( $post->ID, 'almanak_year', true ) ?: get_the_date( 'Y', $post );
	}

	/** First picture of an uploaded almanac, used until a featured image is set. */
	private static function cover( int $post_id ): string {
		$url = (string) get_post_meta( $post_id, HtmlImport::IMAGE, true );
		return '' !== $url ? '<img src="' . esc_url( $url ) . '" alt="" loading="lazy">' : '';
	}

	/** The almanac category's description, banner picture included, as the category's own page would show it. */
	private static function intro(): string {
		$description = (string) term_description( Almanac::category() );
		return '' !== trim( $description ) ? '<div class="almanak-dir-intro">' . $description . '</div>' : '';
	}

	/** Cards of every published almanac, newest year first. Those who manage others' posts also see unpublished ones. */
	public static function directory(): string {
		$years = [];
		$labels = self::unpublished_labels();
		foreach ( Almanac::find( [ 'post_status' => array_merge( [ 'publish' ], array_keys( $labels ) ), 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
			$years[ self::year( $post ) ][] = $post;
		}
		if ( ! $years ) {
			return self::intro() . '<p>' . esc_html__( 'Henüz yayımlanmış almanak yok.', 'almanak' ) . '</p>';
		}
		krsort( $years );

		$html = self::intro();
		foreach ( $years as $year => $posts ) {
			$html .= '<section class="almanak-dir-year"><h2>' . esc_html( (string) $year ) . '</h2><div class="almanak-dir-grid">';
			foreach ( $posts as $post ) {
				$label = $labels[ $post->post_status ] ?? '';
				// Unpublished ones open as a preview; a private post has an address of its own.
				$url   = '' !== $label && 'private' !== $post->post_status ? (string) get_preview_post_link( $post ) : (string) get_permalink( $post );
				$html .= '<a class="almanak-dir-card' . ( '' !== $label ? ' is-unpublished' : '' ) . '" href="' . esc_url( $url ) . '">' . ( get_the_post_thumbnail( $post, 'medium_large' ) ?: self::cover( $post->ID ) )
					. '<div class="almanak-dir-card-body">' . ( '' !== $label ? '<span class="almanak-dir-status">' . esc_html( $label ) . '</span>' : '' ) . '<h3>' . esc_html( get_the_title( $post ) ) . '</h3>'
					. ( has_excerpt( $post ) && '' === $post->post_password ? '<p>' . esc_html( $post->post_excerpt ) . '</p>' : '' ) . '</div></a>';
			}
			$html .= '</div></section>';
		}
		return $html;
	}
}

<?php

declare(strict_types=1);

namespace Almanak;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Publishes ready-made HTML files as almanacs: the file is kept as it is and served at the almanac's own address,
 * and the almanac appears in the directory like any other. Uploading a file with the same name again updates it.
 *
 * The HTML runs scripts in visitors' browsers, so only users with "unfiltered_html" may upload.
 */
final readonly class HtmlImport {
	public const HTML   = '_almanak_html';
	public const FILE   = '_almanak_file';
	public const IMAGE  = '_almanak_image';
	public const PAGE   = 'almanak-html';
	public const ACTION = 'almanak_html_upload';

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_action( 'admin_post_' . self::ACTION, [ $this, 'handle' ] );
		add_action( 'init', [ $this, 'register_flag' ], 11 );
		add_action( 'template_redirect', [ $this, 'redirect_old_file' ], 1 );
		add_filter( 'the_content', [ $this, 'relink_content' ], 20 );
	}

	/** Lets the block editor warn that the text of an uploaded almanac is not what visitors see. */
	public function register_flag(): void {
		register_rest_field(
			'post',
			'almanak_is_html',
			[ 'get_callback' => static fn( array $post ): bool => metadata_exists( 'post', (int) $post['id'], self::HTML ) ]
		);
	}

	public function menu(): void {
		// Hidden page; the almanac list links to it.
		add_submenu_page( 'options.php', __( 'Almanak Yükle', 'almanak' ), __( 'Almanak Yükle', 'almanak' ), 'unfiltered_html', self::PAGE, [ $this, 'render' ] );
	}

	/**
	 * Title, summary, year and cover image read from the document.
	 *
	 * @return array{title: string, excerpt: string, year: string, image: string}
	 */
	public static function read( string $html, string $filename ): array {
		$text = static fn( string $s ): string => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );

		$title = preg_match( '~<h1[^>]*>(.*?)</h1>~is', $html, $m ) ? $text( $m[1] ) : '';
		if ( '' === $title && preg_match( '~<title[^>]*>(.*?)</title>~is', $html, $m ) ) {
			$title = trim( explode( '|', $text( $m[1] ) )[0] );
		}
		if ( '' === $title ) {
			$title = pathinfo( $filename, PATHINFO_FILENAME );
		}

		$excerpt = preg_match( '~<meta\s+name=["\']description["\']\s+content=(["\'])(.*?)\1~is', $html, $m ) ? $text( $m[2] ) : '';
		$year    = preg_match( '/\b(20\d{2})\b/', $title . ' ' . str_replace( [ '-', '_' ], ' ', $filename ), $m ) ? $m[1] : '';
		$image   = preg_match( '~<img\b[^>]*?\ssrc=["\'](https?://[^"\']+)["\']~i', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';

		return [ 'title' => $title, 'excerpt' => $excerpt, 'year' => $year, 'image' => $image ];
	}

	/** Address-friendly name from the file name: "2026-Turkiye-Ic-Siyaset.html" → "2026-turkiye-ic-siyaset". */
	public static function slug( string $filename ): string {
		return sanitize_title( remove_accents( pathinfo( $filename, PATHINFO_FILENAME ) ) );
	}

	/**
	 * Links between the files (…/uploads/2026/12/name.html) are pointed at the published almanacs.
	 *
	 * @param array<string, string> $map File name => address.
	 */
	public static function relink( string $html, array $map ): string {
		if ( ! $map ) {
			return $html;
		}
		$by_slug = [];
		foreach ( $map as $file => $url ) {
			$by_slug[ self::slug( rawurldecode( $file ) ) ] = $url;
		}
		return (string) preg_replace_callback(
			'~(href=["\'])(?:https?://[^"\'\s<>]+/)?([^"\'/\s<>#?]+\.html)~i',
			static function ( array $m ) use ( $map, $by_slug ): string {
				if ( isset( $map[ $m[2] ] ) ) {
					return $m[1] . $map[ $m[2] ];
				}
				$slug = self::slug( rawurldecode( $m[2] ) );
				return isset( $by_slug[ $slug ] ) ? $m[1] . $by_slug[ $slug ] : $m[0];
			},
			$html
		);
	}

	/** @return array<string, string> Imported file name => address of its almanac. */
	private static function addresses(): array {
		$map = [];
		foreach ( Almanac::find( [ 'meta_key' => self::FILE ] ) as $post ) {
			$map[ (string) get_post_meta( $post->ID, self::FILE, true ) ] = esc_url( get_permalink( $post ) );
		}
		return $map;
	}

	/** Converted almanacs still link to each other's files; point those links at the almanacs. */
	public function relink_content( string $content ): string {
		return Almanac::is( (int) get_the_ID() ) && str_contains( $content, '.html' ) ? self::relink( $content, self::addresses() ) : $content;
	}

	/** Saves an image embedded in the file to the media library, once per picture. */
	public static function store_image( string $uri, string $title ): array {
		if ( ! preg_match( '~^data:image/(jpe?g|png|gif|webp);base64,(.+)$~s', $uri, $m ) ) {
			return [ 0, '' ];
		}
		$data = (string) base64_decode( $m[2], true );
		$name = 'almanak-' . md5( $data ) . '.' . ( 'jpeg' === $m[1] ? 'jpg' : $m[1] );
		$old  = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'meta_key' => '_almanak_image_file', 'meta_value' => $name ] );
		if ( $old ) {
			return [ $old[0]->ID, (string) wp_get_attachment_url( $old[0]->ID ) ];
		}
		$upload = wp_upload_bits( $name, null, $data );
		if ( ! empty( $upload['error'] ) ) {
			return [ 0, '' ];
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = wp_insert_attachment( wp_slash( [ 'post_title' => $title ?: $name, 'post_mime_type' => wp_check_filetype( $name )['type'], 'post_status' => 'inherit' ] ), $upload['file'] );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $title ) );
		update_post_meta( $id, '_almanak_image_file', $name );
		return [ $id, $upload['url'] ];
	}

	/** The stored document, ready for the browser. */
	public static function document( int $post_id ): string {
		$html = self::relink( (string) get_post_meta( $post_id, self::HTML, true ), self::addresses() );
		return self::with_hooks( $html, (string) preg_replace( '~<title>.*?</title>\s*~is', '', self::capture( 'wp_head' ) ), self::capture( 'wp_footer' ) );
	}

	private static function capture( callable $hook ): string {
		ob_start();
		$hook();
		return (string) ob_get_clean();
	}

	/**
	 * Puts what WordPress and its plugins print (statistics trackers and the like) into the document.
	 * Plain string positions are used: the document's own text must never be read as a pattern.
	 */
	public static function with_hooks( string $html, string $head, string $footer ): string {
		$end  = stripos( $html, '</head>' );
		$html = false === $end ? $head . $html : substr_replace( $html, $head, $end, 0 );
		$end  = strripos( $html, '</body>' );
		return false === $end ? $html . $footer : substr_replace( $html, $footer, $end, 0 );
	}

	/** Creates or updates the almanac for one file. Returns the post ID, or an error. */
	public static function import( string $html, string $filename, bool $publish, bool $convert = true ): int|\WP_Error {
		if ( ! preg_match( '/\.html?$/i', $filename ) || false === stripos( $html, '<html' ) || ! mb_check_encoding( $html, 'UTF-8' ) ) {
			return new \WP_Error( 'almanak_html', __( 'UTF-8 bir HTML dosyası değil.', 'almanak' ) );
		}

		$existing = get_posts( [ 'post_type' => 'post', 'post_status' => [ 'publish', 'draft', 'pending', 'private', 'future' ], 'numberposts' => 1, 'meta_key' => self::FILE, 'meta_value' => $filename ] );
		$info     = self::read( $html, $filename );
		$post     = [
			'post_type'    => 'post',
			'post_status'  => $publish ? 'publish' : 'draft',
			'post_title'   => $info['title'],
			'post_excerpt' => $info['excerpt'],
			'post_content' => "<!-- wp:paragraph -->\n<p>" . esc_html( $info['excerpt'] ) . "</p>\n<!-- /wp:paragraph -->",
			'post_name'    => self::slug( $filename ),
		];
		$converter = null;
		if ( $convert ) {
			$converter = new Converter( [ self::class, 'store_image' ] );
			$content   = $converter->convert( $html );
			if ( '' === $content ) {
				return new \WP_Error( 'almanak_html', __( 'Dosya almanak düzeninde değil; "olduğu gibi" seçeneğiyle ekleyebilirsiniz.', 'almanak' ) );
			}
			$post['post_content'] = $content;
			$post['post_title']   = $converter->fields['title'] ?: $post['post_title'];
			$post['post_excerpt'] = $converter->fields['excerpt'] ?: $post['post_excerpt'];
		}
		if ( $existing ) {
			// A title, summary or address edited by hand is kept when the file is updated.
			$post = [ 'ID' => $existing[0]->ID, 'post_status' => $publish ? 'publish' : $existing[0]->post_status ]
				+ ( $convert ? [ 'post_content' => $post['post_content'] ] : [] );
		}

		$id = $existing ? wp_update_post( wp_slash( $post ), true ) : wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$categories = array_diff( wp_get_post_categories( $id ), [ (int) get_option( 'default_category' ) ] );
		wp_set_post_categories( $id, array_values( array_unique( array_merge( $categories, Almanac::is( (int) $id ) ? [] : [ Almanac::category() ] ) ) ) );
		if ( $convert ) {
			delete_post_meta( $id, self::HTML );
			foreach ( [ 'kicker', 'period', 'publisher' ] as $key ) {
				update_post_meta( $id, 'almanak_' . $key, wp_slash( $converter->fields[ $key ] ) );
			}
			if ( $converter->unknown ) {
				update_post_meta( $id, '_almanak_unknown', $converter->unknown );
			} else {
				delete_post_meta( $id, '_almanak_unknown' );
			}
			if ( $converter->cover_id > 0 && ! has_post_thumbnail( $id ) ) {
				set_post_thumbnail( $id, $converter->cover_id );
			}
		} else {
			update_post_meta( $id, self::HTML, wp_slash( $html ) );
		}
		$cover = $info['image'] ?: ( $converter ? $converter->cover_url : '' );
		update_post_meta( $id, self::FILE, wp_slash( $filename ) );
		update_post_meta( $id, self::IMAGE, esc_url_raw( $cover ) );
		if ( ! $existing ) {
			update_post_meta( $id, 'almanak_year', $info['year'] );
		}
		return $id;
	}

	/** @return array{name: string, id?: int, error?: string} */
	private static function import_attachment( int $attachment, bool $publish, bool $convert ): array {
		$path = 'text/html' === get_post_mime_type( $attachment ) ? (string) get_attached_file( $attachment ) : '';
		$name = wp_basename( $path );
		if ( '' === $path || ! is_readable( $path ) ) {
			return [ 'name' => $name ?: '#' . $attachment, 'error' => __( 'Ortam dosyası sunucuda okunamadı.', 'almanak' ) ];
		}
		$id = self::import( (string) file_get_contents( $path ), $name, $publish, $convert );
		return is_wp_error( $id ) ? [ 'name' => $name, 'error' => $id->get_error_message() ] : [ 'name' => $name, 'id' => $id ];
	}

	/** If an imported file is later deleted from the uploads folder, its old address leads to the almanac. */
	public function redirect_old_file(): void {
		$path = untrailingslashit( (string) wp_parse_url( sanitize_url( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ) ), PHP_URL_PATH ) );
		if ( ! is_404() || ! str_contains( $path, '/uploads/' ) || ! preg_match( '/\.html?$/i', $path ) ) {
			return;
		}
		$base  = wp_basename( $path );
		$found = Almanac::find( [ 'numberposts' => 1, 'meta_key' => self::FILE, 'meta_value' => $base ] );
		if ( ! $found ) {
			$slug = self::slug( rawurldecode( $base ) );
			foreach ( Almanac::find( [ 'meta_key' => self::FILE ] ) as $post ) {
				if ( self::slug( rawurldecode( (string) get_post_meta( $post->ID, self::FILE, true ) ) ) === $slug ) {
					$found = [ $post ];
					break;
				}
			}
		}
		if ( $found ) {
			wp_safe_redirect( (string) get_permalink( $found[0] ), 301 );
			exit;
		}
	}

	public function handle(): void {
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			wp_die( esc_html__( 'Bu işlem için yetkiniz yok.', 'almanak' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( self::ACTION );

		$publish = ! empty( $_POST['publish'] );
		$convert = 'asis' !== sanitize_key( $_POST['mode'] ?? '' );
		$media   = isset( $_POST['media'] ) && is_array( $_POST['media'] ) ? array_map( 'absint', $_POST['media'] ) : [];
		$files   = isset( $_FILES['almanak_files'] ) && is_array( $_FILES['almanak_files']['name'] ) ? $_FILES['almanak_files'] : [ 'name' => [] ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$results = [];
		foreach ( $files['name'] as $i => $name ) {
			$name = sanitize_file_name( wp_unslash( (string) $name ) );
			if ( '' === $name ) {
				continue;
			}
			$tmp = (string) $files['tmp_name'][ $i ];
			if ( UPLOAD_ERR_OK !== (int) $files['error'][ $i ] || ! is_uploaded_file( $tmp ) ) {
				$results[] = [ 'name' => $name, 'error' => __( 'Dosya yüklenemedi (boyut sınırı aşılmış olabilir).', 'almanak' ) ];
				continue;
			}
			$id        = self::import( (string) file_get_contents( $tmp ), $name, $publish, $convert );
			$results[] = is_wp_error( $id ) ? [ 'name' => $name, 'error' => $id->get_error_message() ] : [ 'name' => $name, 'id' => $id ];
		}

		foreach ( $media as $attachment ) {
			$results[] = self::import_attachment( $attachment, $publish, $convert );
		}

		set_transient( self::ACTION . get_current_user_id(), $results, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	public function render(): void {
		$key     = self::ACTION . get_current_user_id();
		$results = get_transient( $key );
		delete_transient( $key );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Almanak Yükle', 'almanak' ); ?></h1>
			<?php if ( is_array( $results ) ) : ?>
				<div class="notice notice-info">
					<?php foreach ( $results as $result ) : ?>
						<p>
							<strong><?php echo esc_html( $result['name'] ); ?></strong>:
							<?php if ( isset( $result['error'] ) ) : ?>
								<?php echo esc_html( $result['error'] ); ?>
							<?php else : ?>
								<a href="<?php echo esc_url( (string) get_permalink( $result['id'] ) ); ?>"><?php echo esc_html( get_the_title( $result['id'] ) ); ?></a>
								<?php $unknown = get_post_meta( (int) $result['id'], '_almanak_unknown', true ); ?>
								<?php if ( is_array( $unknown ) && $unknown ) : ?>
									— <em><?php echo esc_html( sprintf( /* translators: %s: comma-separated list of HTML tags kept as custom HTML */ __( 'Özel HTML olarak korunan öğeler: %s', 'almanak' ), implode( ', ', array_unique( array_map( 'strval', $unknown ) ) ) ) ); ?></em>
								<?php endif; ?>
							<?php endif; ?>
						</p>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Hazır HTML almanaklarını ortam kütüphanesinden ya da bilgisayarınızdan seçin. Her biri almanak olarak dizine eklenir. Aynı adlı dosyayı yeniden eklerseniz almanak güncellenir.', 'almanak' ); ?></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<h2><?php esc_html_e( 'Ortam kütüphanesinden', 'almanak' ); ?></h2>
				<?php $attachments = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'text/html', 'numberposts' => -1 ] ); ?>
				<?php if ( $attachments ) : ?>
					<p><label><input type="checkbox" onclick="this.form.querySelectorAll('[name=\'media[]\']').forEach((c) => { c.checked = this.checked; })"> <strong><?php esc_html_e( 'Tümünü seç', 'almanak' ); ?></strong></label></p>
					<div style="max-height: 320px; overflow: auto;">
						<?php foreach ( $attachments as $attachment ) : ?>
							<?php
							$name     = wp_basename( (string) get_attached_file( $attachment->ID ) );
							$imported = get_posts( [ 'post_type' => 'post', 'post_status' => 'any', 'numberposts' => 1, 'meta_key' => self::FILE, 'meta_value' => $name ] );
							?>
							<p><label><input type="checkbox" name="media[]" value="<?php echo esc_attr( (string) $attachment->ID ); ?>"> <?php echo esc_html( $name ); ?></label>
								<?php if ( $imported ) : ?>
									— <em><?php esc_html_e( 'eklendi (yeniden seçerseniz güncellenir)', 'almanak' ); ?></em>
								<?php endif; ?>
							</p>
						<?php endforeach; ?>
					</div>
				<?php else : ?>
					<p><?php esc_html_e( 'Ortam kütüphanesinde HTML dosyası yok.', 'almanak' ); ?></p>
				<?php endif; ?>
				<h2><?php esc_html_e( 'Bilgisayardan', 'almanak' ); ?></h2>
				<p><input type="file" name="almanak_files[]" accept=".html,.htm,text/html" multiple></p>
				<h2><?php esc_html_e( 'Nasıl eklensin?', 'almanak' ); ?></h2>
				<p><label><input type="radio" name="mode" value="convert" checked> <?php esc_html_e( 'Düzenlenebilir yazıya dönüştür (önerilen)', 'almanak' ); ?></label></p>
				<p><label><input type="radio" name="mode" value="asis"> <?php esc_html_e( 'HTML sayfası olduğu gibi kalsın', 'almanak' ); ?></label></p>
				<p class="description"><?php esc_html_e( 'Daha önce eklenen bir dosyayı yeniden seçerseniz içeriği dosyadakiyle değiştirilir; editörde yaptığınız değişiklikler revizyonlarda kalır.', 'almanak' ); ?></p>
				<p><label><input type="checkbox" name="publish" value="1" checked> <?php esc_html_e( 'Hemen yayımla', 'almanak' ); ?></label></p>
				<?php submit_button( __( 'Almanaklara ekle', 'almanak' ) ); ?>
			</form>
			<p><a href="<?php echo esc_url( Almanac::directory_url() ); ?>"><?php esc_html_e( 'Almanak dizinini aç', 'almanak' ); ?> →</a></p>
		</div>
		<?php
	}
}

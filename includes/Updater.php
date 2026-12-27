<?php

declare(strict_types=1);

namespace Almanak;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Update notices from GitHub releases.
 *
 * Once a day the plugin asks GitHub for the latest release of REPO. When it is newer than the installed version,
 * WordPress shows the usual "update available" notice on the Plugins screen. Nothing is installed automatically:
 * the administrator clicks "Update now". The plugin header carries "Update URI", which makes WordPress route the
 * check to the "update_plugins_github.com" filter instead of wordpress.org.
 */
final readonly class Updater {
	public const REPO   = 'kinefi/almanak';
	public const SLUG   = 'almanak';
	public const CACHE  = 'almanak_update_release';

	public function register(): void {
		add_filter( 'update_plugins_github.com', [ $this, 'offer_update' ], 10, 3 );
		add_filter( 'plugins_api', [ $this, 'plugin_information' ], 10, 3 );
		add_action( 'load-update-core.php', [ $this, 'maybe_clear_cache' ] );
	}

	/**
	 * The latest release as [ version, package, url, notes ], or null when there is none or GitHub cannot be
	 * reached. Cached for a day (a failure for an hour).
	 */
	public static function latest( bool $force = false ): ?array {
		if ( ! $force ) {
			$cached = get_transient( self::CACHE );
			if ( is_array( $cached ) ) {
				return isset( $cached['version'] ) ? $cached : null;
			}
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			[
				'timeout'    => 8,
				'user-agent' => 'almanak/' . ALMANAK_VERSION . '; ' . home_url(),
				'headers'    => [ 'Accept' => 'application/vnd.github+json' ],
			]
		);

		$release = null;
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$release = self::parse( json_decode( (string) wp_remote_retrieve_body( $response ), true ) );
		}

		set_transient( self::CACHE, $release ?? [ 'none' => 1 ], null === $release ? HOUR_IN_SECONDS : DAY_IN_SECONDS );
		return $release;
	}

	/** The download must be the "almanak-X.Y.Z.zip" asset of this repository, served from github.com. */
	public static function parse( mixed $data ): ?array {
		if ( ! is_array( $data ) || ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) || empty( $data['tag_name'] ) ) {
			return null;
		}
		$version = ltrim( (string) $data['tag_name'], 'vV' );
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
			return null;
		}

		$package = '';
		foreach ( is_array( $data['assets'] ?? null ) ? $data['assets'] : [] as $asset ) {
			$url = (string) ( $asset['browser_download_url'] ?? '' );
			if ( ( $asset['name'] ?? '' ) === self::SLUG . '-' . $version . '.zip'
				&& str_starts_with( $url, 'https://github.com/' . self::REPO . '/releases/download/' ) ) {
				$package = $url;
				break;
			}
		}
		if ( '' === $package ) {
			return null;
		}

		return [
			'version' => $version,
			'package' => $package,
			'url'     => 'https://github.com/' . self::REPO . '/releases/tag/' . rawurlencode( (string) $data['tag_name'] ),
			'notes'   => substr( (string) ( $data['body'] ?? '' ), 0, 5000 ),
		];
	}

	/** Filter "update_plugins_github.com". Returning an array offers the update; the unchanged value offers none. */
	public function offer_update( mixed $update, array $plugin_data, string $plugin_file ): mixed {
		if ( plugin_basename( ALMANAK_PLUGIN_FILE ) !== $plugin_file ) {
			return $update;
		}
		$release = self::latest();
		if ( null === $release || ! version_compare( $release['version'], ALMANAK_VERSION, '>' ) ) {
			return $update;
		}
		return [
			'id'           => 'https://github.com/' . self::REPO,
			'slug'         => self::SLUG,
			'version'      => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'tested'       => self::tested(),
			'icons'        => self::icons(),
			'requires_php' => '8.3',
		];
	}

	/**
	 * The "Tested up to" line of the installed plugin header; WordPress shows "not tested" when an update offer
	 * carries none. A patch release of that branch (7.2.1 for "7.2") counts as tested, as on wordpress.org.
	 */
	public static function tested(): string {
		$tested  = get_file_data( ALMANAK_PLUGIN_FILE, [ 'tested' => 'Tested up to' ] )['tested'];
		$current = wp_get_wp_version();
		return '' !== $tested && str_starts_with( $current, $tested . '.' ) ? $current : $tested;
	}

	/** Shown on the Updates screen; served from the installed plugin. */
	private static function icons(): array {
		$url = ALMANAK_PLUGIN_URL . 'assets/icon.svg';
		return [ 'svg' => $url, 'default' => $url ];
	}

	/** Fills the "View details" pop-up on the Plugins screen with the release notes. */
	public function plugin_information( mixed $result, string $action, object $args ): mixed {
		if ( 'plugin_information' !== $action || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$release = self::latest();
		if ( null === $release ) {
			return $result;
		}
		return (object) [
			'name'          => 'Almanak',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => '<a href="https://github.com/kinefi">kinefi</a>',
			'homepage'      => 'https://github.com/' . self::REPO,
			'icons'         => self::icons(),
			'requires_php'  => '8.3',
			'tested'        => self::tested(),
			'download_link' => $release['package'],
			'sections'      => [
				'changelog' => '<pre style="white-space: pre-wrap;">' . esc_html( $release['notes'] ) . '</pre>',
			],
		];
	}

	/** "Check again" on the Updates screen must not wait for the daily cache. */
	public function maybe_clear_cache(): void {
		if ( isset( $_GET['force-check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only clears a cache; no data is changed.
			delete_transient( self::CACHE );
		}
	}
}

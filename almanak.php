<?php
/**
 * Plugin Name:       Almanak
 * Plugin URI:        https://github.com/kinefi/almanak
 * Update URI:        https://github.com/kinefi/almanak
 * Description:       Yıllık almanak dosyaları: "Almanak" kategorisinde yazılar, hazır bölüm iskeleti, sayı kartları, tablo, kronoloji ve kart blokları, tam sayfa tasarım ve almanak dizini.
 * Version:           0.5.0
 * Requires at least: 7.0
 * Tested up to:      7.2
 * Requires PHP:      8.3
 * Author:            kinefi
 * Author URI:        https://github.com/kinefi
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       almanak
 * Domain Path:       /languages
 */

declare(strict_types=1);

namespace Almanak;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ALMANAK_VERSION', '0.5.0' );
define( 'ALMANAK_PLUGIN_FILE', __FILE__ );
define( 'ALMANAK_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ALMANAK_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class ): void {
		if ( ! str_starts_with( $class, 'Almanak\\' ) ) {
			return;
		}
		$file = ALMANAK_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, 8 ) ) . '.php';
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

( new I18n() )->register();
( new Almanac() )->register();
( new Blocks() )->register();
( new Page() )->register();
( new HtmlImport() )->register();
( new Updater() )->register();

register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

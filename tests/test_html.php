<?php
require __DIR__ . '/wp_stubs.php';
require dirname( __DIR__ ) . '/includes/HtmlImport.php';

use Almanak\HtmlImport;

$html = '<html><head><title>Başlık | Site</title><meta name="description" content="2027\'ye girerken &quot;özet&quot;" /></head><body><h1>2026 Emekli <em>Almanağı</em></h1><img src="https://example.org/a.jpg?w=1"></body></html>';
$info = HtmlImport::read( $html, 'emekli-almanagi-2026.html' );
check( '2026 Emekli Almanağı' === $info['title'], 'title from the h1' );
check( '2027\'ye girerken "özet"' === $info['excerpt'], 'summary keeps quotes inside the attribute' );
check( '2026' === $info['year'] && 'https://example.org/a.jpg?w=1' === $info['image'], 'year and cover' );

$map = [
	'dunya-almanagi-2026.html'               => 'https://s.tr/almanak/dunya/',
	'2026 Ukrayna Rusya Savaş Almanağı.html' => 'https://s.tr/almanak/savas/',
];
check( '<a href="https://s.tr/almanak/dunya/#x">' === HtmlImport::relink( '<a href="https://www.elyazmalari.com/wp-content/uploads/2026/12/dunya-almanagi-2026.html#x">', $map ), 'sibling link is rewritten, fragment kept' );
check( '<a href="https://s.tr/almanak/savas/">' === HtmlImport::relink( '<a href="https://www.elyazmalari.com/wp-content/uploads/2026/12/2026-Ukrayna-Rusya-Savas-Almanagi.html">', $map ), 'turkish/spaced filename matches ASCII sibling link via slug' );
check( '<a href="https://s.tr/baska.html">' === HtmlImport::relink( '<a href="https://s.tr/baska.html">', $map ), 'other links are left alone' );
check( '<head>H</head><body>"</body>"F</body>' === HtmlImport::with_hooks( '<head></head><body>"</body>"</body>', 'H', 'F' ), 'head and footer go to the right places' );
check( '<head>$1</head>' === HtmlImport::with_hooks( '<head></head>', '$1', '' ), 'dollar signs survive' );

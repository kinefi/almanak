<?php
require __DIR__ . '/wp_stubs.php';
require dirname( __DIR__ ) . '/includes/JsData.php';
require dirname( __DIR__ ) . '/includes/Converter.php';

use Almanak\Converter;
use Almanak\JsData;

$data = JsData::constant( "const X = [ {a:\"q\\\"uote\", 'b': 2, s: v => (v - 45) / 55, c: [1,true]}, ];", 'X' );
check( 'q"uote' === $data[0]['a'] && 2 === $data[0]['b'] && [ 1, true ] === $data[0]['c'], 'script data is read' );
check( str_contains( $data[0]['s'], '(v - 45) / 55' ), 'functions are kept as text, never run' );
check( null === JsData::constant( 'let y = 1;', 'X' ), 'missing constant' );

$html = '<html><body><h1>Başlık</h1><main><section id="sunus"><span class="section-label">Sunuş</span><h2>Giriş</h2>'
	. '<p class="lead-paragraph">Metin<sup class="fn-ref"><a href="#fn-1">1</a></sup></p><aside class="new-thing">Kalsın</aside>'
	. '<ol class="footnotes-list"><li id="fn-1">Kaynak</li></ol></section></main></body></html>';
$converter = new Converter( static fn(): array => [ 0, '' ] );
$out       = $converter->convert( $html );
check( 'Başlık' === $converter->fields['title'], 'title from the page' );
check( str_contains( $out, 'wp:almanak/section' ) && str_contains( $out, '<p class="lead-paragraph">Metin<sup' ), 'section and paragraph' );
check( str_contains( $out, 'wp:almanak/notes' ) && str_contains( $out, 'Kaynak' ), 'footnotes' );
check( str_contains( $out, 'wp:html' ) && [ 'aside.new-thing' ] === $converter->unknown, 'unknown parts are kept and reported' );

// Unicode escape and trailing backslash safety in JsData.
$uni = JsData::constant( 'const U = { label: "\u00c7ip \u0130\u015f\u00e7i" };', 'U' );
check( 'Çip İşçi' === $uni['label'], 'unicode escapes are decoded' );
check( 'abc\\' === JsData::constant( 'const S = "abc\\', 'S' ), 'trailing backslash does not overflow' );

// Modern almanac layout: .table-card, .chart-box + chartData + rows[], archiveItems + Kaynak filter, data-q, Kapsam, data: cover.
$modern = <<<'HTML'
<html><body>
<section class="hero"><h1>2026 Modern Almanak</h1><div class="hero-meta-bar"><span><strong>Kapsam:</strong> Ocak – Aralık 2026</span></div></section>
<main>
<section id="s1"><span class="section-label">Bölüm I</span><h2>Veriler</h2>
<figure class="editorial-photo"><div class="photo-frame"><img src="data:image/png;base64,AAAA" alt="Kapak"></div><figcaption><span class="photo-caption-text">Açıklama</span></figcaption></figure>
<div class="table-card"><div class="table-masthead"><div class="table-masthead-left"><div class="table-masthead-kicker">Tablo 1</div><div class="table-card-header">Başlık</div></div><div class="table-masthead-badge">Almanak 2026</div></div><table><thead><tr><th>#</th><th>Konu</th></tr></thead><tbody><tr><td class="tbl-num-col">01</td><td>Veri</td></tr></tbody></table></div>
<div class="chart-box"><div class="chart-tabs"><button class="chart-tab" data-chart="ekoloji">Ekoloji</button></div><div class="chart-body"></div></div>
<div class="timeline-list"><article class="timeline-item" data-q="Q3" data-topic="ekoloji"><div class="tl-head"><span class="tl-date">5 Ağustos</span><span class="tl-tag">Ekoloji</span></div><h4>Olay</h4><p>Özet</p></article></div>
<div class="timeline-controls"><div class="filter-row"><span class="filter-row-label">Kaynak:</span><button data-acat="all">Tümü (1)</button><button data-acat="ii">İyimser İrade (1)</button></div><p class="archive-count-note">1 kayıt</p></div>
<div class="archive-grid"></div>
</section></main>
<script>
const chartData = { ekoloji: { heading: "Emisyon", note: "IEA", legend: [{ color: "var(--accent)", label: "Artış" }], rows: [{ label: "Meta", sub: "2026", pct: 64, val: "+%64", color: "var(--accent)" }] } };
const archiveItems = [{ cat: "ii", date: "1 Ağu 2026", author: "T. Emre Kalaycı", title: "Örnek Yazı", url: "https://www.iyimserirade.org/ornek/", desc: "Özet" }];
</script>
</body></html>
HTML;

$c2   = new Converter( static fn( string $uri, string $alt ): array => [ 42, 'https://example.org/cover.png' ] );
$out2 = $c2->convert( $modern );
check( 'Ocak – Aralık 2026' === $c2->fields['period'], 'Kapsam hero period is read' );
check( 42 === $c2->cover_id && 'https://example.org/cover.png' === $c2->cover_url, 'cover image from data URI is captured' );
check( str_contains( $out2, 'wp:almanak/table' ) && str_contains( $out2, '"kicker":"Tablo 1"' ) && str_contains( $out2, '"tag":"Almanak 2026"' ), 'table-card converts to almanak/table' );
check( str_contains( $out2, 'wp:almanak/chart' ) && str_contains( $out2, '"title":"Emisyon"' ) && str_contains( $out2, '"text":"+%64"' ), 'chart-box and chartData convert to almanak/chart' );
check( str_contains( $out2, 'wp:almanak/event' ) && str_contains( $out2, '"quarter":3' ), 'data-q uppercase quarter converts properly' );
check( str_contains( $out2, 'wp:almanak/archive' ) && str_contains( $out2, '"title":"Örnek Yazı"' ) && str_contains( $out2, '"kind":"İyimser İrade"' ), 'archiveItems and Kaynak filter convert to almanak/archive' );
check( [] === $c2->unknown, 'modern almanac leaves no unknown blocks' );

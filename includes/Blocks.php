<?php

declare(strict_types=1);

namespace Almanak;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dynamic blocks. Only attributes and inner blocks are saved in the post, so the markup can change in a later
 * version without breaking almanacs that are already written.
 */
final readonly class Blocks {
	private const TONES = [ 'crimson', 'slate', 'amber', 'olive' ];

	public function register(): void {
		add_action( 'init', [ $this, 'register_blocks' ] );
		add_filter( 'block_categories_all', [ $this, 'category' ] );
	}

	public function category( array $categories ): array {
		array_unshift( $categories, [ 'slug' => 'almanak', 'title' => __( 'Almanak', 'almanak' ) ] );
		return $categories;
	}

	public function register_blocks(): void {
		wp_register_script( 'almanak-editor', ALMANAK_PLUGIN_URL . 'assets/js/editor.js', [ 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-data', 'wp-core-data', 'wp-editor', 'wp-plugins', 'wp-i18n', 'wp-server-side-render', 'wp-html-entities' ], ALMANAK_VERSION, true );
		wp_add_inline_script( 'almanak-editor', 'window.almanakCategories=' . wp_json_encode( Almanac::categories() ) . ';', 'before' );
		wp_set_script_translations( 'almanak-editor', 'almanak', ALMANAK_PLUGIN_DIR . 'languages' );
		wp_register_style( 'almanak-editor', ALMANAK_PLUGIN_URL . 'assets/css/editor.css', [], ALMANAK_VERSION );

		$text  = static fn( string $default = '' ): array => [ 'type' => 'string', 'default' => $default ];
		$list  = [ 'type' => 'array', 'default' => [] ];
		$types = [
			'section'   => [ 'label' => $text(), 'title' => $text(), 'navLabel' => $text() ],
			'stats'     => [],
			'stat'      => [ 'label' => $text(), 'badge' => $text(), 'tone' => $text( 'crimson' ), 'value' => $text(), 'description' => $text(), 'bars' => $list ],
			'table'     => [ 'kicker' => $text(), 'caption' => $text(), 'tag' => $text(), 'footnote' => $text(), 'numbered' => [ 'type' => 'boolean', 'default' => true ] ],
			'timeline'  => [],
			'event'     => [ 'quarter' => [ 'type' => 'integer', 'default' => 0 ], 'group' => $text(), 'date' => $text(), 'dateLabel' => $text(), 'topic' => $text(), 'title' => $text() ],
			'grid'      => [],
			'card'      => [ 'variant' => $text( 'pillar' ), 'tone' => $text( 'slate' ), 'kicker' => $text(), 'title' => $text(), 'note' => $text() ],
			'reading'   => [ 'heading' => $text(), 'posts' => $list ],
			'directory' => [],
			'chart'     => [ 'tabs' => $list ],
			'archive'   => [ 'items' => $list ],
			'notes'     => [ 'items' => $list ],
		];

		foreach ( $types as $name => $attributes ) {
			register_block_type(
				'almanak/' . $name,
				[
					'api_version'     => 3,
					'attributes'      => $attributes,
					'editor_script'   => 'almanak-editor',
					'editor_style'    => 'almanak-editor',
					'render_callback' => [ $this, 'render_' . $name ],
				]
			);
		}
	}

	/** A small inline subset: bold, italic, code, spans, links and footnote markers. */
	private static function rich( mixed $value ): string {
		return wp_kses(
			(string) $value,
			[
				'strong' => [],
				'em'     => [],
				'code'   => [],
				'mark'   => [],
				'span'   => [ 'class' => true ],
				'br'     => [],
				'sup'    => [ 'class' => true, 'data-fn' => true ],
				'a'      => [ 'href' => true, 'id' => true, 'rel' => true, 'target' => true ],
			]
		);
	}

	private static function tone( mixed $tone ): string {
		return in_array( $tone, self::TONES, true ) ? $tone : 'slate';
	}

	/** Anchor of a section or card, shared with the table of contents. */
	public static function anchor( array $attributes ): string {
		$name = (string) ( $attributes['anchor'] ?? '' );
		if ( '' === $name ) {
			$name = (string) ( ( $attributes['navLabel'] ?? '' ) ?: ( $attributes['title'] ?? '' ) );
		}
		return sanitize_title( remove_accents( wp_strip_all_tags( $name ) ) );
	}

	public function render_section( array $a, string $content ): string {
		$id = self::anchor( $a );
		return '<section class="section-block"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>'
			. ( '' !== $a['label'] ? '<span class="section-label">' . esc_html( $a['label'] ) . '</span>' : '' )
			. ( '' !== $a['title'] ? '<h2>' . self::rich( $a['title'] ) . '</h2>' : '' )
			. $content . '</section>';
	}

	public function render_stats( array $a, string $content ): string {
		return '<div class="kpi-grid">' . $content . '</div>';
	}

	public function render_stat( array $a ): string {
		$tone = self::tone( $a['tone'] );
		$bars = '';
		foreach ( $a['bars'] as $bar ) {
			$width = max( 0, min( 100, (float) str_replace( ',', '.', (string) ( $bar['percent'] ?? 0 ) ) ) );
			$bars .= '<div class="mini-bar-row"><span>' . esc_html( (string) ( $bar['label'] ?? '' ) ) . '</span><span>' . esc_html( (string) ( $bar['value'] ?? '' ) ) . '</span></div>'
				. '<div class="bar-track"><div class="bar-fill ' . self::tone( $bar['tone'] ?? $tone ) . '" style="width:' . $width . '%"></div></div>';
		}
		return '<article class="kpi-card"><div class="kpi-top"><span class="kpi-label">' . esc_html( $a['label'] ) . '</span>'
			. ( '' !== $a['badge'] ? '<span class="kpi-badge ' . $tone . '">' . esc_html( $a['badge'] ) . '</span>' : '' )
			. '</div><div class="kpi-value">' . esc_html( $a['value'] ) . '</div><p class="kpi-desc">' . self::rich( $a['description'] ) . '</p>'
			. ( '' !== $bars ? '<div class="mini-bar-wrap">' . $bars . '</div>' : '' ) . '</article>';
	}

	public function render_table( array $a, string $content ): string {
		return '<div class="table-wrap' . ( $a['numbered'] ? ' is-numbered' : '' ) . '"><div class="table-masthead"><div class="table-masthead-left">'
			. ( '' !== $a['kicker'] ? '<div class="table-kicker">' . esc_html( $a['kicker'] ) . '</div>' : '' )
			. '<div class="table-caption">' . esc_html( $a['caption'] ) . '</div></div>'
			. ( '' !== $a['tag'] ? '<div class="table-masthead-tag">' . esc_html( $a['tag'] ) . '</div>' : '' )
			. '</div><div class="table-scroll">' . $content . '</div>'
			. ( '' !== $a['footnote'] ? '<div class="table-footnote">' . self::rich( $a['footnote'] ) . '</div>' : '' ) . '</div>';
	}

	public function render_timeline( array $a, string $content ): string {
		preg_match_all( '/<article class="timeline-item"[^>]*?data-quarter="q([1-4])"/', $content, $quarters );
		preg_match_all( '/<article class="timeline-item"[^>]*?data-group="([^"]+)"/', $content, $groups );
		$rows   = '';
		$labels = [ 1 => __( 'I. Çeyrek (Oca–Mar)', 'almanak' ), 2 => __( 'II. Çeyrek (Nis–Haz)', 'almanak' ), 3 => __( 'III. Çeyrek (Tem–Eyl)', 'almanak' ), 4 => __( 'IV. Çeyrek (Eki–Ara)', 'almanak' ) ];
		$used   = array_unique( $quarters[1] );
		sort( $used );
		$options = [];
		foreach ( $used as $q ) {
			$options[ 'q' . $q ] = $labels[ (int) $q ];
		}
		$rows .= self::filter_row( 'quarter', __( 'Dönem:', 'almanak' ), $options, 'filter-btn' );
		$options = [];
		foreach ( array_unique( $groups[1] ) as $group ) {
			$options[ $group ] = html_entity_decode( $group, ENT_QUOTES, 'UTF-8' );
		}
		$rows .= self::filter_row( 'group', __( 'Tema:', 'almanak' ), $options, 'theme-chip' );
		$total = substr_count( $content, '<article class="timeline-item"' );
		return '<div class="almanak-filterable">' . ( $rows ? '<div class="timeline-controls">' . $rows . '</div>' . self::counter( $total ) : '' )
			. '<div class="timeline-list">' . $content . '</div></div>';
	}

	/** One row of filter buttons; nothing when there is nothing to choose between. */
	private static function filter_row( string $key, string $label, array $options, string $class ): string {
		if ( count( $options ) < 2 ) {
			return '';
		}
		$out = '<div class="filter-row" data-filter="' . esc_attr( $key ) . '"><span class="filter-row-label">' . esc_html( $label ) . '</span>'
			. '<button type="button" class="' . $class . ' active" data-value="">' . esc_html__( 'Tümü', 'almanak' ) . '</button>';
		foreach ( $options as $value => $text ) {
			$out .= '<button type="button" class="' . $class . '" data-value="' . esc_attr( (string) $value ) . '">' . esc_html( $text ) . '</button>';
		}
		return $out . '</div>';
	}

	private static function counter( int $total ): string {
		return '<div class="timeline-status"><span><span class="almanak-shown">' . $total . '</span> / ' . $total . ' ' . esc_html__( 'kayıt gösteriliyor', 'almanak' ) . '</span></div>';
	}

	public function render_chart( array $a ): string {
		if ( ! $a['tabs'] ) {
			return '';
		}
		$number = static fn( mixed $v ): float => (float) str_replace( ',', '.', (string) $v );
		$tabs   = '';
		$panes  = '';
		foreach ( array_values( $a['tabs'] ) as $i => $tab ) {
			$rows = (array) ( $tab['rows'] ?? [] );
			$min  = $number( $tab['min'] ?? 0 );
			$max  = $number( $tab['max'] ?? 0 );
			if ( $max <= $min ) {
				$max = 1.1 * max( 1, ...array_map( static fn( $r ): float => max( $number( $r['value'] ?? 0 ), $number( $r['value2'] ?? 0 ) ), $rows ?: [ [] ] ) );
			}
			$height = static fn( float $v ): int => (int) max( 12, min( 130, round( ( $v - $min ) / ( $max - $min ) * 130 ) ) );
			$bars   = '';
			foreach ( $rows as $r ) {
				$paired = '' !== (string) ( $r['value2'] ?? '' );
				$bar    = $paired
					? '<div class="bc-bar slate" style="height:' . $height( $number( $r['value'] ) ) . 'px"></div><div class="bc-bar crimson" style="height:' . $height( $number( $r['value2'] ) ) . 'px"></div>'
					: '<div class="bc-bar single ' . self::tone( $r['tone'] ?? '' ) . '" style="height:' . $height( $number( $r['value'] ?? 0 ) ) . 'px"></div>';
				$bars .= '<div class="bc-col"><div class="bc-val">' . esc_html( (string) ( $r['text'] ?? '' ) ) . '<br><span class="bc-sub">' . esc_html( (string) ( $r['sub'] ?? '' ) ) . '</span></div><div class="bc-pair">' . $bar . '</div><div class="bc-lbl">' . esc_html( (string) ( $r['label'] ?? '' ) ) . '</div></div>';
			}
			$legend = '';
			foreach ( (array) ( $tab['legend'] ?? [] ) as $l ) {
				$tone    = self::tone( $l['tone'] ?? '' );
				$legend .= '<span><span class="legend-dot" style="background:var(--' . ( 'crimson' === $tone ? 'accent' : $tone ) . ')"></span>' . esc_html( (string) ( $l['text'] ?? '' ) ) . '</span>';
			}
			$tabs  .= '<button type="button" class="chart-tab' . ( 0 === $i ? ' active' : '' ) . '" data-tab="' . $i . '">' . esc_html( (string) ( $tab['name'] ?? $i + 1 ) ) . '</button>';
			$panes .= '<div class="chart-body" data-pane="' . $i . '"' . ( $i ? ' hidden' : '' ) . '><h3 class="chart-panel-title">' . esc_html( (string) ( $tab['title'] ?? '' ) ) . '</h3><div class="chart-legend">' . $legend . '</div>'
				. '<div class="chart-scroll"><div class="bar-chart-grid" style="grid-template-columns:repeat(' . max( 1, count( $rows ) ) . ',minmax(34px,1fr))">' . $bars . '</div></div>'
				. ( ! empty( $tab['note'] ) ? '<div class="chart-note">' . esc_html( (string) $tab['note'] ) . '</div>' : '' ) . '</div>';
		}
		return '<div class="chart-panel"><div class="chart-panel-head"><div class="chart-tabs">' . $tabs . '</div></div>' . $panes . '</div>';
	}

	public function render_archive( array $a ): string {
		$items = (array) $a['items'];
		if ( ! $items ) {
			return '';
		}
		$rows = '<div class="filter-row"><span class="filter-row-label">' . esc_html__( 'Ara:', 'almanak' ) . '</span><input type="search" class="archive-search-input" placeholder="' . esc_attr__( 'Başlık, yazar veya konu ara…', 'almanak' ) . '"></div>';
		foreach ( [ 'kind' => __( 'Tür:', 'almanak' ), 'rel' => __( 'Kapsam:', 'almanak' ), 'theme' => __( 'Tema:', 'almanak' ), 'author' => __( 'Yazar:', 'almanak' ) ] as $key => $label ) {
			$values = array_values( array_unique( array_filter( array_map( static fn( $item ): string => (string) ( $item[ $key ] ?? '' ), $items ) ) ) );
			if ( 'author' !== $key || count( $values ) <= 8 ) {
				$rows .= self::filter_row( $key, $label, array_combine( $values, $values ), 'theme' === $key ? 'theme-chip' : 'filter-btn' );
			}
		}
		$cards     = '';
		$site_host = function_exists( 'home_url' ) && function_exists( 'wp_parse_url' ) ? (string) wp_parse_url( home_url(), PHP_URL_HOST ) : '';
		foreach ( $items as $item ) {
			$get      = static fn( string $k ): string => (string) ( $item[ $k ] ?? '' );
			$url      = esc_url( $get( 'url' ) );
			$host     = '' !== $url && function_exists( 'wp_parse_url' ) ? (string) wp_parse_url( $url, PHP_URL_HOST ) : '';
			$external = '' !== $host && '' !== $site_host && 0 !== strcasecmp( $host, $site_host ) ? ' target="_blank" rel="noopener noreferrer"' : '';
			$pills    = ( '' !== $get( 'rel' ) ? '<span class="arc-type-pill ' . ( str_starts_with( $get( 'rel' ), 'Doğrudan' ) ? 'direct' : 'related' ) . '">' . esc_html( $get( 'rel' ) ) . '</span>' : '' )
				. ( '' !== $get( 'author' ) ? '<span class="arc-author-pill">' . esc_html( $get( 'author' ) ) . '</span>' : '' );
			$data     = '';
			foreach ( [ 'kind', 'rel', 'theme', 'author' ] as $key ) {
				$data .= ' data-' . $key . '="' . esc_attr( $get( $key ) ) . '"';
			}
			$cards .= '<article class="archive-card"' . $data . '><div class="arc-card-top"><span>' . esc_html( $get( 'date' ) ) . '</span><div class="arc-pill-group">' . $pills . '</div></div>'
				. '<h4><a class="arc-ext-link" href="' . $url . '"' . $external . '>' . esc_html( $get( 'title' ) ) . '</a></h4><p>' . self::rich( $get( 'desc' ) ) . '</p>'
				. '<a class="arc-jump" href="' . $url . '"' . $external . '>' . esc_html__( '→ Yazıyı oku', 'almanak' ) . '</a></article>';
		}
		return '<div class="almanak-filterable"><div class="timeline-controls">' . $rows . '</div>' . self::counter( count( $items ) ) . '<div class="archive-grid">' . $cards . '</div></div>';
	}

	public function render_notes( array $a ): string {
		$out = '';
		foreach ( (array) $a['items'] as $note ) {
			$id   = sanitize_title( (string) ( $note['id'] ?? '' ) );
			$out .= '<li' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . wp_kses_post( (string) ( $note['text'] ?? '' ) ) . '</li>';
		}
		return '' === $out ? '' : '<ol class="footnotes-list">' . $out . '</ol>';
	}

	/** Quarter 1-4 of a "YYYY-MM-DD" date, 0 when there is none. */
	public static function quarter( string $date ): int {
		return preg_match( '/^\d{4}-(0[1-9]|1[0-2])-\d{2}/', $date, $m ) ? intdiv( (int) $m[1] + 2, 3 ) : 0;
	}

	public function render_event( array $a, string $content ): string {
		// A chosen date wins; imported events carry the quarter of their written date instead.
		$quarter = self::quarter( $a['date'] ) ?: ( $a['quarter'] >= 1 && $a['quarter'] <= 4 ? $a['quarter'] : 0 );
		$label   = $a['dateLabel'];
		if ( '' === $label && self::quarter( $a['date'] ) ) {
			$label = (string) mysql2date( get_option( 'date_format' ), substr( $a['date'], 0, 10 ) . ' 00:00:00' );
		}
		$names = [ 1 => __( 'I. Çeyrek', 'almanak' ), 2 => __( 'II. Çeyrek', 'almanak' ), 3 => __( 'III. Çeyrek', 'almanak' ), 4 => __( 'IV. Çeyrek', 'almanak' ) ];
		return '<article class="timeline-item"' . ( $quarter ? ' data-quarter="q' . $quarter . '"' : '' ) . ( '' !== $a['group'] ? ' data-group="' . esc_attr( $a['group'] ) . '"' : '' ) . '><div class="tl-head">'
			. ( '' !== $label ? '<span class="tl-date">' . esc_html( $label ) . '</span>' : '' )
			. ( $quarter ? '<span class="tl-quarter">' . esc_html( $names[ $quarter ] ) . '</span>' : '' )
			. ( '' !== $a['topic'] ? '<span class="tl-tag">' . esc_html( $a['topic'] ) . '</span>' : '' )
			. '</div><h4>' . self::rich( $a['title'] ) . '</h4>' . $content . '</article>';
	}

	public function render_grid( array $a, string $content ): string {
		return '<div class="scenario-grid">' . $content . '</div>';
	}

	public function render_card( array $a, string $content ): string {
		$title = self::rich( $a['title'] );
		$note  = self::rich( $a['note'] );
		return match ( $a['variant'] ) {
			'phase'    => '<div class="ceasefire-phase"><div class="phase-num">' . esc_html( $a['kicker'] ) . '</div><div class="phase-date">' . $title . '</div><div class="phase-desc card-body">' . $content . '</div></div>',
			'scenario' => '<article class="scenario-card"><span class="scenario-num">' . esc_html( $a['kicker'] ) . '</span><h4>' . $title . '</h4><div class="card-body">' . $content . '</div>'
				. ( '' !== $note ? '<div class="scenario-risk">' . $note . '</div>' : '' ) . '</article>',
			default    => '<article class="pillar-card ' . self::tone( $a['tone'] ) . '-border" id="' . esc_attr( self::anchor( $a ) ) . '"><h3>' . $title . '</h3><div class="card-body">' . $content . '</div></article>',
		};
	}

	public function render_reading( array $a ): string {
		$items = '';
		foreach ( $a['posts'] as $id ) {
			$post = get_post( (int) $id );
			// Drafts, private and password protected posts never leak into a public almanac.
			if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
				continue;
			}
			$excerpt = has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) ), 22, '…' );
			$items  .= '<li><strong><a class="arc-ext-link" href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></strong> '
				. '<span class="arc-meta">(' . esc_html( get_the_author_meta( 'display_name', (int) $post->post_author ) . ', ' . get_the_date( '', $post ) ) . ')</span> — ' . esc_html( $excerpt ) . '</li>';
		}
		if ( '' === $items ) {
			return '';
		}
		return '<div class="archive-callout"><div class="archive-callout-header">' . esc_html( $a['heading'] ?: __( 'İlgili Okumalar', 'almanak' ) ) . '</div><ul>' . $items . '</ul></div>';
	}

	public function render_directory(): string {
		wp_enqueue_style( 'almanak', ALMANAK_PLUGIN_URL . 'assets/css/almanak.css', [], ALMANAK_VERSION );
		if ( ! Page::in_theme() ) {
			return Page::directory();
		}
		wp_enqueue_style( 'almanak-embed', ALMANAK_PLUGIN_URL . 'assets/css/embed.css', [], ALMANAK_VERSION );
		return '<div class="almanak-embed almanak-directory alignwide">' . Page::directory() . '</div>';
	}
}

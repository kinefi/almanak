<?php

declare(strict_types=1);

namespace Almanak;

use DOMElement;
use DOMNode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns one of the hand-made almanac pages into editable blocks. Anything it does not recognise is kept as a
 * "Custom HTML" block and reported, so nothing silently disappears.
 */
final class Converter {
	private \DOMDocument $dom;
	private string $script = '';
	/** @var string[] */
	public array $unknown = [];
	/** @var array<string, string> */
	public array $fields   = [ 'title' => '', 'excerpt' => '', 'kicker' => '', 'period' => '', 'publisher' => '' ];
	public int $cover_id   = 0;
	public string $cover_url = '';

	/** @param callable(string, string): array{0: int, 1: string} $store_image Saves a data: URI, returns ID and address. */
	public function __construct( private $store_image ) {}

	public function convert( string $html ): string {
		preg_match_all( '~<script\b[^>]*>(.*?)</script>~is', $html, $scripts );
		$this->script = implode( "\n", $scripts[1] );
		$html         = (string) preg_replace( '~<(script|style)\b[^>]*>.*?</\1>~is', '', $html );

		$this->dom = new \DOMDocument();
		$previous  = libxml_use_internal_errors( true );
		$this->dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$this->read_hero();

		$main = $this->dom->getElementsByTagName( 'main' )->item( 0 );
		if ( ! $main ) {
			return '';
		}

		$names = [];
		foreach ( $this->all( 'header-nav' ) as $nav ) {
			foreach ( $nav->getElementsByTagName( 'a' ) as $a ) {
				$names[ ltrim( $a->getAttribute( 'href' ), '#' ) ] = trim( (string) preg_replace( '/\s*\(\d+\)\s*$/', '', $this->text( $a ) ) );
			}
		}

		$out = '';
		foreach ( $this->elements( $main ) as $element ) {
			if ( 'section' === $element->tagName ) {
				$out .= $this->section( $element, $names );
			} elseif ( ! $this->has( $element, 'mobile-toc' ) ) {
				$out .= $this->node( $element );
			}
		}
		return $out;
	}

	private function read_hero(): void {
		$h1                     = $this->dom->getElementsByTagName( 'h1' )->item( 0 );
		$this->fields['title']  = $h1 ? $this->text( $h1 ) : '';
		$subtitle               = $this->all( 'hero-subtitle' )[0] ?? null;
		$this->fields['excerpt'] = $subtitle ? $this->text( $subtitle ) : '';
		$pill                   = $this->all( 'kicker-pill' )[0] ?? null;
		$this->fields['kicker'] = $pill ? $this->text( $pill ) : '';
		foreach ( $this->all( 'hero-meta-bar' ) as $bar ) {
			foreach ( $this->elements( $bar ) as $span ) {
				$text = $this->text( $span );
				if ( preg_match( '/^(İnceleme Dönemi|Dönem|Kapsam):\s*(.+)$/u', $text, $m ) ) {
					$this->fields['period'] = $m[2];
				} elseif ( preg_match( '/^(Yayın|Hazırlayan):\s*(.+)$/u', $text, $m ) ) {
					$this->fields['publisher'] = $m[2];
				}
			}
		}
	}

	/* ---------- DOM helpers ---------- */

	/** @return DOMElement[] */
	private function elements( DOMNode $node ): array {
		return array_values( array_filter( iterator_to_array( $node->childNodes, false ), static fn( $c ): bool => $c instanceof DOMElement ) );
	}

	private function has( DOMElement $e, string $class ): bool {
		return in_array( $class, preg_split( '/\s+/', $e->getAttribute( 'class' ) ) ?: [], true );
	}

	/** @return DOMElement[] */
	private function all( string $class, ?DOMNode $context = null ): array {
		$query = './/*[contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")]';
		return iterator_to_array( ( new \DOMXPath( $this->dom ) )->query( $query, $context ?? $this->dom->documentElement ), false );
	}

	private function first( string $class, DOMNode $context ): ?DOMElement {
		return $this->all( $class, $context )[0] ?? null;
	}

	private function text( ?DOMNode $node ): string {
		return $node ? trim( (string) preg_replace( '/\s+/u', ' ', $node->textContent ) ) : '';
	}

	private function html( DOMNode $node ): string {
		return (string) preg_replace_callback(
			'/&(?!(?:amp|lt|gt|quot);)[a-zA-Z][a-zA-Z0-9]*;/',
			static fn( array $m ): string => html_entity_decode( $m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			(string) $this->dom->saveHTML( $node )
		);
	}

	private function inner( ?DOMNode $node ): string {
		if ( ! $node ) {
			return '';
		}
		$out = '';
		foreach ( $node->childNodes as $child ) {
			$out .= $this->html( $child );
		}
		return trim( (string) preg_replace( '/\s+/u', ' ', $out ) );
	}

	private function tone( DOMElement $e ): string {
		foreach ( [ 'crimson', 'slate', 'amber', 'olive' ] as $tone ) {
			if ( $this->has( $e, $tone ) || $this->has( $e, $tone . '-border' ) ) {
				return $tone;
			}
		}
		return 'slate';
	}

	/* ---------- Block markup ---------- */

	private static function block( string $name, array $attributes = [], ?string $body = null ): string {
		$attributes = array_filter( $attributes, static fn( $v ): bool => '' !== $v && [] !== $v && null !== $v );
		$head       = '<!-- wp:' . $name . ( $attributes ? ' ' . serialize_block_attributes( $attributes ) : '' );
		return null === $body ? $head . " /-->\n\n" : $head . " -->\n" . $body . "\n<!-- /wp:" . $name . " -->\n\n";
	}

	private static function paragraph( string $html, string $class = '' ): string {
		return self::block( 'paragraph', [ 'className' => $class ], '<p' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . $html . '</p>' );
	}

	/** @param string[] $items */
	private static function bullets( array $items, string $class = '' ): string {
		$inner = '';
		foreach ( $items as $item ) {
			$inner .= self::block( 'list-item', [], '<li>' . $item . '</li>' );
		}
		return self::block( 'list', [ 'className' => $class ], '<ul class="wp-block-list' . ( $class ? ' ' . $class : '' ) . '">' . trim( $inner ) . '</ul>' );
	}

	private static function group( string $class, string $inner ): string {
		return self::block( 'group', [ 'className' => $class, 'layout' => [ 'type' => 'default' ] ], '<div class="wp-block-group ' . esc_attr( $class ) . '">' . trim( $inner ) . '</div>' );
	}

	/* ---------- Content ---------- */

	private function section( DOMElement $section, array $names ): string {
		$id    = $section->getAttribute( 'id' );
		$label = '';
		$title = '';
		$out   = '';
		foreach ( $this->elements( $section ) as $element ) {
			if ( '' === $label && $this->has( $element, 'section-label' ) ) {
				$label = $this->text( $element );
			} elseif ( '' === $title && 'h2' === $element->tagName ) {
				$title = $this->inner( $element );
			} else {
				$out .= $this->node( $element, $section );
			}
		}
		return self::block( 'almanak/section', [ 'label' => $label, 'title' => $title, 'navLabel' => $names[ $id ] ?? '', 'anchor' => $id ], trim( $out ) );
	}

	private function node( DOMElement $e, ?DOMElement $section = null ): string {
		$tag = $e->tagName;
		if ( 'p' === $tag ) {
			return self::paragraph( $this->inner( $e ), $this->has( $e, 'lead-paragraph' ) ? 'lead-paragraph' : '' );
		}
		if ( 'h3' === $tag || 'h4' === $tag ) {
			return self::block( 'heading', 'h3' === $tag ? [ 'level' => 3 ] : [ 'level' => 4 ], '<' . $tag . ' class="wp-block-heading">' . $this->inner( $e ) . '</' . $tag . '>' );
		}
		if ( 'figure' === $tag && $this->first( 'photo-frame', $e ) ) {
			return $this->photo( $e );
		}
		if ( 'blockquote' === $tag ) {
			$quote = '';
			foreach ( $e->getElementsByTagName( 'p' ) as $p ) {
				$quote .= self::paragraph( $this->inner( $p ) );
			}
			$cite = $e->getElementsByTagName( 'cite' )->item( 0 );
			return self::block( 'quote', [], '<blockquote class="wp-block-quote">' . trim( $quote ) . ( $cite ? '<cite>' . $this->inner( $cite ) . '</cite>' : '' ) . '</blockquote>' );
		}
		if ( $this->has( $e, 'photo-diptych' ) ) {
			return self::group( 'photo-diptych', implode( '', array_map( fn( DOMElement $f ): string => $this->photo( $f ), $this->elements( $e ) ) ) );
		}
		if ( $this->has( $e, 'archive-callout' ) ) {
			$items = [];
			foreach ( $e->getElementsByTagName( 'li' ) as $li ) {
				$items[] = $this->inner( $li );
			}
			return self::group( 'archive-callout', self::paragraph( $this->inner( $this->first( 'archive-callout-header', $e ) ), 'archive-callout-header' ) . self::bullets( $items ) );
		}
		if ( $this->has( $e, 'kpi-grid' ) ) {
			return self::block( 'almanak/stats', [], trim( implode( '', array_map( fn( DOMElement $c ): string => $this->stat( $c ), $this->all( 'kpi-card', $e ) ) ) ) );
		}
		if ( $this->has( $e, 'table-wrap' ) || $this->has( $e, 'table-card' ) ) {
			return $this->table( $e );
		}
		if ( $this->has( $e, 'chart-panel' ) || $this->has( $e, 'chart-box' ) ) {
			return $this->chart();
		}
		if ( $this->has( $e, 'timeline-list' ) ) {
			return $this->timeline( $e, $section );
		}
		if ( $this->has( $e, 'pillar-card' ) ) {
			return $this->pillar( $e );
		}
		if ( $this->has( $e, 'ceasefire-strip' ) || $this->has( $e, 'scenario-grid' ) ) {
			return self::block( 'almanak/grid', [], trim( implode( '', array_map( fn( DOMElement $c ): string => $this->card( $c ), $this->elements( $e ) ) ) ) );
		}
		if ( $this->has( $e, 'archive-grid' ) ) {
			return $this->archive( $e, $section );
		}
		if ( $this->has( $e, 'footnotes-list' ) ) {
			$notes = [];
			foreach ( $this->elements( $e ) as $li ) {
				$notes[] = [ 'id' => $li->getAttribute( 'id' ), 'text' => $this->inner( $li ) ];
			}
			return self::block( 'almanak/notes', [ 'items' => $notes ] );
		}
		// Filter bars, counters and the archive cards are drawn by the blocks themselves.
		if ( $this->has( $e, 'timeline-controls' ) || $this->has( $e, 'timeline-status' ) || $this->has( $e, 'archive-count-note' ) || $this->has( $e, 'filter-row' ) || $this->has( $e, 'archive-card' ) ) {
			return $this->has( $e, 'archive-card' ) && $section && $this->is_first_card( $e, $section ) && ! $this->first( 'archive-grid', $section ) ? $this->archive( $e, $section ) : '';
		}
		$this->unknown[] = $tag . ( $e->getAttribute( 'class' ) ? '.' . $e->getAttribute( 'class' ) : '' );
		return self::block( 'html', [], $this->html( $e ) );
	}

	private function is_first_card( DOMElement $card, DOMElement $section ): bool {
		return $this->first( 'archive-card', $section ) === $card;
	}

	private function photo( DOMElement $figure ): string {
		$img = $figure->getElementsByTagName( 'img' )->item( 0 );
		if ( ! $img ) {
			return '';
		}
		$url = $img->getAttribute( 'src' );
		$id  = 0;
		if ( str_starts_with( $url, 'data:' ) ) {
			[ $id, $url ] = ( $this->store_image )( $url, $img->getAttribute( 'alt' ) );
		}
		if ( '' === $this->cover_url && '' !== $url ) {
			$this->cover_id  = $id;
			$this->cover_url = $url;
		}
		$badge   = $this->inner( $this->first( 'photo-tag-badge', $figure ) );
		$caption = $this->inner( $this->first( 'photo-caption-text', $figure ) );
		$credit  = $this->inner( $this->first( 'photo-credit', $figure ) );
		$full    = ( $badge ? '<strong>' . $badge . '</strong> · ' : '' ) . $caption . ( $credit ? '<br><em>' . $credit . '</em>' : '' );
		$class   = $this->has( $figure, 'hero-lead-photo' ) ? 'hero-lead-photo' : '';

		return self::block(
			'image',
			[ 'id' => $id ?: '', 'className' => $class ],
			'<figure class="wp-block-image' . ( $class ? ' ' . $class : '' ) . '"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $img->getAttribute( 'alt' ) ) . '"' . ( $id ? ' class="wp-image-' . $id . '"' : '' ) . '/>'
			. ( $full ? '<figcaption class="wp-element-caption">' . $full . '</figcaption>' : '' ) . '</figure>'
		);
	}

	private function stat( DOMElement $card ): string {
		$badge  = $this->first( 'kpi-badge', $card );
		$labels = $this->all( 'mini-bar-row', $card );
		$fills  = $this->all( 'bar-fill', $card );
		$bars   = [];
		foreach ( $labels as $i => $row ) {
			$spans = $this->elements( $row );
			$fill  = $fills[ $i ] ?? null;
			preg_match( '/width:\s*([\d.]+)%/', $fill ? $fill->getAttribute( 'style' ) : '', $m );
			$bars[] = [ 'label' => $this->text( $spans[0] ?? null ), 'value' => $this->text( $spans[1] ?? null ), 'percent' => $m[1] ?? '0', 'tone' => $fill ? $this->tone( $fill ) : 'slate' ];
		}
		return self::block(
			'almanak/stat',
			[
				'label'       => $this->text( $this->first( 'kpi-label', $card ) ),
				'badge'       => $this->text( $badge ),
				'tone'        => $badge ? $this->tone( $badge ) : 'slate',
				'value'       => $this->text( $this->first( 'kpi-value', $card ) ),
				'description' => $this->inner( $this->first( 'kpi-desc', $card ) ),
				'bars'        => $bars,
			]
		);
	}

	private function table( DOMElement $wrap ): string {
		$table    = $wrap->getElementsByTagName( 'table' )->item( 0 );
		$sections = [ 'thead' => '', 'tbody' => '' ];
		$numbered = false;
		foreach ( $table ? $table->getElementsByTagName( 'tr' ) : [] as $row ) {
			$cells = '';
			$head  = false;
			foreach ( $this->elements( $row ) as $i => $cell ) {
				$head     = 'th' === $cell->tagName;
				$numbered = $numbered || ( 0 === $i && $this->has( $cell, 'tbl-num-col' ) );
				$blocks   = $this->elements( $cell );
				if ( $this->has( $cell, 'tbl-topic-col' ) ) {
					$content = '<strong>' . $this->inner( $this->first( 'tbl-topic-title', $cell ) ) . '</strong>';
					$sub     = $this->inner( $this->first( 'tbl-topic-sub', $cell ) );
					$content .= $sub ? '<br><em>' . $sub . '</em>' : '';
				} elseif ( $blocks && 'div' === $blocks[0]->tagName ) {
					$content = implode( '<br>', array_map( fn( DOMElement $d ): string => $this->inner( $d ), $blocks ) );
				} else {
					$content = $this->inner( $cell );
				}
				$cells .= '<' . $cell->tagName . '>' . $content . '</' . $cell->tagName . '>';
			}
			$sections[ $head ? 'thead' : 'tbody' ] .= '<tr>' . $cells . '</tr>';
		}
		$markup = '';
		foreach ( $sections as $tag => $rows ) {
			$markup .= $rows ? "<$tag>$rows</$tag>" : '';
		}
		return self::block(
			'almanak/table',
			[
				'kicker'   => $this->text( $this->first( 'table-kicker', $wrap ) ?? $this->first( 'table-masthead-kicker', $wrap ) ),
				'caption'  => $this->text( $this->first( 'table-caption', $wrap ) ?? $this->first( 'table-card-header', $wrap ) ),
				'tag'      => $this->text( $this->first( 'table-masthead-tag', $wrap ) ?? $this->first( 'table-masthead-badge', $wrap ) ),
				'footnote' => $this->inner( $this->first( 'table-footnote', $wrap ) ),
				'numbered' => $numbered,
			],
			trim( self::block( 'table', [ 'hasFixedLayout' => false ], '<figure class="wp-block-table"><table>' . $markup . '</table></figure>' ) )
		);
	}

	private static function color_tone( string $raw ): string {
		foreach ( [ 'crimson', 'slate', 'amber', 'olive' ] as $tone ) {
			if ( str_contains( $raw, $tone ) ) {
				return $tone;
			}
		}
		if ( str_contains( $raw, 'accent' ) || str_contains( $raw, 'violet' ) ) {
			return 'crimson';
		}
		return 'slate';
	}

	private function chart(): string {
		$charts = JsData::constant( $this->script, 'CHARTS' ) ?? JsData::constant( $this->script, 'chartData' );
		if ( ! is_array( $charts ) ) {
			$this->unknown[] = 'chart';
			return '';
		}
		$buttons = [];
		foreach ( $this->all( 'chart-tab' ) as $button ) {
			$buttons[ $button->getAttribute( 'data-chart' ) ] = $this->text( $button );
		}
		// Divisor written into the drawing code for two-bar charts, when the data has no "max".
		$paired_max = preg_match( '~it\.a\s*/\s*(\d+)\)~', $this->script, $m ) ? (float) $m[1] : 0;

		$tabs = [];
		foreach ( $charts as $key => $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$paired = ! empty( $c['paired'] );
			$min    = 0;
			$max    = (float) ( $c['max'] ?? ( $paired ? $paired_max : 0 ) );
			if ( isset( $c['scale'] ) && preg_match( '~\(v\s*-\s*([\d.]+)\)\s*/\s*([\d.]+)~', (string) $c['scale'], $m ) ) {
				$min = (float) $m[1];
				$max = (float) $m[1] + (float) $m[2];
			}
			$rows = [];
			if ( is_array( $c['rows'] ?? null ) ) {
				foreach ( $c['rows'] as $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					if ( isset( $item['pct'] ) ) {
						$value = (string) $item['pct'];
						$text  = (string) ( $item['val'] ?? $item['text'] ?? $item['pct'] );
						if ( 0.0 === $max ) {
							$max = 100.0;
						}
					} else {
						$value = (string) ( $item['val'] ?? $item['v'] ?? 0 );
						$text  = (string) ( $item['text'] ?? $item['txt'] ?? $value );
						if ( isset( $item['max'] ) && (float) $item['max'] > $max ) {
							$max = (float) $item['max'];
						}
					}
					$rows[] = [
						'label'  => (string) ( $item['label'] ?? $item['l'] ?? '' ),
						'value'  => $value,
						'value2' => '',
						'text'   => $text,
						'sub'    => '–' === ( $item['sub'] ?? '' ) ? '' : (string) ( $item['sub'] ?? '' ),
						'tone'   => self::color_tone( (string) ( $item['color'] ?? $item['c'] ?? 'slate' ) ),
					];
				}
			} else {
				foreach ( $c['items'] ?? [] as $item ) {
					if ( $paired ) {
						$format = static fn( float $v ): string => $v >= 1000 ? number_format( $v / 1000, 1, ',', '.' ) . 'B' : '%' . number_format( $v, 1, ',', '.' );
						$rows[] = [ 'label' => $item['l'], 'value' => (string) $item['a'], 'value2' => (string) $item['b'], 'text' => $format( (float) $item['b'] ), 'sub' => $format( (float) $item['a'] ), 'tone' => 'crimson' ];
					} else {
						$rows[] = [ 'label' => $item['l'], 'value' => (string) $item['v'], 'value2' => '', 'text' => (string) ( $item['txt'] ?? $item['v'] ), 'sub' => '–' === ( $item['sub'] ?? '' ) ? '' : (string) ( $item['sub'] ?? '' ), 'tone' => (string) ( $item['c'] ?? 'slate' ) ];
					}
				}
			}
			$legend_items = [];
			if ( is_array( $c['legend'] ?? null ) ) {
				foreach ( $c['legend'] as $l ) {
					if ( is_array( $l ) ) {
						$legend_items[] = [
							'tone' => self::color_tone( (string) ( $l['color'] ?? $l['tone'] ?? 'slate' ) ),
							'text' => trim( wp_strip_all_tags( (string) ( $l['label'] ?? $l['text'] ?? '' ) ) ),
						];
					}
				}
			} else {
				preg_match_all( '~var\(--(slate|amber|olive|accent|violet)\)"></span>(.*?)</span>~s', (string) ( $c['legend'] ?? '' ), $legend, PREG_SET_ORDER );
				$legend_items = array_map( static fn( array $l ): array => [ 'tone' => self::color_tone( $l[1] ), 'text' => trim( wp_strip_all_tags( $l[2] ) ) ], $legend );
			}
			$note = (string) ( $c['note'] ?? '' );
			$tabs[] = [
				'name'   => $buttons[ $key ] ?? $key,
				'title'  => (string) ( $c['title'] ?? $c['heading'] ?? '' ),
				'note'   => $note,
				'min'    => (string) $min,
				'max'    => (string) $max,
				'legend' => $legend_items,
				'rows'   => $rows,
			];
		}
		return self::block( 'almanak/chart', [ 'tabs' => $tabs ] );
	}

	/** Button labels of the filter bars in a section: data-attribute => [ row label, [ value => label ] ]. */
	private function filters( DOMElement $section ): array {
		$out = [];
		foreach ( $this->all( 'filter-row', $section ) as $row ) {
			$heading = $this->text( $this->first( 'filter-row-label', $row ) );
			foreach ( $row->getElementsByTagName( 'button' ) as $button ) {
				foreach ( $button->attributes as $attribute ) {
					if ( str_starts_with( $attribute->name, 'data-' ) && 'all' !== $attribute->value ) {
						$key                               = substr( $attribute->name, 5 );
						$out[ $key ]['label']              = $heading;
						$out[ $key ]['options'][ $attribute->value ] = trim( (string) preg_replace( '/\s*\(\d+\)\s*$/', '', $this->text( $button ) ) );
					}
				}
			}
		}
		return $out;
	}

	private function timeline( DOMElement $list, ?DOMElement $section ): string {
		$groups = $section ? ( $this->filters( $section )['topic']['options'] ?? [] ) : [];
		$events = '';
		foreach ( $this->elements( $list ) as $item ) {
			if ( ! $this->has( $item, 'timeline-item' ) ) {
				continue;
			}
			$body = '';
			foreach ( $this->elements( $item ) as $child ) {
				if ( $this->has( $child, 'tl-head' ) || 'h4' === $child->tagName ) {
					continue;
				}
				if ( $this->has( $child, 'tl-ref' ) ) {
					$body .= self::paragraph( '<a href="' . esc_url( $child->getAttribute( 'href' ) ) . '">' . $this->inner( $child ) . '</a>', 'tl-ref' );
				} else {
					$body .= $this->node( $child );
				}
			}
			$topic   = $item->getAttribute( 'data-topic' );
			$quarter = $item->getAttribute( 'data-quarter' ) ?: $item->getAttribute( 'data-q' );
			$events .= self::block(
				'almanak/event',
				[
					'quarter'   => (int) ltrim( strtolower( $quarter ), 'q' ),
					'dateLabel' => $this->text( $this->first( 'tl-date', $item ) ),
					'topic'     => $this->text( $this->first( 'tl-tag', $item ) ),
					'group'     => $groups[ $topic ] ?? $topic,
					'title'     => $this->inner( $item->getElementsByTagName( 'h4' )->item( 0 ) ),
				],
				trim( $body )
			);
		}
		return self::block( 'almanak/timeline', [], trim( $events ) );
	}

	private function pillar( DOMElement $card ): string {
		$title = '';
		$body  = '';
		foreach ( $this->elements( $card ) as $child ) {
			if ( '' === $title && 'h3' === $child->tagName ) {
				$title = $this->inner( $child );
			} elseif ( 'ul' === $child->tagName ) {
				$items = [];
				foreach ( $this->elements( $child ) as $li ) {
					$items[] = $this->inner( $li );
				}
				$body .= self::bullets( $items, 'pillar-list' );
			} else {
				$body .= $this->node( $child );
			}
		}
		return self::block( 'almanak/card', [ 'variant' => 'pillar', 'tone' => $this->tone( $card ), 'title' => $title, 'anchor' => $card->getAttribute( 'id' ) ], trim( $body ) );
	}

	private function card( DOMElement $card ): string {
		if ( $this->has( $card, 'ceasefire-phase' ) ) {
			return self::block( 'almanak/card', [ 'variant' => 'phase', 'kicker' => $this->text( $this->first( 'phase-num', $card ) ), 'title' => $this->inner( $this->first( 'phase-date', $card ) ) ], trim( self::paragraph( $this->inner( $this->first( 'phase-desc', $card ) ) ) ) );
		}
		$body = '';
		foreach ( $card->getElementsByTagName( 'p' ) as $p ) {
			$body .= self::paragraph( $this->inner( $p ) );
		}
		return self::block(
			'almanak/card',
			[
				'variant' => 'scenario',
				'kicker'  => $this->text( $this->first( 'scenario-num', $card ) ),
				'title'   => $this->inner( $card->getElementsByTagName( 'h4' )->item( 0 ) ),
				'note'    => $this->inner( $this->first( 'scenario-risk', $card ) ),
			],
			trim( $body )
		);
	}

	private function archive( DOMElement $at, ?DOMElement $section ): string {
		$items = JsData::constant( $this->script, 'ARCHIVE_ARTICLES' ) ?? JsData::constant( $this->script, 'archiveItems' );
		if ( ! is_array( $items ) ) {
			$items = [];
			foreach ( $this->all( 'archive-card', $section ?? $at ) as $card ) {
				$link = $card->getElementsByTagName( 'a' )->item( 0 );
				$item = [
					'title'  => $this->text( $card->getElementsByTagName( 'h4' )->item( 0 ) ),
					'url'    => $link ? $link->getAttribute( 'href' ) : '',
					'desc'   => $this->inner( $card->getElementsByTagName( 'p' )->item( 0 ) ),
					'author' => $this->text( $this->first( 'arc-author-pill', $card ) ),
					'date'   => '',
				];
				foreach ( $this->first( 'arc-card-top', $card )?->getElementsByTagName( 'span' ) ?? [] as $span ) {
					if ( ! $this->has( $span, 'arc-author-pill' ) && ! $span->getAttribute( 'class' ) ) {
						$item['date'] = $this->text( $span );
					}
				}
				foreach ( $card->attributes as $attribute ) {
					if ( str_starts_with( $attribute->name, 'data-' ) ) {
						$item[ substr( $attribute->name, 5 ) ] = $attribute->value;
					}
				}
				$items[] = $item;
			}
		}

		$roles = [ 'Tema' => 'theme', 'Tür' => 'kind', 'Kategori' => 'kind', 'Kaynak' => 'kind', 'Kapsam' => 'rel', 'İlgililik' => 'rel' ];
		$map   = [];
		foreach ( $section ? $this->filters( $section ) : [] as $key => $filter ) {
			$role = $roles[ rtrim( $filter['label'], ':' ) ] ?? '';
			if ( '' === $role ) {
				continue;
			}
			// The data may name the field differently from the button ("type" shown by data-cat).
			$field = $key;
			if ( ! array_filter( array_column( $items, $key ) ) ) {
				foreach ( [ 'type', 'cat', 'theme', 'rel' ] as $other ) {
					if ( array_intersect( array_column( $items, $other ), array_keys( $filter['options'] ) ) ) {
						$field = $other;
					}
				}
			}
			$map[ $role ] = [ $field, $filter['options'] ];
		}

		$out = [];
		foreach ( $items as $item ) {
			$entry = [];
			foreach ( [ 'date', 'title', 'url', 'author', 'desc' ] as $key ) {
				$entry[ $key ] = (string) ( $item[ $key ] ?? '' );
			}
			foreach ( $map as $role => [ $field, $options ] ) {
				$value          = (string) ( $item[ $field ] ?? '' );
				$entry[ $role ] = $options[ $value ] ?? $value;
			}
			if ( ! isset( $entry['kind'] ) ) {
				$entry['kind'] = (string) ( $item['type'] ?? $item['cat'] ?? '' );
			}
			$out[] = $entry;
		}
		return self::block( 'almanak/archive', [ 'items' => $out ] );
	}
}

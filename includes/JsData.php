<?php

declare(strict_types=1);

namespace Almanak;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the data literals of an almanac's script (chart figures, archive lists) without running any code.
 * Functions and other expressions are skipped.
 */
final class JsData {
	private int $at = 0;

	private function __construct( private readonly string $src ) {}

	/** Value of `const NAME = <literal>`, or null when the script has no such constant. */
	public static function constant( string $source, string $name ): mixed {
		if ( ! preg_match( '/\bconst\s+' . preg_quote( $name, '/' ) . '\s*=\s*/', $source, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		$reader     = new self( $source );
		$reader->at = $m[0][1] + strlen( $m[0][0] );
		return $reader->value();
	}

	private function space(): void {
		if ( preg_match( '~\G(?:\s+|//[^\n]*|/\*.*?\*/)+~s', $this->src, $m, 0, $this->at ) ) {
			$this->at += strlen( $m[0] );
		}
	}

	private function peek(): string {
		$this->space();
		return $this->src[ $this->at ] ?? '';
	}

	private function value(): mixed {
		$c = $this->peek();
		if ( '{' === $c || '[' === $c ) {
			return $this->collection( $c );
		}
		if ( '"' === $c || "'" === $c || '`' === $c ) {
			return $this->text( $c );
		}
		if ( preg_match( '/\G(-?\d+(?:\.\d+)?|true|false|null)(?=\s*[,}\]\n;])/', $this->src, $m, 0, $this->at ) ) {
			$this->at += strlen( $m[1] );
			return json_decode( $m[1] );
		}
		return $this->skip();
	}

	private function collection( string $open ): array {
		$close = '{' === $open ? '}' : ']';
		$out   = [];
		++$this->at;
		while ( true ) {
			$c = $this->peek();
			if ( '' === $c || $close === $c ) {
				++$this->at;
				return $out;
			}
			if ( ',' === $c ) {
				++$this->at;
				continue;
			}
			if ( '}' === $close ) {
				if ( '"' === $c || "'" === $c ) {
					$key = $this->text( $c );
				} elseif ( preg_match( '/\G[\w$]+/', $this->src, $m, 0, $this->at ) ) {
					$key       = $m[0];
					$this->at += strlen( $key );
				} else {
					return $out;
				}
				if ( ':' !== $this->peek() ) {
					return $out;
				}
				++$this->at;
				$out[ $key ] = $this->value();
			} else {
				$out[] = $this->value();
			}
		}
	}

	private function text( string $quote ): string {
		$out    = '';
		$length = strlen( $this->src );
		for ( ++$this->at; $this->at < $length; ++$this->at ) {
			$c = $this->src[ $this->at ];
			if ( $c === $quote ) {
				++$this->at;
				break;
			}
			if ( '\\' === $c && $this->at + 1 < $length ) {
				$c = $this->src[ ++$this->at ];
				if ( 'u' === $c && $this->at + 4 < $length && ctype_xdigit( substr( $this->src, $this->at + 1, 4 ) ) ) {
					$decoded = json_decode( '"\\u' . substr( $this->src, $this->at + 1, 4 ) . '"' );
					if ( is_string( $decoded ) ) {
						$out      .= $decoded;
						$this->at += 4;
						continue;
					}
				}
				$c = [ 'n' => "\n", 'r' => "\r", 't' => "\t" ][ $c ] ?? $c;
			}
			$out .= $c;
		}
		return $out;
	}

	/** Steps over an expression up to the comma or bracket that ends it; the raw text is returned. */
	private function skip(): string {
		$start  = $this->at;
		$depth  = 0;
		$length = strlen( $this->src );
		while ( $this->at < $length ) {
			$c = $this->src[ $this->at ];
			if ( '"' === $c || "'" === $c || '`' === $c ) {
				$this->text( $c );
				continue;
			}
			if ( str_contains( '([{', $c ) ) {
				++$depth;
			} elseif ( str_contains( ')]}', $c ) ) {
				if ( 0 === $depth ) {
					break;
				}
				--$depth;
			} elseif ( 0 === $depth && ( ',' === $c || ';' === $c ) ) {
				break;
			}
			++$this->at;
		}
		return trim( substr( $this->src, $start, $this->at - $start ) );
	}
}

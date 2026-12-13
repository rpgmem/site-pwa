<?php
/**
 * Reads an SVG path's data.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

/**
 * A cursor over a path's `d` (#311): commands, numbers and the arc's flags,
 * which SVG lets run together (`a1 1 0 011 1` is the flags 0 and 1, then
 * 1), so they are read one character at a time.
 */
final class PathReader {

	/**
	 * The text.
	 *
	 * @var string
	 */
	private string $d;

	/**
	 * Where the cursor is.
	 *
	 * @var int
	 */
	private int $at = 0;

	/**
	 * Start over a path's data.
	 *
	 * @param string $d The data.
	 */
	public function __construct( string $d ) {
		$this->d = $d;
	}

	/**
	 * Whether nothing but separators is left.
	 */
	public function done(): bool {
		$this->skip();
		return $this->at >= strlen( $this->d );
	}

	/**
	 * The command letter under the cursor, taken; null when a number is next.
	 */
	public function command(): ?string {
		$this->skip();
		$char = $this->d[ $this->at ] ?? '';
		if ( '' !== $char && ctype_alpha( $char ) && 'e' !== strtolower( $char ) ) {
			++$this->at;
			return $char;
		}
		return null;
	}

	/**
	 * The next numbers, or null when fewer are there.
	 *
	 * @param int $count How many.
	 * @return list<float>|null
	 */
	public function numbers( int $count ): ?array {
		$out = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$number = $this->number();
			if ( null === $number ) {
				return null;
			}
			$out[] = $number;
		}
		return $out;
	}

	/**
	 * An arc's seven values: the radii, the rotation, the two flags as 0 or
	 * 1, and the end; null when they are not all there.
	 *
	 * @return list<float>|null
	 */
	public function arc(): ?array {
		$head = $this->numbers( 3 );
		if ( null === $head ) {
			return null;
		}
		for ( $i = 0; $i < 2; $i++ ) {
			$this->skip();
			$flag = $this->d[ $this->at ] ?? '';
			if ( '0' !== $flag && '1' !== $flag ) {
				return null;
			}
			++$this->at;
			$head[] = (float) $flag;
		}
		$end = $this->numbers( 2 );
		return null === $end ? null : array_merge( $head, $end );
	}

	/**
	 * One number, or null.
	 */
	private function number(): ?float {
		$this->skip();
		if ( 1 !== preg_match( '/\G[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/', $this->d, $match, 0, $this->at ) ) {
			return null;
		}
		$this->at += strlen( $match[0] );
		return (float) $match[0];
	}

	/**
	 * Move past spaces and commas.
	 */
	private function skip(): void {
		$length = strlen( $this->d );
		while ( $this->at < $length && ( ctype_space( $this->d[ $this->at ] ) || ',' === $this->d[ $this->at ] ) ) {
			++$this->at;
		}
	}
}

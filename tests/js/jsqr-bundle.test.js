/**
 * The decoder the plugin ships (#388) is jsQR 1.4.0 minified here with
 * terser: this reads a real code with that file, so a minification that
 * broke the decoder fails before a device meets it. The code is qrcodegen's
 * matrix for the text below, drawn at 6 pixels a module with a quiet zone.
 */
import { describe, expect, it } from 'vitest';

const jsQR = require( '../../libs/js/jsqr-1.4.0.min.js' );

const ROWS = [
		"#######...###.#######",
		"#.....#..#.##.#.....#",
		"#.###.#..#..#.#.###.#",
		"#.###.#.#.##..#.###.#",
		"#.###.#...##..#.###.#",
		"#.....#.#..#..#.....#",
		"#######.#.#.#.#######",
		"........#..##........",
		".##...#..##...##.#...",
		".#.#...#.#.#.##.#.#.#",
		"...#####...####..#...",
		"#####...#.##.##.##.##",
		"#....##.##..#.#.###..",
		"........#...#######..",
		"#######...###.###...#",
		"#.....#.....#.#######",
		"#.###.#..#..###.#.#.#",
		"#.###.#...#...##.....",
		"#.###.#.#....##.#..##",
		"#.....#.##..#..#..#.#",
		"#######......##..#.##"
];

function picture( rows, scale = 6, quiet = 4 ) {
	const side = ( rows.length + quiet * 2 ) * scale;
	const data = new Uint8ClampedArray( side * side * 4 );
	for ( let y = 0; y < side; y++ ) {
		for ( let x = 0; x < side; x++ ) {
			const row = rows[ Math.floor( y / scale ) - quiet ];
			const dark = row !== undefined && row[ Math.floor( x / scale ) - quiet ] === '#';
			const i = ( y * side + x ) * 4;
			data[ i ] = data[ i + 1 ] = data[ i + 2 ] = dark ? 0 : 255;
			data[ i + 3 ] = 255;
		}
	}
	return { data, side };
}

describe( 'the shipped jsQR bundle', () => {
	it( 'reads a code', () => {
		const { data, side } = picture( ROWS );
		const found = ( jsQR.default || jsQR )( data, side, side );
		expect( found && found.data ).toBe( 'SITE-PWA-1.4.0' );
	} );

	it( 'finds nothing in a blank picture', () => {
		const { data, side } = picture( ROWS.map( ( row ) => row.replace( /#/g, '.' ) ) );
		expect( ( jsQR.default || jsQR )( data, side, side ) ).toBeNull();
	} );
} );

import { describe, it, expect } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { apply } = require( '../../assets/js/admin-dark.js' );

describe( 'admin-dark.js', () => {
	it( 'follows FFC\'s mode: on, off, or the device for auto', () => {
		const root = document.createElement( 'html' );
		expect( apply( root, 'on', null ) ).toBe( true );
		expect( root.classList.contains( 'site-pwa-admin-dark' ) ).toBe( true );
		expect( apply( root, 'off', { matches: true } ) ).toBe( false );
		expect( root.classList.contains( 'site-pwa-admin-dark' ) ).toBe( false );
		expect( apply( root, 'auto', { matches: true } ) ).toBe( true );
		expect( apply( root, 'auto', { matches: false } ) ).toBe( false );
		expect( apply( root, 'auto', null ) ).toBe( false );
	} );
} );

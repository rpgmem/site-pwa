import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { enabled, pickVoice, voices, blocks, text, reader, boot, WAIT } = require( '../../assets/js/read-aloud.js' );

function memory( initial = {} ) {
	const data = new Map( Object.entries( initial ) );
	return {
		getItem: ( k ) => ( data.has( k ) ? data.get( k ) : null ),
		setItem: ( k, v ) => data.set( k, String( v ) ),
		removeItem: ( k ) => data.delete( k ),
	};
}

const pt = { lang: 'pt-BR', name: 'Luciana', default: false };
const ptDefault = { lang: 'pt_BR', name: 'Felipe', default: true };
const pt_PT = { lang: 'pt-PT', name: 'Joana', default: false };
const en = { lang: 'en-US', name: 'Samantha', default: true };

// A speech engine that finishes each utterance when told to.
function engine( list = [ pt ] ) {
	const spoken = [];
	const listeners = {};
	return {
		spoken,
		list,
		getVoices: () => list,
		addEventListener: ( type, fn ) => {
			listeners[ type ] = fn;
		},
		fire: ( type ) => listeners[ type ] && listeners[ type ](),
		speak: vi.fn( ( u ) => spoken.push( u ) ),
		cancel: vi.fn(),
		pause: vi.fn(),
		resume: vi.fn(),
		finish() {
			const u = spoken[ spoken.length - 1 ];
			u.onend();
		},
	};
}

function Utterance( text ) {
	this.text = text;
}

const PAGE = `
	<header><button data-site-pwa-listen data-lang="pt-BR" aria-pressed="false" hidden>Read aloud</button></header>
	<main>
		<h1 class="site-pwa-title">Reunião de pais</h1>
		<article>
			<p>Quinta às   19h.</p>
			<ul><li><p>Traga o caderno.</p></li><li>Pontualidade.</li></ul>
			<figure><img alt=""><figcaption>Foto da escola</figcaption></figure>
			<p aria-hidden="true">Escondido</p>
			<p hidden>Oculto</p>
			<p>   </p>
			<form><p>Campo</p></form>
			<nav><p>Menu</p></nav>
			<p><button>Compartilhar</button></p>
			<p>Veja <button>mais</button> abaixo.</p>
			<div class="site-pwa-post-actions"><p>Ações</p></div>
			<blockquote>Uma citação.</blockquote>
		</article>
	</main>
	<div data-site-pwa-reader data-progress="Lendo %1$d de %2$d" data-pause="Pausar" data-resume="Continuar" hidden>
		<button data-reader-pause>Pausar</button><span data-reader-progress></span><button data-reader-stop>Parar</button>
	</div>
	<nav class="site-pwa-nav"></nav>`;

describe( 'enabled() (#159)', () => {
	it( 'is off unless this device stored 1', () => {
		expect( enabled( memory() ) ).toBe( false );
		expect( enabled( memory( { 'site-pwa-read-aloud': '0' } ) ) ).toBe( false );
		expect( enabled( memory( { 'site-pwa-read-aloud': '1' } ) ) ).toBe( true );
		expect( enabled( null ) ).toBe( false );
		expect( enabled( { getItem: () => {
			throw new Error( 'blocked' );
		} } ) ).toBe( false );
	} );
} );

describe( 'pickVoice() (#159)', () => {
	it( 'takes the site\'s language and region first, the default among them', () => {
		expect( pickVoice( [ en, pt_PT, pt, ptDefault ], 'pt-BR' ) ).toBe( ptDefault );
		expect( pickVoice( [ en, pt_PT, pt ], 'pt_BR' ) ).toBe( pt );
	} );

	it( 'falls back to another voice of the same language', () => {
		expect( pickVoice( [ en, pt_PT ], 'pt-BR' ) ).toBe( pt_PT );
		expect( pickVoice( [ en, pt ], 'pt' ) ).toBe( pt );
	} );

	it( 'gives none without a voice of the language', () => {
		expect( pickVoice( [ en ], 'pt-BR' ) ).toBe( null );
		expect( pickVoice( [], 'pt-BR' ) ).toBe( null );
		expect( pickVoice( [ pt ], '' ) ).toBe( null );
	} );

	it( 'takes a voice on the device before one served over the network (#348)', () => {
		const google = { name: 'Google', lang: 'pt-BR', default: true, localService: false };
		const maria = { name: 'Maria', lang: 'pt-BR', default: false, localService: true };
		expect( pickVoice( [ google, maria ], 'pt-BR' ) ).toBe( maria );
} );
} );

describe( 'voices() (#159)', () => {
	it( 'answers at once when the list is there', async () => {
		const speech = engine( [ pt ] );
		await expect( voices( speech, window ) ).resolves.toEqual( [ pt ] );
	} );

	it( 'waits for the list that loads late, or gives up empty', async () => {
		vi.useFakeTimers();
		const late = engine( [] );
		const waiting = voices( late, window );
		late.list.push( pt );
		late.fire( 'voiceschanged' );
		await expect( waiting ).resolves.toEqual( [ pt ] );

		const never = engine( [] );
		const empty = voices( never, window );
		vi.advanceTimersByTime( WAIT );
		await expect( empty ).resolves.toEqual( [] );
		vi.useRealTimers();
	} );
} );

describe( 'blocks() (#159)', () => {
	it( 'reads the title and the text, once each, and skips the rest', () => {
		document.body.innerHTML = PAGE;
		const texts = blocks( document.querySelector( 'main' ) ).map( text );
		expect( texts ).toEqual( [ 'Reunião de pais', 'Quinta às 19h.', 'Traga o caderno.', 'Pontualidade.', 'Veja abaixo.', 'Uma citação.' ] );
	} );
} );

describe( 'reading (#159)', () => {
	let speech;
	let read;
	let bar;
	let button;

	beforeEach( () => {
		document.body.innerHTML = PAGE;
		speech = engine();
		bar = document.querySelector( '[data-site-pwa-reader]' );
		button = document.querySelector( '[data-site-pwa-listen]' );
		read = reader( { speech, voice: pt, main: document.querySelector( 'main' ), bar, button, win: { SpeechSynthesisUtterance: Utterance } } );
	} );

	it( 'speaks one block at a time with the voice, marking it and saying where it is', () => {
		expect( read.start() ).toBe( true );
		expect( bar.hidden ).toBe( false );
		expect( button.getAttribute( 'aria-pressed' ) ).toBe( 'true' );
		expect( speech.spoken[ 0 ].text ).toBe( 'Reunião de pais' );
		expect( speech.spoken[ 0 ].voice ).toBe( pt );
		expect( speech.spoken[ 0 ].lang ).toBe( 'pt-BR' );
		expect( document.querySelector( 'h1' ).classList.contains( 'site-pwa-reading' ) ).toBe( true );
		expect( bar.querySelector( '[data-reader-progress]' ).textContent ).toBe( 'Lendo 1 de 6' );

		speech.finish();
		expect( speech.spoken[ 1 ].text ).toBe( 'Quinta às 19h.' );
		expect( document.querySelector( 'h1' ).classList.contains( 'site-pwa-reading' ) ).toBe( false );
		expect( document.querySelectorAll( '.site-pwa-reading' ) ).toHaveLength( 1 );
		expect( bar.querySelector( '[data-reader-progress]' ).textContent ).toBe( 'Lendo 2 de 6' );
	} );

	it( 'ends by itself after the last block', () => {
		read.start();
		for ( let i = 0; i < 6; i++ ) {
			speech.finish();
		}
		expect( speech.spoken ).toHaveLength( 6 );
		expect( bar.hidden ).toBe( true );
		expect( read.active() ).toBe( false );
		expect( document.querySelectorAll( '.site-pwa-reading' ) ).toHaveLength( 0 );
	} );

	it( 'pauses and continues, with the button saying which', () => {
		read.start();
		const pause = bar.querySelector( '[data-reader-pause]' );
		read.toggle();
		expect( speech.pause ).toHaveBeenCalledTimes( 1 );
		expect( pause.textContent ).toBe( 'Continuar' );
		read.toggle();
		expect( speech.resume ).toHaveBeenCalledTimes( 1 );
		expect( pause.textContent ).toBe( 'Pausar' );
	} );

	it( 'stops, and an utterance ending afterwards speaks nothing more', () => {
		read.start();
		const first = speech.spoken[ 0 ];
		read.stop();
		expect( speech.cancel ).toHaveBeenCalled();
		expect( bar.hidden ).toBe( true );
		expect( button.getAttribute( 'aria-pressed' ) ).toBe( 'false' );
		expect( document.querySelectorAll( '.site-pwa-reading' ) ).toHaveLength( 0 );
		first.onend();
		expect( speech.spoken ).toHaveLength( 1 );
		read.toggle();
		expect( speech.pause ).not.toHaveBeenCalled();
	} );

	it( 'has nothing to start on an empty screen', () => {
		document.querySelector( 'main' ).innerHTML = '<nav><p>Menu</p></nav>';
		expect( read.start() ).toBe( false );
		expect( bar.hidden ).toBe( true );
	} );

	it( 'moves on when an utterance fails', () => {
		read.start();
		speech.spoken[ 0 ].onerror();
		expect( speech.spoken[ 1 ].text ).toBe( 'Quinta às 19h.' );
	} );
} );

describe( 'boot() (#159)', () => {
	function win( speech ) {
		const listeners = {};
		return {
			speechSynthesis: speech,
			SpeechSynthesisUtterance: Utterance,
			setTimeout: ( fn, ms ) => setTimeout( fn, ms ),
			addEventListener: ( type, fn ) => {
				listeners[ type ] = fn;
			},
			listeners,
		};
	}
	const on = () => memory( { 'site-pwa-read-aloud': '1' } );

	beforeEach( () => {
		document.body.innerHTML = PAGE;
	} );

	it( 'shows the button and reads on a tap, stopping on a second tap and on leaving', async () => {
		const speech = engine();
		const w = win( speech );
		const read = await boot( document, w, on() );
		const button = document.querySelector( '[data-site-pwa-listen]' );
		expect( read ).not.toBe( null );
		expect( button.hidden ).toBe( false );

		button.click();
		expect( speech.spoken ).toHaveLength( 1 );
		button.click();
		expect( read.active() ).toBe( false );

		button.click();
		document.querySelector( '[data-reader-pause]' ).click();
		expect( speech.pause ).toHaveBeenCalled();
		document.querySelector( '[data-reader-stop]' ).click();
		expect( read.active() ).toBe( false );

		button.click();
		w.listeners.pagehide();
		expect( read.active() ).toBe( false );
	} );

	it.each( [
		[ 'the switch is off', () => memory(), engine() ],
		[ 'no voice speaks the site\'s language', on, engine( [ en ] ) ],
		[ 'the browser has no speech', on, null ],
	] )( 'keeps the button hidden when %s', async ( label, storage, speech ) => {
		const read = await boot( document, win( speech ), storage() );
		expect( read ).toBe( null );
		expect( document.querySelector( '[data-site-pwa-listen]' ).hidden ).toBe( true );
	} );

	it( 'does nothing on a screen without the button', async () => {
		document.body.innerHTML = '<main><p>x</p></main>';
		await expect( boot( document, win( engine() ), on() ) ).resolves.toBe( null );
	} );
} );

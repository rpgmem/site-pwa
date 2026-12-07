import { describe, it, expect, vi, afterEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { create, pickVoice, SPEAK_WAIT, SPEAK_RATE_MIN, SPEAK_RATE_MAX } = require( '../../assets/js/device.js' );

const PT_PT = { name: 'Joana', lang: 'pt-PT', default: false, localService: true };
const PT_BR = { name: 'Luciana', lang: 'pt-BR', default: false, localService: false };
const PT_BR_DEFAULT = { name: 'Felipe', lang: 'pt_BR', default: true, localService: true };
const EN = { name: 'Samantha', lang: 'en-US', default: true, localService: true };

/** The utterance class the engine is given. */
class Utterance {
	constructor( text ) {
		this.text = text;
	}
}

/**
 * A speech engine whose voices a test sets, and that ends or fails each
 * utterance as the test says.
 *
 * @param {Array}  voices  The voices, or a list filled later.
 * @param {Object} [outcome] `{ error }` to fail every utterance; `hold: true` to leave it running.
 * @return {Object} The engine.
 */
function engine( voices, outcome ) {
	const listeners = {};
	const said = [];
	const fake = {
		voices,
		said,
		getVoices: () => fake.voices,
		addEventListener: ( type, fn ) => {
			listeners[ type ] = fn;
		},
		fire: ( type ) => listeners[ type ] && listeners[ type ](),
		cancel: vi.fn( () => {
			said.filter( ( u ) => ! u.done ).forEach( ( u ) => {
				u.done = true;
				u.onerror( { error: 'interrupted' } );
			} );
		} ),
		speak: vi.fn( ( utterance ) => {
			said.push( utterance );
			if ( outcome && outcome.hold ) {
				return;
			}
			queueMicrotask( () => {
				utterance.done = true;
				if ( outcome && outcome.error ) {
					utterance.onerror( { error: outcome.error } );
				} else {
					utterance.onend();
				}
			} );
		} ),
	};
	return fake;
}

/** A document of a given language, whose visibility a test sets. */
function page( lang ) {
	const listeners = [];
	return {
		documentElement: { lang },
		visibilityState: 'visible',
		addEventListener: ( type, fn ) => listeners.push( fn ),
		hide() {
			this.visibilityState = 'hidden';
			listeners.forEach( ( fn ) => fn() );
		},
		show() {
			this.visibilityState = 'visible';
			listeners.forEach( ( fn ) => fn() );
		},
	};
}

/** A window that records its pagehide listener. */
function win() {
	const listeners = {};
	return {
		addEventListener: ( type, fn ) => {
			listeners[ type ] = fn;
		},
		fire: ( type ) => listeners[ type ](),
	};
}

function device( speech, extra ) {
	return create( Object.assign( {
		navigator: { userActivation: { hasBeenActive: true } },
		document: page( 'pt-BR' ),
		speechSynthesis: speech,
		SpeechSynthesisUtterance: Utterance,
	}, extra || {} ) );
}

afterEach( () => {
	vi.useRealTimers();
} );

describe( 'pickVoice (#259)', () => {
	it( 'prefers the region, the default among it, then the language', () => {
		expect( pickVoice( [ PT_PT, PT_BR, PT_BR_DEFAULT, EN ], 'pt-BR' ) ).toBe( PT_BR_DEFAULT );
		expect( pickVoice( [ PT_PT, PT_BR, EN ], 'pt_BR' ) ).toBe( PT_BR );
		expect( pickVoice( [ EN, PT_PT ], 'pt-BR' ) ).toBe( PT_PT );
		expect( pickVoice( [ EN ], 'pt-BR' ) ).toBeNull();
		expect( pickVoice( [ EN ], '' ) ).toBeNull();
		expect( pickVoice( null, 'pt' ) ).toBeNull();
	} );
} );

describe( 'speak (#259)', () => {
	it( 'is supported only where the browser has a speech engine', () => {
		expect( device( engine( [ PT_BR ] ) ).supports( 'speak' ) ).toBe( true );
		expect( create( { navigator: {} } ).supports( 'speak' ) ).toBe( false );
		expect( create( { speechSynthesis: { speak() {} } } ).supports( 'speak' ) ).toBe( false );
	} );

	it( 'answers unsupported without an engine', async () => {
		expect( await create( { navigator: {} } ).speak( 'Olá' ) ).toEqual( { ok: false, error: 'unsupported' } );
		expect( await create( { navigator: {} } ).voice() ).toEqual( { ok: false, error: 'unsupported' } );
	} );

	it( 'says the text in a voice of the page language and resolves when it ends', async () => {
		const speech = engine( [ EN, PT_PT, PT_BR ] );
		const result = await device( speech ).speak( '  Senha A023, guichê 2  ' );

		expect( result ).toEqual( { ok: true, value: { name: 'Luciana', lang: 'pt-BR' } } );
		expect( speech.said ).toHaveLength( 1 );
		expect( speech.said[ 0 ].text ).toBe( 'Senha A023, guichê 2' );
		expect( speech.said[ 0 ].voice ).toBe( PT_BR );
		expect( speech.said[ 0 ].lang ).toBe( 'pt-BR' );
		expect( speech.said[ 0 ].rate ).toBeUndefined();
	} );

	it( 'speaks at once when the voices are in, so a tap counts', () => {
		const speech = engine( [ PT_BR ] );
		device( speech ).speak( 'Agora' );
		expect( speech.speak ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'takes the language, the rate and the volume it is given, held to their bounds', async () => {
		const speech = engine( [ PT_BR, EN ] );
		const d = device( speech );
		await d.speak( 'Ticket', { lang: 'en-US', rate: 9, volume: 2 } );
		await d.speak( 'Senha', { rate: 0.1, volume: -1 } );
		await d.speak( 'Senha', { rate: 1.2, volume: 0.5 } );

		expect( speech.said[ 0 ].voice ).toBe( EN );
		expect( speech.said[ 0 ].rate ).toBe( SPEAK_RATE_MAX );
		expect( speech.said[ 0 ].volume ).toBe( 1 );
		expect( speech.said[ 1 ].rate ).toBe( SPEAK_RATE_MIN );
		expect( speech.said[ 1 ].volume ).toBe( 0 );
		expect( speech.said[ 2 ].rate ).toBe( 1.2 );
		expect( speech.said[ 2 ].volume ).toBe( 0.5 );
	} );

	it( 'fails on nothing to say', async () => {
		const speech = engine( [ PT_BR ] );
		const d = device( speech );
		expect( await d.speak( '   ' ) ).toEqual( { ok: false, error: 'failed' } );
		expect( await d.speak( { text: 'x' } ) ).toEqual( { ok: false, error: 'failed' } );
		expect( ( await d.speak( 23 ) ).ok ).toBe( true );
		expect( speech.said ).toHaveLength( 1 );
	} );

	it( 'answers denied before the first tap, without asking the engine', async () => {
		const speech = engine( [ PT_BR ] );
		const d = device( speech, { navigator: { userActivation: { hasBeenActive: false } } } );
		expect( await d.speak( 'Olá' ) ).toEqual( { ok: false, error: 'denied' } );
		expect( speech.speak ).not.toHaveBeenCalled();

		// A browser without the API is asked.
		const old = device( engine( [ PT_BR ] ), { navigator: {} } );
		expect( ( await old.speak( 'Olá' ) ).ok ).toBe( true );
	} );

	it( 'answers unsupported with no voice in the language', async () => {
		const speech = engine( [ EN ] );
		expect( await device( speech ).speak( 'Olá' ) ).toEqual( { ok: false, error: 'unsupported' } );
		expect( speech.speak ).not.toHaveBeenCalled();
	} );

	it( 'maps the engine errors to the contract', async () => {
		const cases = {
			'not-allowed': 'denied',
			interrupted: 'cancelled',
			canceled: 'cancelled',
			'language-unavailable': 'unsupported',
			'voice-unavailable': 'unsupported',
			'synthesis-failed': 'failed',
		};
		for ( const [ error, expected ] of Object.entries( cases ) ) {
			expect( await device( engine( [ PT_BR ], { error } ) ).speak( 'Olá' ) ).toEqual( { ok: false, error: expected } );
		}
	} );

	it( 'cuts off what is being said when asked to interrupt', async () => {
		const speech = engine( [ PT_BR ], { hold: true } );
		const d = device( speech );
		const first = d.speak( 'Senha A022' );
		d.speak( 'Senha A023', { interrupt: true } );

		expect( speech.cancel ).toHaveBeenCalledTimes( 1 );
		expect( await first ).toEqual( { ok: false, error: 'cancelled' } );
		expect( speech.said ).toHaveLength( 2 );
	} );

	it( 'waits for a voice list filled late, and gives up after a while', async () => {
		vi.useFakeTimers();
		const speech = engine( [] );
		const d = device( speech );
		const late = d.speak( 'Olá' );
		speech.voices = [ PT_BR ];
		speech.fire( 'voiceschanged' );
		expect( ( await late ).ok ).toBe( true );

		const none = engine( [] );
		const never = device( none ).speak( 'Olá' );
		await vi.advanceTimersByTimeAsync( SPEAK_WAIT );
		expect( await never ).toEqual( { ok: false, error: 'unsupported' } );
	} );

	it( 'waits on an engine without events until the time runs out', async () => {
		vi.useFakeTimers();
		const speech = engine( [] );
		delete speech.addEventListener;
		const pending = device( speech ).speak( 'Olá' );
		speech.voices = [ PT_BR ];
		await vi.advanceTimersByTimeAsync( SPEAK_WAIT );
		expect( ( await pending ).ok ).toBe( true );
	} );

	it( 'stops speaking when the page goes away or out of sight', async () => {
		const speech = engine( [ PT_BR ], { hold: true } );
		const w = win();
		const doc = page( 'pt-BR' );
		const d = device( speech, { window: w, document: doc } );

		// Nothing said yet: no listener at all.
		expect( () => w.fire( 'pagehide' ) ).toThrow();

		const first = d.speak( 'Um' );
		w.fire( 'pagehide' );
		expect( speech.cancel ).toHaveBeenCalledTimes( 1 );
		expect( await first ).toEqual( { ok: false, error: 'cancelled' } );

		// Nothing left to say: leaving again cancels nothing.
		w.fire( 'pagehide' );
		expect( speech.cancel ).toHaveBeenCalledTimes( 1 );

		const second = d.speak( 'Dois' );
		doc.hide();
		expect( speech.cancel ).toHaveBeenCalledTimes( 2 );
		expect( await second ).toEqual( { ok: false, error: 'cancelled' } );

		// Coming back into sight cancels nothing.
		d.speak( 'Três' );
		doc.show();
		expect( speech.cancel ).toHaveBeenCalledTimes( 2 );
	} );
} );

describe( 'voice (#259)', () => {
	it( 'names the voice speak() would use, or unsupported', async () => {
		const d = device( engine( [ EN, PT_BR_DEFAULT ] ) );
		expect( await d.voice() ).toEqual( { ok: true, value: { name: 'Felipe', lang: 'pt_BR', local: true } } );
		expect( await d.voice( 'en' ) ).toEqual( { ok: true, value: { name: 'Samantha', lang: 'en-US', local: true } } );
		expect( await d.voice( 'fr-FR' ) ).toEqual( { ok: false, error: 'unsupported' } );
	} );

	it( 'reads the page language, or none', async () => {
		const d = device( engine( [ PT_BR ] ), { document: {} } );
		expect( await d.voice() ).toEqual( { ok: false, error: 'unsupported' } );
	} );
} );

import { describe, it, expect, vi, afterEach, beforeAll } from 'vitest';
import { readFileSync } from 'node:fs';
import { runInThisContext } from 'node:vm';
import { resolve } from 'node:path';
import { createRequire } from 'node:module';

const file = resolve( process.cwd(), 'assets/js/register.js' );
const run = () => runInThisContext( readFileSync( file, 'utf8' ), { filename: file } );

describe( 'register.js', () => {
	afterEach( () => {
		vi.restoreAllMocks();
	} );

	it( 'registers the worker named on its script tag, at its scope, once the page loads', async () => {
		const tag = document.createElement( 'script' );
		tag.setAttribute( 'data-sw', '/site-pwa-sw.js' );
		tag.setAttribute( 'data-scope', '/' );
		vi.spyOn( document, 'currentScript', 'get' ).mockReturnValue( tag );
		const register = vi.fn( () => Promise.reject( new Error( 'blocked' ) ) );
		Object.defineProperty( navigator, 'serviceWorker', { value: { register }, configurable: true } );

		run();
		window.dispatchEvent( new Event( 'load' ) );

		expect( register ).toHaveBeenCalledWith( '/site-pwa-sw.js', { scope: '/' } );
		await Promise.resolve();
	} );

	it( 'does nothing in a browser without service workers', () => {
		vi.spyOn( document, 'currentScript', 'get' ).mockReturnValue( document.createElement( 'script' ) );
		delete navigator.serviceWorker;
		expect( () => run() ).not.toThrow();
	} );

	describe( 'links to another site (#40)', () => {
		beforeAll( () => {
			vi.spyOn( document, 'currentScript', 'get' ).mockReturnValue( null );
			run();
			// jsdom cannot navigate; the default action is not what is under test.
			document.addEventListener( 'click', ( e ) => e.preventDefault() );
		} );

		const click = ( href, attrs = {}, init = {} ) => {
			document.body.innerHTML = '';
			const link = document.createElement( 'a' );
			link.setAttribute( 'href', href );
			Object.entries( attrs ).forEach( ( [ name, value ] ) => link.setAttribute( name, value ) );
			const span = document.createElement( 'span' );
			link.appendChild( span );
			document.body.appendChild( link );
			span.dispatchEvent( new MouseEvent( 'click', Object.assign( { bubbles: true, cancelable: true, button: 0 }, init ) ) );
			return link;
		};

		it( 'opens another site in the phone\'s own browser', () => {
			const link = click( 'https://other.test/page' );

			expect( link.getAttribute( 'target' ) ).toBe( '_blank' );
			expect( link.getAttribute( 'rel' ) ).toBe( 'noopener noreferrer' );
		} );

		it( 'leaves this site, downloads, mail and phone links, and modified clicks alone', () => {
			const same = window.location.origin + '/app/?p=4';
			for ( const [ href, attrs, init ] of [
				[ same, {}, {} ],
				[ '/agendar/', {}, {} ],
				[ 'https://other.test/file.pdf', { download: '' }, {} ],
				[ 'mailto:a@example.org', {}, {} ],
				[ 'tel:+5511999999999', {}, {} ],
				[ 'https://other.test/', {}, { ctrlKey: true } ],
				[ 'https://other.test/', {}, { button: 1 } ],
				[ 'http://[bad', {}, {} ],
			] ) {
				expect( click( href, attrs, init ).hasAttribute( 'target' ) ).toBe( false );
			}
		} );

		it( 'leaves a click another script already handled', () => {
			document.body.addEventListener( 'click', ( e ) => e.preventDefault(), { once: true } );
			expect( click( 'https://other.test/' ).hasAttribute( 'target' ) ).toBe( false );
		} );
	} );
} );

describe( 'the release check on a return to the app (#84)', () => {
	const require = createRequire( import.meta.url );
	const { AWAY, ask, watch } = require( '../../assets/js/register.js' );
	const { holders } = require( '../../assets/js/device.js' );

	function memory() {
		const data = new Map();
		return {
			data,
			getItem: ( k ) => ( data.has( k ) ? data.get( k ) : null ),
			setItem: ( k, v ) => data.set( k, String( v ) ),
		};
	}

	/** A channel whose second port delivers to the first, as a real one does. */
	function channel() {
		const port1 = {};
		return { port1, port2: { postMessage: ( data ) => port1.onmessage( { data } ) } };
	}

	/** A worker that answers with `release`, or never when it is undefined. */
	function worker( release ) {
		return {
			postMessage: vi.fn( ( message, [ port ] ) => {
				if ( undefined !== release && 'site-pwa-release' === message.type ) {
					port.postMessage( { release } );
				}
			} ),
		};
	}

	function setup( { serves = 'site-pwa-new', registration, busy = false } = {} ) {
		let clock = 1_000_000;
		let visibility = 'visible';
		const doc = document.implementation.createHTMLDocument( '' );
		Object.defineProperty( doc, 'visibilityState', { get: () => visibility, configurable: true } );
		const reg = undefined === registration
			? { update: vi.fn( () => Promise.resolve() ), installing: null, waiting: null, active: worker( serves ) }
			: registration;
		const hook = holders();
		if ( busy ) {
			hook.busy( 'test', true );
		}
		const env = {
			doc,
			release: 'site-pwa-old',
			now: () => clock,
			registration: vi.fn( () => Promise.resolve( reg ) ),
			isBusy: hook.isBusy,
			reload: vi.fn(),
			session: memory(),
			channel,
			timer: vi.fn(),
		};
		const watcher = watch( env );
		return {
			env,
			reg,
			hook,
			doc,
			watcher,
			away: ( ms ) => {
				visibility = 'hidden';
				doc.dispatchEvent( new Event( 'visibilitychange' ) );
				clock += ms;
				visibility = 'visible';
			},
			setVisibility: ( v ) => {
				visibility = v;
			},
		};
	}

	it( 'reloads once when the app returns after the threshold and the site serves a new release', async () => {
		const t = setup();
		t.away( AWAY );

		expect( await t.watcher.show() ).toBe( true );
		expect( t.reg.update ).toHaveBeenCalledTimes( 1 );
		expect( t.reg.active.postMessage ).toHaveBeenCalledWith( { type: 'site-pwa-release' }, expect.any( Array ) );
		expect( t.env.reload ).toHaveBeenCalledTimes( 1 );

		// A cached page still printing the old release does not reload again.
		t.away( AWAY );
		expect( await t.watcher.show() ).toBe( false );
		expect( t.env.reload ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'is wired to visibilitychange', async () => {
		const t = setup();
		t.away( AWAY );
		t.doc.dispatchEvent( new Event( 'visibilitychange' ) );

		await vi.waitFor( () => expect( t.env.reload ).toHaveBeenCalledTimes( 1 ) );
	} );

	it( 'asks the newest worker: the one installing, then the one waiting', async () => {
		const installing = worker( 'site-pwa-new' );
		const t = setup( { registration: { update: vi.fn( () => Promise.resolve() ), installing, waiting: worker( 'x' ), active: worker( 'site-pwa-old' ) } } );
		t.away( AWAY );

		expect( await t.watcher.show() ).toBe( true );
		expect( installing.postMessage ).toHaveBeenCalled();
	} );

	it( 'does nothing before the threshold', async () => {
		const t = setup();
		t.away( AWAY - 1 );

		expect( await t.watcher.show() ).toBe( false );
		expect( t.reg.update ).not.toHaveBeenCalled();
		expect( t.env.reload ).not.toHaveBeenCalled();
	} );

	it( 'does nothing when the site serves the same release', async () => {
		const t = setup( { serves: 'site-pwa-old' } );
		t.away( AWAY );

		expect( await t.watcher.show() ).toBe( false );
		expect( t.reg.update ).toHaveBeenCalled();
		expect( t.env.reload ).not.toHaveBeenCalled();
	} );

	it( 'never reloads while a screen is busy, and reloads on the next return once it is not', async () => {
		const t = setup( { busy: true } );
		t.away( AWAY );

		expect( await t.watcher.show() ).toBe( false );
		expect( t.env.reload ).not.toHaveBeenCalled();

		// Still busy on a short return: still nothing.
		t.away( 1000 );
		expect( await t.watcher.show() ).toBe( false );
		expect( t.env.reload ).not.toHaveBeenCalled();

		t.hook.busy( 'test', false );
		t.away( 1000 );
		expect( await t.watcher.show() ).toBe( true );
		expect( t.env.reload ).toHaveBeenCalledTimes( 1 );
		// The pending release was remembered, not asked for again.
		expect( t.reg.update ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'counts the lock screen as busy', async () => {
		const t = setup();
		t.doc.documentElement.classList.add( 'site-pwa-locked' );
		t.away( AWAY );

		expect( await t.watcher.show() ).toBe( false );
		expect( t.env.reload ).not.toHaveBeenCalled();
	} );

	it( 'waits when the app went out of sight again before the answer came', async () => {
		const t = setup();
		t.away( AWAY );
		t.setVisibility( 'hidden' );

		expect( await t.watcher.show() ).toBe( false );
		expect( t.env.reload ).not.toHaveBeenCalled();
	} );

	it( 'does nothing without a registration, a release of its own, or an answer, and offline', async () => {
		const none = setup( { registration: null } );
		none.away( AWAY );
		expect( await none.watcher.show() ).toBe( false );

		const own = setup();
		own.env.release = '';
		own.away( AWAY );
		expect( await own.watcher.show() ).toBe( false );
		expect( own.reg.update ).not.toHaveBeenCalled();

		const silent = setup( { registration: { update: () => Promise.resolve(), installing: null, waiting: null, active: null } } );
		silent.away( AWAY );
		expect( await silent.watcher.show() ).toBe( false );

		const offline = setup( { registration: { update: () => Promise.reject( new Error( 'offline' ) ) } } );
		offline.away( AWAY );
		expect( await offline.watcher.show() ).toBe( false );

		for ( const t of [ none, own, silent, offline ] ) {
			expect( t.env.reload ).not.toHaveBeenCalled();
		}
	} );

	it( 'still reloads once when the tab refuses storage', async () => {
		const t = setup();
		t.env.session = {
			getItem: () => {
				throw new Error( 'refused' );
			},
			setItem: () => {
				throw new Error( 'refused' );
			},
		};
		t.away( AWAY );
		expect( await t.watcher.show() ).toBe( true );

		const bare = setup();
		bare.env.session = null;
		bare.away( AWAY );
		expect( await bare.watcher.show() ).toBe( true );
	} );

	it( 'gives up on a worker that does not answer in time, or answers nothing usable', async () => {
		const env = { channel, timer: ( fn ) => fn() };
		expect( await ask( worker(), env ) ).toBeNull();
		expect( await ask( worker( 42 ), { channel: env.channel, timer: vi.fn() } ) ).toBeNull();
		expect( await ask( worker( '' ), { channel: env.channel, timer: vi.fn() } ) ).toBeNull();
		expect( await ask( {}, env ) ).toBeNull();
		expect( await ask( null, env ) ).toBeNull();
	} );

	it( 'keeps busy holders by name, so one screen releasing does not free another', () => {
		const hook = holders();
		expect( hook.isBusy() ).toBe( false );
		expect( hook.busy( 'a', true ) ).toBe( true );
		expect( hook.busy( 'b' ) ).toBe( true );
		expect( hook.busy( 'a', false ) ).toBe( true );
		expect( hook.busy( 'b', false ) ).toBe( false );
		expect( hook.busy( '', true ) ).toBe( false );
		expect( hook.busy( 7, true ) ).toBe( false );
		expect( hook.isBusy() ).toBe( false );
	} );

	it( 'reads the busy hook the device contract publishes, and watches with the real registration', async () => {
		delete window.SitePwa;
		vi.spyOn( document, 'currentScript', 'get' ).mockReturnValue( null );
		run();
		expect( window.SitePwa ).toBeUndefined();

		const tag = document.createElement( 'script' );
		tag.setAttribute( 'data-sw', '/site-pwa-sw.js' );
		tag.setAttribute( 'data-scope', '/' );
		tag.setAttribute( 'data-release', 'site-pwa-old' );
		vi.spyOn( document, 'currentScript', 'get' ).mockReturnValue( tag );
		const update = vi.fn( () => Promise.resolve() );
		const register = vi.fn( () => Promise.resolve( { update, installing: null, waiting: null, active: null } ) );
		Object.defineProperty( navigator, 'serviceWorker', { value: { register }, configurable: true } );
		const now = vi.spyOn( Date, 'now' ).mockReturnValue( 1_000_000 );
		let visibility = 'visible';
		vi.spyOn( document, 'visibilityState', 'get' ).mockImplementation( () => visibility );
		const isBusy = vi.fn( () => false );
		const existing = { kept: true, isBusy };
		window.SitePwa = existing;
		run();
		expect( window.SitePwa ).toBe( existing );
		window.dispatchEvent( new Event( 'load' ) );

		visibility = 'hidden';
		document.dispatchEvent( new Event( 'visibilitychange' ) );
		now.mockReturnValue( 1_000_000 + AWAY );
		visibility = 'visible';
		document.dispatchEvent( new Event( 'visibilitychange' ) );

		await vi.waitFor( () => expect( update ).toHaveBeenCalled() );
		delete window.SitePwa;
	} );
} );

describe( 'keeping the screen on (#219)', () => {
	const require = createRequire( import.meta.url );
	const { awake } = require( '../../assets/js/device.js' );

	/** A wake lock the test answers, and a document whose visibility it sets. */
	function setup( { refuse = false } = {} ) {
		const doc = new EventTarget();
		doc.visibilityState = 'visible';
		const locks = [];
		const answers = [];
		const lock = {
			request: vi.fn( ( type ) => {
				expect( type ).toBe( 'screen' );
				if ( refuse ) {
					return Promise.reject( new Error( 'NotAllowedError' ) );
				}
				return new Promise( ( resolve ) => {
					answers.push( () => {
						const sentinel = new EventTarget();
						sentinel.released = false;
						sentinel.release = vi.fn( () => {
							sentinel.released = true;
							sentinel.dispatchEvent( new Event( 'release' ) );
							return Promise.resolve();
						} );
						locks.push( sentinel );
						resolve( sentinel );
					} );
				} );
			} ),
		};
		const answer = async () => {
			await vi.waitFor( () => expect( answers.length ).toBeGreaterThan( 0 ) );
			answers.shift()();
			await Promise.resolve();
			await Promise.resolve();
		};
		const hide = () => {
			doc.visibilityState = 'hidden';
			// The browser drops the lock of a hidden page on its own.
			locks.forEach( ( s ) => ! s.released && s.release() );
			doc.dispatchEvent( new Event( 'visibilitychange' ) );
		};
		const show = () => {
			doc.visibilityState = 'visible';
			doc.dispatchEvent( new Event( 'visibilitychange' ) );
		};
		return { hook: awake( { doc, lock } ), lock, locks, answer, hide, show };
	}

	it( 'holds the screen on while any name holds it, and releases when the last one lets go', async () => {
		const { hook, lock, locks, answer } = setup();

		expect( hook.keepAwake( 'presence', true ) ).toBe( true );
		await answer();
		expect( hook.isAwake() ).toBe( true );

		expect( hook.keepAwake( 'terminal' ) ).toBe( true );
		expect( lock.request ).toHaveBeenCalledTimes( 1 );

		expect( hook.keepAwake( 'presence', false ) ).toBe( true );
		expect( locks[ 0 ].release ).not.toHaveBeenCalled();

		expect( hook.keepAwake( 'terminal', false ) ).toBe( false );
		expect( locks[ 0 ].release ).toHaveBeenCalledTimes( 1 );
		expect( hook.isAwake() ).toBe( false );
	} );

	it( 'asks again when the page is shown, while something still holds it', async () => {
		const { hook, lock, answer, hide, show } = setup();
		hook.keepAwake( 'presence', true );
		await answer();

		hide();
		expect( hook.isAwake() ).toBe( false );
		show();
		await answer();

		expect( lock.request ).toHaveBeenCalledTimes( 2 );
		expect( hook.isAwake() ).toBe( true );
	} );

	it( 'does not ask while hidden, nor on return once nothing holds it', async () => {
		const { hook, lock, answer, hide, show } = setup();
		hide();
		hook.keepAwake( 'presence', true );
		expect( lock.request ).not.toHaveBeenCalled();

		show();
		await answer();
		hook.keepAwake( 'presence', false );
		hide();
		show();

		expect( lock.request ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'lets go of a lock granted after everyone released it', async () => {
		const { hook, locks, answer } = setup();
		hook.keepAwake( 'presence', true );
		hook.keepAwake( 'presence', false );
		await answer();

		expect( locks[ 0 ].release ).toHaveBeenCalledTimes( 1 );
		expect( hook.isAwake() ).toBe( false );
	} );

	it( 'keeps the names when the browser refuses, and asks again on the next return', async () => {
		const { hook, lock, hide, show } = setup( { refuse: true } );

		expect( hook.keepAwake( 'presence', true ) ).toBe( true );
		await vi.waitFor( () => expect( lock.request ).toHaveBeenCalledTimes( 1 ) );
		await Promise.resolve();
		expect( hook.isAwake() ).toBe( false );

		hide();
		show();
		await vi.waitFor( () => expect( lock.request ).toHaveBeenCalledTimes( 2 ) );
	} );

	it( 'keeps the names without the Wake Lock API, and ignores a name that is not one', () => {
		const doc = new EventTarget();
		doc.visibilityState = 'visible';
		const hook = awake( { doc, lock: null } );

		expect( hook.keepAwake( '', true ) ).toBe( false );
		expect( hook.keepAwake( 'presence', true ) ).toBe( true );
		expect( hook.isAwake() ).toBe( false );
		expect( hook.keepAwake( 'presence', false ) ).toBe( false );
	} );

	it( 'is published on window.SitePwa by the device contract, beside the busy hook', () => {
		const device = resolve( process.cwd(), 'assets/js/device.js' );
		runInThisContext( readFileSync( device, 'utf8' ), { filename: device } );
		expect( typeof window.SitePwa.busy ).toBe( 'function' );
		expect( window.SitePwa.busy( 'x', true ) ).toBe( true );
		expect( window.SitePwa.isBusy() ).toBe( true );
		window.SitePwa.busy( 'x', false );

		expect( typeof window.SitePwa.keepAwake ).toBe( 'function' );
		expect( window.SitePwa.keepAwake( 'test', true ) ).toBe( true );
		expect( window.SitePwa.isAwake() ).toBe( false );
		window.SitePwa.keepAwake( 'test', false );
	} );
} );

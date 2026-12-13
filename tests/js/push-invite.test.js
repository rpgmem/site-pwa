import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { invite, enable } = require( '../../assets/js/push.js' );

const DAY = 24 * 60 * 60 * 1000;
const NOW = 1_800_000_000_000;

function store( initial = {} ) {
	const data = { ...initial };
	return {
		data,
		getItem: ( key ) => ( key in data ? data[ key ] : null ),
		setItem: ( key, value ) => {
			data[ key ] = String( value );
		},
	};
}

function card() {
	document.body.innerHTML = `
		<section data-site-pwa-push-invite data-key="BAEC" data-rest="https://x.test/wp-json/site-pwa/v1/push/" data-nonce="fake-nonce" data-failed="failed" hidden>
			<button data-push-later class="close"></button>
			<button data-push-on></button>
			<button data-push-later class="later"></button>
			<p data-push-status></p>
		</section>`;
	return document.querySelector( '[data-site-pwa-push-invite]' );
}

const flush = async () => {
	for ( let i = 0; i < 5; i++ ) {
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
	}
};

function browser( { permission = 'default', answer = 'granted', standalone = true, ok = true } = {} ) {
	const made = { toJSON: () => ( { endpoint: 'https://fcm.googleapis.com/fcm/send/fake' } ) };
	const pushManager = {
		getSubscription: vi.fn( () => Promise.resolve( null ) ),
		subscribe: vi.fn( () => Promise.resolve( made ) ),
	};
	const fetch = vi.fn( () => Promise.resolve( { ok, status: ok ? 200 : 403 } ) );
	return {
		pushManager,
		fetch,
		win: {
			navigator: { userAgent: 'Android', standalone: false, serviceWorker: { ready: Promise.resolve( { pushManager } ) } },
			PushManager: function () {},
			Notification: { permission, requestPermission: vi.fn( () => Promise.resolve( answer ) ) },
			SitePwa: { installed: () => standalone },
			fetch,
		},
	};
}

describe( 'push.js invite (#143)', () => {
	beforeEach( () => {
		document.body.innerHTML = '';
	} );

	it( 'counts one opening per session and shows from the third', () => {
		const local = store();
		for ( let opening = 1; opening <= 2; opening++ ) {
			expect( invite( card(), browser().win, local, store(), NOW ) ).toBe( false );
		}
		const session = store();
		const third = card();
		expect( invite( third, browser().win, local, session, NOW ) ).toBe( true );
		expect( third.hidden ).toBe( false );
		// A second screen in the same session is not another opening.
		invite( card(), browser().win, local, session, NOW );
		expect( local.data[ 'site-pwa-push-opens' ] ).toBe( '3' );
	} );

	it( 'stays hidden outside the installed app, without push, or once the browser was asked', () => {
		const local = () => store( { 'site-pwa-push-opens': '5' } );
		expect( invite( card(), browser( { standalone: false } ).win, local(), store(), NOW ) ).toBe( false );
		expect( invite( card(), { ...browser().win, PushManager: undefined }, local(), store(), NOW ) ).toBe( false );
		expect( invite( card(), browser( { permission: 'granted' } ).win, local(), store(), NOW ) ).toBe( false );
		expect( invite( card(), browser( { permission: 'denied' } ).win, local(), store(), NOW ) ).toBe( false );
		// Storage refused: nothing is counted, so it never shows.
		expect( invite( card(), browser().win, null, null, NOW ) ).toBe( false );
	} );

	it( 'keeps quiet for 30 days after Not now', () => {
		const local = store( { 'site-pwa-push-opens': '5' } );
		const el = card();
		expect( invite( el, browser().win, local, store(), NOW ) ).toBe( true );
		el.querySelector( '.later' ).click();
		expect( el.hidden ).toBe( true );
		expect( local.data[ 'site-pwa-push-invite' ] ).toBe( String( NOW ) );
		expect( invite( card(), browser().win, local, store(), NOW + 29 * DAY ) ).toBe( false );
		expect( invite( card(), browser().win, local, store(), NOW + 31 * DAY ) ).toBe( true );
		const closed = card();
		invite( closed, browser().win, store( { 'site-pwa-push-opens': '5' } ), store(), NOW );
		closed.querySelector( '.close' ).click();
		expect( closed.hidden ).toBe( true );
	} );

	it( 'turns notifications on as Preferences does, and hides', async () => {
		const env = browser();
		const el = card();
		invite( el, env.win, store( { 'site-pwa-push-opens': '3' } ), store(), NOW );
		el.querySelector( '[data-push-on]' ).click();
		await flush();
		expect( env.pushManager.subscribe ).toHaveBeenCalled();
		expect( env.fetch.mock.calls[ 0 ][ 0 ] ).toBe( 'https://x.test/wp-json/site-pwa/v1/push/subscription' );
		expect( env.fetch.mock.calls[ 0 ][ 1 ].headers[ 'X-WP-Nonce' ] ).toBe( 'fake-nonce' );
		expect( el.hidden ).toBe( true );
	} );

	it( 'treats a closed prompt as Not now, hides on a refusal, and says when the site fails', async () => {
		const local = store( { 'site-pwa-push-opens': '3' } );
		const closed = card();
		invite( closed, browser( { answer: 'default' } ).win, local, store(), NOW );
		closed.querySelector( '[data-push-on]' ).click();
		await flush();
		expect( closed.hidden ).toBe( true );
		expect( local.data[ 'site-pwa-push-invite' ] ).toBe( String( NOW ) );

		const refused = card();
		invite( refused, browser( { answer: 'denied' } ).win, store( { 'site-pwa-push-opens': '3' } ), store(), NOW );
		refused.querySelector( '[data-push-on]' ).click();
		await flush();
		expect( refused.hidden ).toBe( true );

		const failing = card();
		invite( failing, browser( { ok: false } ).win, store( { 'site-pwa-push-opens': '3' } ), store(), NOW );
		failing.querySelector( '[data-push-on]' ).click();
		await flush();
		expect( failing.hidden ).toBe( false );
		expect( failing.querySelector( '[data-push-status]' ).textContent ).toBe( 'failed' );
	} );

	it( 'reuses a subscription the browser already holds', async () => {
		const env = browser();
		env.pushManager.getSubscription.mockImplementation( () => Promise.resolve( { toJSON: () => ( {} ) } ) );
		expect( await enable( env.win, 'r/', 'n', 'BAEC' ) ).toBe( 'on' );
		expect( env.pushManager.subscribe ).not.toHaveBeenCalled();
	} );

	it( 'stays hidden when storage refuses to be read', () => {
		const refusing = { getItem: () => {
			throw new Error( 'refused' );
		}, setItem: () => {
			throw new Error( 'refused' );
		} };
		expect( invite( card(), browser().win, refusing, refusing, NOW ) ).toBe( false );
	} );
} );

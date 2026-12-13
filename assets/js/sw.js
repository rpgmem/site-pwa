/**
 * The app's service worker. Site PWA serves it from the site root with
 * `self.SITE_PWA_CONFIG` in front of this file (App\ServiceWorker::config()).
 *
 * It acts on two kinds of request and lets every other one go to the network
 * untouched:
 * - a navigation to an app page: network first, the offline page if the
 *   network fails, and the site-down page if the site answers 502, 503 or
 *   504 (#150); the page itself is never cached, because it may carry
 *   personal data or a nonce;
 * - one of the files it precached (the offline page, the app's stylesheet):
 *   served from the cache.
 * A prefetch or prerender of an app page goes to the network untouched too
 * (#206): what it receives is the browser's to keep or discard.
 */
( function ( scope ) {
	'use strict';

	/** The most buttons a notification shows (#245), as the server sends them. */
	var ACTIONS_MAX = 2;

	// Paths that always go to the network, even under the app's path.
	var NEVER = [ /\/wp-admin(\/|$)/, /\/wp-login\.php$/, /\/wp-json(\/|$)/, /\/admin-ajax\.php$/, /\/xmlrpc\.php$/ ];

	/**
	 * How the worker answers a request.
	 *
	 * @param {URL}    url    Request URL.
	 * @param {string} method HTTP method.
	 * @param {string} mode   Request mode (`navigate` for a page load).
	 * @param {Object} config `origin`, `appPath` and `precache` (a list of URLs).
	 * @return {string} `app`, `static` or `network`.
	 */
	function route( url, method, mode, config ) {
		if ( method !== 'GET' || url.origin !== config.origin ) {
			return 'network';
		}
		if ( url.searchParams.has( 'rest_route' ) ) {
			return 'network';
		}
		for ( var i = 0; i < NEVER.length; i++ ) {
			if ( NEVER[ i ].test( url.pathname ) ) {
				return 'network';
			}
		}
		var inApp = url.pathname === config.appPath || url.pathname + '/' === config.appPath || url.pathname.indexOf( config.appPath ) === 0;
		if ( mode === 'navigate' ) {
			return inApp ? 'app' : 'network';
		}
		for ( var j = 0; j < config.precache.length; j++ ) {
			if ( new URL( config.precache[ j ], url.href ).pathname === url.pathname ) {
				return 'static';
			}
		}
		return 'network';
	}

	/**
	 * Where a tapped notification opens: its URL when it is on this site,
	 * the app's home otherwise.
	 *
	 * @param {string} url    The message's URL.
	 * @param {Object} config `origin` and `appPath`.
	 * @return {string} An absolute URL on this site.
	 */
	function target( url, config ) {
		var home = config.origin + config.appPath;
		try {
			var parsed = new URL( String( url || '' ), home );
			return parsed.origin === config.origin ? parsed.href : home;
		} catch {
			return home;
		}
	}

	/**
	 * A notification's picture (#153), only from this site: the server
	 * checks it too, and the worker refuses whatever else arrives.
	 *
	 * @param {*}      url    The message's `image`.
	 * @param {Object} config `origin`.
	 * @return {string} The address, or '' for none.
	 */
	function picture( url, config ) {
		if ( typeof url !== 'string' || ! url ) {
			return '';
		}
		try {
			var parsed = new URL( url, config.origin + '/' );
			return parsed.origin === config.origin ? parsed.href : '';
		} catch {
			return '';
		}
	}

	/**
	 * A push message (#117) as showNotification() takes it. A message that is
	 * not the site's JSON still shows, with the app's name, because a push the
	 * worker does not show counts against the site on some browsers.
	 *
	 * @param {string} text   The decrypted message.
	 * @param {Object} config `name`, `icon`, `origin` and `appPath`.
	 * @return {{title: string, options: Object}} The notification.
	 */
	function notification( text, config ) {
		var data = {};
		try {
			data = JSON.parse( text || '{}' ) || {};
		} catch {
			data = {};
		}
		var options = {
			body: typeof data.body === 'string' ? data.body : '',
			icon: typeof data.icon === 'string' && data.icon ? data.icon : config.icon,
			badge: config.icon,
			data: { url: target( data.url, config ) },
		};
		if ( typeof data.tag === 'string' && data.tag ) {
			options.tag = data.tag;
		}
		var image = picture( data.image, config );
		if ( image ) {
			options.image = image;
		}
		// The buttons (#245): the label shown, and where each opens kept in
		// the data, on this site only, like the picture.
		var actions = Array.isArray( data.actions ) ? data.actions : [];
		for ( var i = 0; i < actions.length && i < ACTIONS_MAX; i++ ) {
			var action = actions[ i ] || {};
			var opens = picture( action.url, config );
			if ( typeof action.title === 'string' && action.title && opens ) {
				options.actions = options.actions || [];
				options.data.actions = options.data.actions || {};
				options.actions.push( { action: 'a' + i, title: action.title } );
				options.data.actions[ 'a' + i ] = opens;
			}
		}
		// Where a tap is counted (#142), only on this site, like the picture.
		var open = picture( data.open, config );
		if ( open ) {
			options.data.open = open;
		}
		return {
			title: typeof data.title === 'string' && data.title ? data.title : config.name,
			options: options,
			badge: typeof data.badge === 'number' && data.badge >= 0 ? Math.floor( data.badge ) : null,
		};
	}

	/**
	 * A declarative push message (#309) in the worker's own shape. Safari
	 * hands a `mutable` one to the worker as `event.notification`, with no
	 * `event.data`: where it opens is `navigate`, each button opens its own,
	 * and the tap report and the count ride in `data`.
	 *
	 * @param {Object} shown The proposed notification.
	 * @return {Object} The message as the site's JSON would carry it.
	 */
	function declared( shown ) {
		var extra = shown.data && 'object' === typeof shown.data ? shown.data : {};
		var actions = Array.isArray( shown.actions ) ? shown.actions : [];
		return {
			title: shown.title,
			body: shown.body,
			url: shown.navigate,
			tag: shown.tag,
			icon: shown.icon,
			image: shown.image,
			actions: actions.map( function ( action ) {
				return { title: action && action.title, url: action && action.navigate };
			} ),
			open: extra.open,
			badge: extra.badge,
		};
	}

	/**
	 * A push event's message as text: the payload where the browser hands it
	 * over, the declarative notification where it does not (#309).
	 *
	 * @param {Object} event The push event.
	 * @return {string} The message, '' for none.
	 */
	function received( event ) {
		if ( event.data ) {
			return event.data.text();
		}
		return event.notification ? JSON.stringify( declared( event.notification ) ) : '';
	}

	/**
	 * Show a push's count on the app's icon (#141), or clear it at zero; a
	 * push without one, or a browser without the Badging API, leaves it.
	 *
	 * @param {Object}      nav   The worker's navigator.
	 * @param {number|null} count The count the push carried.
	 * @return {Promise} Settled when done.
	 */
	function badge( nav, count ) {
		if ( null === count || ! nav || 'function' !== typeof nav.setAppBadge || 'function' !== typeof nav.clearAppBadge ) {
			return Promise.resolve();
		}
		return Promise.resolve( count > 0 ? nav.setAppBadge( count ) : nav.clearAppBadge() ).catch( function () {} );
	}

	/**
	 * Report a tap to the site (#142): a POST to the signed address the
	 * message carried, with no cookie, whose failure changes nothing.
	 *
	 * @param {*} open The address, or nothing for a message not counted.
	 * @return {Promise} Settled when done.
	 */
	function counted( open ) {
		if ( typeof open !== 'string' || ! open || typeof fetch !== 'function' ) {
			return Promise.resolve();
		}
		return fetch( open, { method: 'POST', credentials: 'omit', keepalive: true } ).then( function () {}, function () {} );
	}

	/**
	 * Whether the site's answer to an app page means it is down for now (a
	 * gateway or maintenance error), so the worker shows its own page (#150).
	 * Any other status, a 404 or a 500 from a screen included, reaches the
	 * page as it is.
	 *
	 * @param {number} status The answer's HTTP status.
	 * @return {boolean} Whether the site-down page replaces it.
	 */
	function down( status ) {
		return status === 502 || status === 503 || status === 504;
	}

	/**
	 * Whether a request is a speculative load (a prefetch or a prerender) rather
	 * than the person opening a page (#206).
	 *
	 * A CDN can refuse a speculative load it cannot serve from its edge cache:
	 * Cloudflare's Speed Brain answers it with 503, and an app page is never in
	 * a cache. Answered by the worker, that 503 became the site-down page,
	 * which the browser then showed for the tap. Left to the network, a
	 * refused prefetch is discarded and the tap loads the page as usual.
	 *
	 * @param {?string} purpose The request's `Sec-Purpose` header, or the
	 *                          older `Purpose` one.
	 * @return {boolean} Whether the worker leaves the request alone.
	 */
	function speculative( purpose ) {
		return typeof purpose === 'string' && /\b(prefetch|prerender)\b/i.test( purpose );
	}

	/**
	 * Load an app page, asking once more after a short pause when the first
	 * answer says the site is down (#183). A busy host or a CDN in front of it
	 * often answers one request with a 502, 503 or 504 and the next one
	 * normally, so the site-down page waits for a second such answer. Any
	 * other answer, and a failure to reach the site, is final at once.
	 *
	 * @param {Function} fetcher Loads the request, as `fetch` does.
	 * @param {*}        request The navigation.
	 * @param {number}   delay   Milliseconds to wait before asking again.
	 * @return {Promise} The answer that decides what the page shows.
	 */
	function retried( fetcher, request, delay ) {
		return fetcher( request ).then( function ( response ) {
			if ( ! down( response.status ) ) {
				return response;
			}
			return new Promise( function ( resolve ) {
				setTimeout( resolve, delay );
			} ).then( function () {
				return fetcher( request );
			} );
		} );
	}

	/**
	 * The site-down page with the status it stands in for (#183), so whoever
	 * reports the problem can say which one it was. The cached copy carries
	 * an empty, hidden `data-site-pwa-status` line that this fills; the status
	 * is a number, so nothing it writes needs escaping.
	 *
	 * @param {*}      page   The cached site-down page.
	 * @param {number} status The HTTP status the site answered.
	 * @return {Promise} The page to show.
	 */
	function marked( page, status ) {
		if ( ! page || typeof page.text !== 'function' || typeof Response !== 'function' ) {
			return Promise.resolve( page );
		}
		return page.text().then( function ( body ) {
			return new Response( body.replace( 'data-site-pwa-status hidden></p>', 'data-site-pwa-status>HTTP ' + Number( status ) + '</p>' ), {
				status: 200,
				headers: { 'Content-Type': 'text/html; charset=UTF-8' },
			} );
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { ACTIONS_MAX: ACTIONS_MAX, route: route, speculative: speculative, notification: notification, declared: declared, received: received, target: target, picture: picture, badge: badge, down: down, counted: counted, retried: retried, marked: marked };
	}

	var config = scope && scope.SITE_PWA_CONFIG;
	if ( ! config || typeof scope.addEventListener !== 'function' ) {
		return;
	}
	config.origin = scope.location.origin;
	config.retryDelay = 'number' === typeof config.retryDelay ? config.retryDelay : 1000;

	scope.addEventListener( 'install', function ( event ) {
		event.waitUntil(
			scope.caches.open( config.cache ).then( function ( cache ) {
				return cache.addAll( config.precache );
			} ).then( function () {
				return scope.skipWaiting();
			} )
		);
	} );

	scope.addEventListener( 'activate', function ( event ) {
		event.waitUntil(
			scope.caches.keys().then( function ( keys ) {
				return Promise.all( keys.filter( function ( key ) {
					return key.indexOf( config.cachePrefix ) === 0 && key !== config.cache;
				} ).map( function ( key ) {
					return scope.caches.delete( key );
				} ) );
			} ).then( function () {
				return scope.clients.claim();
			} )
		);
	} );

	// The page asks which release this worker serves (#84): the answer is the
	// cache name, which changes with every release, look and scheme.
	scope.addEventListener( 'message', function ( event ) {
		var port = event.ports && event.ports[ 0 ];
		if ( port && event.data && 'site-pwa-release' === event.data.type ) {
			port.postMessage( { release: config.cache } );
		}
	} );

	scope.addEventListener( 'push', function ( event ) {
		var shown = notification( received( event ), config );
		event.waitUntil( Promise.all( [
			scope.registration.showNotification( shown.title, shown.options ),
			badge( scope.navigator, shown.badge ),
		] ) );
	} );

	// A tap focuses the app's window when one is open, on the message's
	// screen, or opens one there.
	scope.addEventListener( 'notificationclick', function ( event ) {
		var data = event.notification.data || {};
		// A button opens its own address (#245); anywhere else, the message's.
		var chosen = event.action && data.actions ? data.actions[ event.action ] : null;
		var url = target( chosen || data.url, config );
		event.notification.close();
		event.waitUntil( Promise.all( [
			counted( data.open ),
			scope.clients.matchAll( { type: 'window', includeUncontrolled: true } ).then( function ( windows ) {
				for ( var i = 0; i < windows.length; i++ ) {
					if ( 0 === windows[ i ].url.indexOf( config.origin + config.appPath ) && 'function' === typeof windows[ i ].navigate ) {
						return windows[ i ].focus().then( function ( client ) {
							return client.navigate( url );
						} );
					}
				}
				return scope.clients.openWindow( url );
			} ),
		] ) );
	} );

	scope.addEventListener( 'fetch', function ( event ) {
		var request = event.request;
		var kind = route( new URL( request.url ), request.method, request.mode, config );
		if ( kind === 'app' && speculative( request.headers.get( 'Sec-Purpose' ) || request.headers.get( 'Purpose' ) ) ) {
			return;
		}
		if ( kind === 'app' ) {
			event.respondWith( retried( function ( asked ) {
				return fetch( asked );
			}, request, config.retryDelay ).then( function ( response ) {
				if ( ! down( response.status ) ) {
					return response;
				}
				return scope.caches.match( config.unavailableUrl ).then( function ( page ) {
					return page ? marked( page, response.status ) : response;
				} );
			}, function () {
				return scope.caches.match( config.offlineUrl );
			} ) );
		} else if ( kind === 'static' ) {
			event.respondWith( scope.caches.match( request, { ignoreSearch: true } ).then( function ( cached ) {
				return cached || fetch( request );
			} ) );
		}
	} );
}( typeof self !== 'undefined' ? self : undefined ) );

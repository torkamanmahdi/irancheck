/* global IranCheckPublic */
( function () {
	'use strict';

	var cfg = window.IranCheckPublic || {};
	var i18n = cfg.i18n || {};

	function esc( s ) {
		return String( s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}

	function request( method, path, body ) {
		var opts = { method: method, headers: { Accept: 'application/json' }, credentials: 'same-origin' };
		if ( body ) {
			opts.headers[ 'Content-Type' ] = 'application/json';
			opts.body = JSON.stringify( body );
		}
		return fetch( cfg.rest + path, opts ).then( function ( r ) {
			return r.json().then( function ( data ) {
				if ( ! r.ok ) {
					throw new Error( ( data && data.message ) || i18n.error );
				}
				return data;
			} );
		} );
	}

	function init( root ) {
		var form = root.querySelector( '.irancheck-form' );
		var btn = form.querySelector( '.irancheck-btn' );
		var err = form.querySelector( '.irancheck-error' );
		var captchaRow = form.querySelector( '.irancheck-captcha' );
		var captchaQ = form.querySelector( '.irancheck-captcha-q' );
		var captchaA = form.querySelector( '.irancheck-captcha-a' );
		var results = root.querySelector( '.irancheck-results' );
		var verdict = results.querySelector( '.irancheck-verdict' );
		var chips = results.querySelector( '.irancheck-chips' );
		var table = results.querySelector( '.irancheck-table' );
		var tbody = table.querySelector( 'tbody' );
		var share = results.querySelector( '.irancheck-share' );
		var hp = form.querySelector( '.irancheck-hp' );
		var token = '';

		function loadCaptcha() {
			if ( ! cfg.captcha ) {
				return Promise.resolve();
			}
			return request( 'GET', '/captcha' ).then( function ( c ) {
				token = c.token;
				captchaQ.textContent = c.question;
				captchaRow.hidden = ! c.question;
				captchaA.value = '';
			} );
		}

		function showError( text ) {
			err.textContent = text || '';
			err.hidden = ! text;
		}

		function render( data ) {
			var a = data.analysis;
			var input = form.querySelector( '.irancheck-target' );
			if ( input && ! input.value && data.target ) {
				input.value = data.target;
			}
			var tone = data.status === 'running' ? 'mute' : data.tone;
			verdict.className = 'irancheck-verdict irc-' + tone;
			verdict.textContent = data.status === 'running' ? i18n.running + ' ' + data.progress_label : data.verdict_label;

			var html = '';
			[ [ 'iran', i18n.iran ], [ 'world', i18n.world ] ].forEach( function ( pair ) {
				var r = a[ pair[ 0 ] ];
				if ( ! r.total || r.state === 'pending' ) {
					return;
				}
				var t = r.state === 'none' ? 'mute' : r.state === 'ok' ? 'ok' : ( pair[ 0 ] === 'iran' ? 'flt' : 'bad' );
				var label = r.state === 'none' ? i18n.notTested : r.state === 'ok' ? i18n.reachable : i18n.blocked;
				html += '<span class="irancheck-chip irc-' + t + '">' + esc( pair[ 1 ] ) + ': ' + esc( label ) + ' (' + esc( r.ratio_label ) + ')</span>';
			} );
			if ( a.all.avg_ms !== null ) {
				html += '<span class="irancheck-chip">' + esc( i18n.avg ) + ' ' + esc( a.all.avg_human ) + '</span>';
			}
			chips.innerHTML = html;

			tbody.innerHTML = data.results.map( function ( r ) {
				return '<tr><td>' + esc( r.label ) + '</td><td><span class="irancheck-chip irc-' + esc( r.tone ) + '">' + esc( r.status_label ) + '</span></td><td class="irc-num">' + esc( r.time_human ) + '</td></tr>';
			} ).join( '' );
			table.hidden = data.results.length === 0;
			results.hidden = false;
		}

		/* Shareable link: #ic-{id}-{token} on the same page. */
		function showShare( id, resultToken ) {
			if ( ! share ) {
				return;
			}
			var url = location.href.split( '#' )[ 0 ] + '#ic-' + id + '-' + resultToken;
			share.textContent = i18n.share;
			share.hidden = false;
			share.onclick = function () {
				if ( navigator.clipboard ) {
					navigator.clipboard.writeText( url ).then( function () {
						share.textContent = i18n.copied;
					} );
				} else {
					window.prompt( '', url );
				}
			};
		}

		function poll( id, resultToken ) {
			request( 'GET', '/checks/' + id + '?token=' + encodeURIComponent( resultToken ) ).then( function ( data ) {
				render( data );
				if ( data.status === 'running' ) {
					setTimeout( function () {
						poll( id, resultToken );
					}, cfg.pollInterval || 2000 );
				} else {
					btn.disabled = false;
					showShare( id, resultToken );
					loadCaptcha();
				}
			} ).catch( function ( e ) {
				btn.disabled = false;
				showError( e.message );
			} );
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			showError( '' );
			btn.disabled = true;
			request( 'POST', '/checks', {
				target: form.querySelector( '.irancheck-target' ).value,
				type: form.querySelector( '.irancheck-type' ).value,
				scope: root.getAttribute( 'data-scope' ) || 'both',
				captcha_token: token,
				captcha_answer: captchaA ? captchaA.value : '',
				website: hp ? hp.value : '',
			} ).then( function ( res ) {
				verdict.className = 'irancheck-verdict';
				verdict.textContent = i18n.running;
				chips.innerHTML = '';
				tbody.innerHTML = '';
				table.hidden = true;
				if ( share ) {
					share.hidden = true;
				}
				results.hidden = false;
				poll( res.id, res.token );
			} ).catch( function ( e2 ) {
				btn.disabled = false;
				showError( e2.message );
				loadCaptcha();
			} );
		} );

		loadCaptcha().catch( function () {
			captchaRow.hidden = true;
		} );

		var m = /^#ic-([0-9]+)-([A-Za-z0-9]+)$/.exec( location.hash );
		if ( m && root === document.querySelector( '.irancheck' ) ) {
			btn.disabled = true;
			results.hidden = false;
			verdict.textContent = i18n.running;
			poll( m[1], m[2] );
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '.irancheck' ), function ( root ) {
			if ( root.querySelector( '.irancheck-form' ) ) {
				init( root );
			}
		} );
	} );
}() );

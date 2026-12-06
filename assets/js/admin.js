/* global IranCheckAdmin, wp */
( function () {
	'use strict';

	var cfg = window.IranCheckAdmin || {};
	var i18n = cfg.i18n || {};

	function $( sel, ctx ) {
		return ( ctx || document ).querySelector( sel );
	}
	function $$( sel, ctx ) {
		return Array.prototype.slice.call( ( ctx || document ).querySelectorAll( sel ) );
	}
	function api( path, options ) {
		options = options || {};
		options.path = '/' + cfg.restBase + path;
		return wp.apiFetch( options );
	}
	function errText( err ) {
		return ( err && err.message ) || i18n.error || 'Error';
	}
	function esc( s ) {
		return String( null === s || undefined === s ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	function chip( tone, text ) {
		return '<span class="irc-chip irc-' + esc( tone ) + '">' + esc( text ) + '</span>';
	}
	function busy( btn, on ) {
		if ( btn ) {
			btn.disabled = on;
			btn.classList.toggle( 'irc-busy', on );
		}
	}
	function say( el, text, good ) {
		if ( ! el ) {
			return;
		}
		el.textContent = text || '';
		el.hidden = ! text;
		el.classList.toggle( 'irc-good', !! good );
	}
	function toast( text, bad ) {
		var el = document.createElement( 'div' );
		el.className = 'irc-toast' + ( bad ? ' irc-toast-bad' : '' );
		el.setAttribute( 'role', 'status' );
		el.textContent = text;
		document.body.appendChild( el );
		setTimeout( function () {
			el.remove();
		}, 3000 );
	}

	/* Read a form into a plain object; name[] fields become arrays. */
	function formData( form ) {
		var out = {};
		$$( 'input, select, textarea', form ).forEach( function ( f ) {
			if ( ! f.name || f.disabled ) {
				return;
			}
			var multi = /\[\]$/.test( f.name );
			var key = f.name.replace( /\[\]$/, '' );
			if ( multi && ! out[ key ] ) {
				out[ key ] = [];
			}
			if ( ( 'checkbox' === f.type || 'radio' === f.type ) && ! f.checked ) {
				return;
			}
			if ( multi ) {
				out[ key ].push( f.value );
			} else {
				out[ key ] = 'checkbox' === f.type ? true : f.value;
			}
		} );
		return out;
	}

	/* ---------- global: confirm links, copy fields ---------- */

	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest( '[data-confirm]' );
		if ( link && ! window.confirm( link.getAttribute( 'data-confirm' ) ) ) {
			e.preventDefault();
			return;
		}
		var copy = e.target.closest( '[data-copy]' );
		if ( copy ) {
			copy.select();
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( copy.value ).then( function () {
					toast( i18n.copied );
				} );
			}
		}
	} );

	/* ---------- node picker ---------- */

	$$( '.irc-nodes-box' ).forEach( function ( box ) {
		var select = $( '.irc-mode', box );
		var list = $( '.irc-nodes', box );
		var defaults = {};
		try {
			defaults = JSON.parse( box.getAttribute( 'data-defaults' ) || '{}' );
		} catch ( err ) {}
		select.addEventListener( 'change', function () {
			var mode = select.value;
			list.hidden = 'custom' !== mode;
			if ( defaults[ mode ] && defaults[ mode ].length ) {
				$$( 'input[type=checkbox]', list ).forEach( function ( c ) {
					c.checked = defaults[ mode ].indexOf( c.value ) !== -1;
				} );
			}
		} );
	} );

	/* Nodes are only sent when the user picks them by hand. */
	function nodesFor( form, data ) {
		var mode = $( '.irc-mode', form );
		if ( mode && 'custom' !== mode.value ) {
			data.nodes = [];
		}
		return data;
	}

	/* ---------- quick check ---------- */

	var checkForm = $( '#irc-check-form' );
	if ( checkForm ) {
		checkForm.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var btn = $( 'button[type=submit]', checkForm );
			var data = nodesFor( checkForm, formData( checkForm ) );
			data.port = parseInt( data.port, 10 ) || 0;
			data.save_monitor = !! data.save_monitor;
			busy( btn, true );
			say( $( '.irc-error', checkForm ), '' );
			api( '/checks', { method: 'POST', data: data } )
				.then( function ( res ) {
					window.location.href = res.results_url;
				} )
				.catch( function ( err ) {
					busy( btn, false );
					say( $( '.irc-error', checkForm ), errText( err ) );
				} );
		} );
	}

	var siteBtn = $( '#irc-monitor-site' );
	if ( siteBtn ) {
		siteBtn.addEventListener( 'click', function () {
			busy( siteBtn, true );
			api( '/monitors', { method: 'POST', data: { target: siteBtn.getAttribute( 'data-target' ), type: 'http', mode: 'compare' } } )
				.then( function ( m ) {
					window.location.href = cfg.urls.monitors + '&view=' + m.id;
				} )
				.catch( function ( err ) {
					busy( siteBtn, false );
					toast( errText( err ), true );
				} );
		} );
	}

	/* ---------- result page ---------- */

	var result = $( '#irc-result' );
	if ( result ) {
		var checkId = result.getAttribute( 'data-check' );
		var bar = $( '.irc-progress i' );

		var poll = function () {
			api( '/checks/' + checkId )
				.then( function ( c ) {
					c.results.forEach( function ( r ) {
						var row = $( 'tr[data-node="' + ( window.CSS && CSS.escape ? CSS.escape( r.node ) : r.node ) + '"]' );
						if ( ! row ) {
							return;
						}
						var cells = row.children;
						cells[ 1 ].innerHTML = chip( r.tone, r.status_label + ( r.code && 'pending' !== r.status ? ' · ' + r.code : '' ) );
						cells[ 2 ].textContent = r.time_human;
						if ( cells[ 3 ] ) {
							cells[ 3 ].textContent = r.ip || '—';
						}
						row.title = r.message || '';
					} );
					if ( bar && c.progress.total ) {
						bar.style.width = Math.round( ( 100 * c.progress.done ) / c.progress.total ) + '%';
					}
					if ( 'running' === c.status ) {
						setTimeout( poll, cfg.pollInterval || 2000 );
					} else {
						window.location.reload();
					}
				} )
				.catch( function () {
					setTimeout( poll, ( cfg.pollInterval || 2000 ) * 2 );
				} );
		};
		if ( '1' === result.getAttribute( 'data-running' ) ) {
			setTimeout( poll, cfg.pollInterval || 2000 );
		}

		var rerun = $( '#irc-rerun' );
		if ( rerun ) {
			rerun.addEventListener( 'click', function () {
				busy( rerun, true );
				api( '/checks/' + checkId + '/rerun', { method: 'POST' } )
					.then( function ( res ) {
						window.location.href = res.results_url;
					} )
					.catch( function ( err ) {
						busy( rerun, false );
						toast( errText( err ), true );
					} );
			} );
		}
	}

	/* ---------- monitors ---------- */

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( 'button[data-action]' );
		if ( ! btn ) {
			return;
		}
		var holder = btn.closest( '[data-id]' );
		if ( ! holder ) {
			return;
		}
		var id = holder.getAttribute( 'data-id' );
		var action = btn.getAttribute( 'data-action' );

		if ( 'delete' === action ) {
			if ( ! window.confirm( i18n.confirmDelete ) ) {
				return;
			}
			busy( btn, true );
			api( '/monitors/' + id, { method: 'DELETE' } )
				.then( function () {
					holder.remove();
				} )
				.catch( function ( err ) {
					busy( btn, false );
					toast( errText( err ), true );
				} );
			return;
		}

		busy( btn, true );
		if ( 'run' === action ) {
			toast( i18n.running );
		}
		api( '/monitors/' + id + '/' + action, { method: 'POST' } )
			.then( function () {
				window.location.reload();
			} )
			.catch( function ( err ) {
				busy( btn, false );
				toast( errText( err ), true );
			} );
	} );

	var expiry = $( '#irc-expiry' );
	if ( expiry ) {
		expiry.addEventListener( 'click', function () {
			busy( expiry, true );
			api( '/monitors/' + expiry.getAttribute( 'data-id' ) + '/expiry', { method: 'POST' } )
				.then( function () {
					window.location.reload();
				} )
				.catch( function ( err ) {
					busy( expiry, false );
					toast( errText( err ), true );
				} );
		} );
	}

	var monitorForm = $( '#irc-monitor-form' );
	if ( monitorForm ) {
		monitorForm.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var id = monitorForm.getAttribute( 'data-id' );
			var btn = $( 'button[type=submit]', monitorForm );
			var data = nodesFor( monitorForm, formData( monitorForm ) );
			data.channels = data.channels || [];
			data.is_public = !! data.is_public;
			busy( btn, true );
			say( $( '.irc-error', monitorForm ), '' );
			api( '/monitors' + ( '0' !== id ? '/' + id : '' ), { method: '0' !== id ? 'PUT' : 'POST', data: data } )
				.then( function ( m ) {
					window.location.href = cfg.urls.monitors + '&view=' + m.id;
				} )
				.catch( function ( err ) {
					busy( btn, false );
					say( $( '.irc-error', monitorForm ), errText( err ) );
				} );
		} );
	}

	/* ---------- settings ---------- */

	$$( '[data-test]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			busy( btn, true );
			api( '/notify/test', { method: 'POST', data: { channel: btn.getAttribute( 'data-test' ) } } )
				.then( function () {
					toast( i18n.sent );
				} )
				.catch( function ( err ) {
					toast( errText( err ), true );
				} )
				.then( function () {
					busy( btn, false );
				} );
		} );
	} );

	$$( '[data-bot]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			busy( btn, true );
			api( '/bot/connect', { method: 'POST', data: { channel: btn.getAttribute( 'data-bot' ), on: '1' === btn.getAttribute( 'data-on' ) } } )
				.then( function () {
					toast( i18n.done );
				} )
				.catch( function ( err ) {
					toast( errText( err ), true );
				} )
				.then( function () {
					busy( btn, false );
				} );
		} );
	} );

	var conn = $( '#irc-test-conn' );
	if ( conn ) {
		conn.addEventListener( 'click', function () {
			var msg = $( '#irc-conn-msg' );
			busy( conn, true );
			api( '/service/test', { method: 'POST' } )
				.then( function ( r ) {
					say( msg, r.ok ? i18n.connected + ' · ' + r.nodes_human + ' · ' + r.ms_human : r.message, r.ok );
				} )
				.catch( function ( err ) {
					say( msg, errText( err ) );
				} )
				.then( function () {
					busy( conn, false );
				} );
		} );
	}
} )();

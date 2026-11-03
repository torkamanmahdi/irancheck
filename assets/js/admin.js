/* global IranCheckAdmin, wp */
( function () {
	'use strict';

	var cfg = window.IranCheckAdmin || {};
	var apiFetch = wp.apiFetch;
	var i18n = cfg.i18n || {};

	/* ---------- helpers ---------- */

	function $( sel, ctx ) {
		return ( ctx || document ).querySelector( sel );
	}
	function $$( sel, ctx ) {
		return Array.prototype.slice.call( ( ctx || document ).querySelectorAll( sel ) );
	}
	function digits( value ) {
		var s = String( value );
		if ( ! cfg.persianDigits ) {
			return s;
		}
		return s.replace( /\d/g, function ( d ) {
			return '۰۱۲۳۴۵۶۷۸۹'[ d ];
		} );
	}
	function api( path, options ) {
		options = options || {};
		options.path = '/' + cfg.restBase + path;
		return apiFetch( options );
	}
	function errorMessage( err ) {
		if ( err && err.message ) {
			return err.message;
		}
		return i18n.error || 'Error';
	}
	function toast( text, bad ) {
		var el = document.createElement( 'div' );
		el.className = 'irc-toast' + ( bad ? ' irc-toast-bad' : '' );
		el.textContent = text;
		document.body.appendChild( el );
		setTimeout( function () {
			el.remove();
		}, 3200 );
	}
	function busy( btn, on ) {
		if ( ! btn ) {
			return;
		}
		btn.classList.toggle( 'irc-busy', on );
		btn.disabled = on;
	}
	function showError( el, text ) {
		if ( ! el ) {
			return;
		}
		el.textContent = text || '';
		el.hidden = ! text;
		el.classList.remove( 'irc-good' );
	}
	function showGood( el, text ) {
		showError( el, text );
		el.classList.add( 'irc-good' );
	}
	function escapeHtml( s ) {
		return String( s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	function chip( tone, text ) {
		return '<span class="irc-chip irc-' + escapeHtml( tone ) + '">' + escapeHtml( text ) + '</span>';
	}

	/* Confirm links and select-on-click fields (any page). */
	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest( '[data-confirm]' );
		if ( link && ! window.confirm( link.getAttribute( 'data-confirm' ) ) ) {
			e.preventDefault();
		}
		var field = e.target.closest( '[data-select-all]' );
		if ( field && field.select ) {
			field.select();
		}
	} );

	/* Copy buttons (any page). */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-copy]' );
		if ( ! btn ) {
			return;
		}
		e.preventDefault();
		var text = btn.getAttribute( 'data-copy' );
		if ( navigator.clipboard ) {
			navigator.clipboard.writeText( text ).then( function () {
				toast( i18n.copied );
			} );
		} else {
			window.prompt( '', text );
		}
	} );

	/* ---------- node picker (new check + monitor form) ---------- */

	function nodePicker( form ) {
		var field = $( '#irc-nodes-field', form );
		if ( ! field ) {
			return null;
		}
		var defaults = {};
		try {
			defaults = JSON.parse( form.getAttribute( 'data-defaults' ) || '{}' );
		} catch ( err ) {
			defaults = {};
		}
		var boxes = $$( 'input[name="nodes[]"]', form );
		var count = $( '#irc-nodes-count', form );

		function refresh() {
			var n = 0;
			boxes.forEach( function ( box ) {
				box.closest( '.irc-node' ).classList.toggle( 'irc-on', box.checked );
				if ( box.checked ) {
					n++;
				}
			} );
			if ( count ) {
				count.textContent = ( i18n.nodesSelected || '%s selected' ).replace( '%s', digits( n ) );
			}
		}
		function set( ids ) {
			boxes.forEach( function ( box ) {
				box.checked = ids.indexOf( box.value ) !== -1;
				if ( box.checked && box.closest( '.irc-node' ).hidden ) {
					box.closest( '.irc-node' ).hidden = false;
				}
			} );
			refresh();
		}
		function selected() {
			return boxes.filter( function ( b ) {
				return b.checked;
			} ).map( function ( b ) {
				return b.value;
			} );
		}

		boxes.forEach( function ( box ) {
			box.addEventListener( 'change', function () {
				var custom = $( 'input[name="mode"][value="custom"]', form );
				if ( custom && ! custom.checked ) {
					custom.checked = true;
					$$( '.irc-mode', form ).forEach( function ( m ) {
						m.classList.toggle( 'irc-on', m.contains( custom ) );
					} );
				}
				refresh();
			} );
		} );

		$$( 'input[name="mode"]', form ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				$$( '.irc-mode', form ).forEach( function ( m ) {
					m.classList.toggle( 'irc-on', m.contains( radio ) );
				} );
				if ( radio.value !== 'custom' ) {
					set( defaults[ radio.value ] || [] );
				}
			} );
		} );

		$$( '[data-nodes]', form ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var which = link.getAttribute( 'data-nodes' );
				var ids = [];
				if ( which === 'all' ) {
					ids = boxes.map( function ( b ) {
						return b.value;
					} );
				} else if ( which === 'iran' ) {
					ids = defaults.filtered || [];
				}
				set( ids );
				var custom = $( 'input[name="mode"][value="custom"]', form );
				if ( custom ) {
					custom.checked = true;
					custom.dispatchEvent( new Event( 'change' ) );
					set( ids );
				}
			} );
		} );

		var more = $( '#irc-more-nodes', form );
		if ( more ) {
			more.addEventListener( 'click', function () {
				$$( '.irc-more-node', form ).forEach( function ( n ) {
					n.hidden = false;
				} );
				more.remove();
			} );
		}

		// Initial state: existing selection, or the checked mode's defaults.
		var mode = $( 'input[name="mode"]:checked', form );
		if ( selected().length === 0 && mode && mode.value !== 'custom' ) {
			set( defaults[ mode.value ] || [] );
		} else {
			refresh();
		}

		return { selected: selected, set: set };
	}

	/* ---------- dashboard quick check ---------- */

	function initDashboard() {
		var form = $( '#irc-quick-form' );
		if ( ! form ) {
			return;
		}
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var btn = $( 'button[type="submit"]', form );
			var err = $( '#irc-quick-error' );
			showError( err, '' );
			busy( btn, true );
			api( '/checks', {
				method: 'POST',
				data: {
					target: $( '#irc-quick-target' ).value,
					type: $( '#irc-quick-type' ).value,
					mode: 'compare',
					nodes: [],
				},
			} ).then( function ( res ) {
				window.location.href = res.results_url;
			} ).catch( function ( e2 ) {
				busy( btn, false );
				showError( err, errorMessage( e2 ) );
			} );
		} );
	}

	/* ---------- new check ---------- */

	function initNewCheck() {
		var form = $( '#irc-new-form' );
		if ( ! form ) {
			return;
		}
		var picker = nodePicker( form );
		var typeInput = $( '#irc-type', form );

		$$( '.irc-seg-btn', form ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				$$( '.irc-seg-btn', form ).forEach( function ( b ) {
					b.classList.remove( 'irc-on' );
					b.setAttribute( 'aria-pressed', 'false' );
				} );
				btn.classList.add( 'irc-on' );
				btn.setAttribute( 'aria-pressed', 'true' );
				typeInput.value = btn.getAttribute( 'data-type' );
			} );
		} );

		var fromMonitor = $( '#irc-from-monitor', form );
		if ( fromMonitor ) {
			fromMonitor.addEventListener( 'change', function () {
				if ( ! fromMonitor.value ) {
					return;
				}
				$( '#irc-target', form ).value = fromMonitor.value;
				var type = fromMonitor.options[ fromMonitor.selectedIndex ].getAttribute( 'data-type' );
				var btn = $( '.irc-seg-btn[data-type="' + type + '"]', form );
				if ( btn ) {
					btn.click();
				}
			} );
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var btn = $( 'button[type="submit"]', form );
			var err = $( '#irc-new-error' );
			showError( err, '' );
			busy( btn, true );
			api( '/checks', {
				method: 'POST',
				data: {
					target: $( '#irc-target', form ).value,
					type: typeInput.value,
					mode: ( $( 'input[name="mode"]:checked', form ) || {} ).value || 'compare',
					nodes: picker ? picker.selected() : [],
					port: parseInt( ( $( '#irc-port', form ) || {} ).value || '0', 10 ) || 0,
					save_monitor: !! ( $( '#irc-save', form ) || {} ).checked,
				},
			} ).then( function ( res ) {
				window.location.href = res.results_url;
			} ).catch( function ( e2 ) {
				busy( btn, false );
				showError( err, errorMessage( e2 ) );
			} );
		} );
	}

	/* ---------- result page ---------- */

	function initResult() {
		var root = $( '#irc-result' );
		if ( ! root ) {
			return;
		}
		var id = root.getAttribute( 'data-check' );
		var running = root.getAttribute( 'data-running' ) === '1';
		var table = $( '#irc-results-table' );

		function field( name ) {
			return $( '[data-field="' + name + '"]', root );
		}
		function regionText( r, isIran ) {
			if ( r.state === 'none' ) {
				return cfg.i18n.notTested || '—';
			}
			return r.state === 'ok' ? ( field( isIran ? 'iran-state' : 'world-state' ).getAttribute( 'data-ok' ) || field( isIran ? 'iran-state' : 'world-state' ).textContent ) : field( isIran ? 'iran-state' : 'world-state' ).textContent;
		}
		function applyRow( r ) {
			var row = $( 'tr[data-node="' + r.node + '"]', table );
			if ( ! row ) {
				return;
			}
			var cells = row.children;
			var failed = [ 'ok', 'slow', 'pending' ].indexOf( r.status ) === -1;
			row.setAttribute( 'data-failed', failed ? '1' : '0' );
			row.setAttribute( 'data-ms', r.time_ms === null ? '999999' : r.time_ms );
			row.classList.toggle( 'irc-row-bad', failed );
			cells[ 2 ].innerHTML = chip( r.tone, r.status_label );
			cells[ 3 ].textContent = r.code || '—';
			var w = r.time_ms === null ? 0 : Math.min( 100, Math.round( ( 100 * r.time_ms ) / 1000 ) );
			cells[ 4 ].innerHTML = '<div class="irc-inline"><span class="irc-lat"><i class="irc-lat-' + escapeHtml( r.tone ) + '" style="width:' + w + '%"></i></span><span class="irc-num">' + escapeHtml( r.time_human ) + '</span></div>';
			cells[ 5 ].textContent = r.ip || '—';
			var btn = $( '[data-detail]', cells[ 6 ] );
			if ( btn ) {
				btn.setAttribute( 'data-detail', JSON.stringify( { message: r.message, detail: r.detail } ) );
			}
		}
		function apply( data ) {
			data.results.forEach( applyRow );
			var p = data.progress;
			$( '#irc-progress-fill' ).style.width = ( p.total ? Math.round( ( 100 * p.done ) / p.total ) : 0 ) + '%';
			$( '#irc-progress-text' ).textContent = $( '#irc-progress-text' ).textContent.replace( /^[^·]*/, function () {
				return digits( p.done ) + ' / ' + digits( p.total ) + ' ';
			} );
			var a = data.analysis;
			field( 'iran-sub' ).textContent = a.iran.ratio_label + ' · ' + a.iran.avg_human;
			field( 'world-sub' ).textContent = a.world.ratio_label + ' · ' + a.world.avg_human;
			field( 'success' ).textContent = a.all.success_percent;
			field( 'avg' ).textContent = a.all.avg_human;
			field( 'min' ).textContent = a.all.min_human;
			field( 'max' ).textContent = a.all.max_human;
			field( 'count-failed' ).textContent = digits( a.all.failed );
			if ( data.status !== 'running' ) {
				$( '#irc-progress-fill' ).classList.add( 'irc-bar-done' );
				window.location.reload();
			}
		}
		function poll() {
			api( '/checks/' + id ).then( function ( data ) {
				apply( data );
				if ( data.status === 'running' ) {
					setTimeout( poll, cfg.pollInterval || 2000 );
				}
			} ).catch( function () {
				setTimeout( poll, ( cfg.pollInterval || 2000 ) * 2 );
			} );
		}
		if ( running ) {
			setTimeout( poll, cfg.pollInterval || 2000 );
		}

		// Filters.
		$$( '.irc-filter', root ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				$$( '.irc-filter', root ).forEach( function ( b ) {
					b.classList.remove( 'irc-on' );
				} );
				btn.classList.add( 'irc-on' );
				var failedOnly = btn.getAttribute( 'data-filter' ) === 'failed';
				$$( 'tr.irc-row', table ).forEach( function ( row ) {
					row.hidden = failedOnly && row.getAttribute( 'data-failed' ) !== '1';
				} );
			} );
		} );

		// Sort by latency (within each region group).
		var sortBtn = $( '#irc-sort-latency', root );
		if ( sortBtn ) {
			sortBtn.addEventListener( 'click', function () {
				var tbody = $( 'tbody', table );
				[ 'iran', 'world' ].forEach( function ( region ) {
					var group = $( 'tr.irc-group[data-region="' + region + '"]', tbody );
					if ( ! group ) {
						return;
					}
					var rows = $$( 'tr.irc-row[data-region="' + region + '"]', tbody );
					rows.sort( function ( a, b ) {
						return parseInt( a.getAttribute( 'data-ms' ), 10 ) - parseInt( b.getAttribute( 'data-ms' ), 10 );
					} );
					var anchor = group;
					rows.forEach( function ( row ) {
						anchor.insertAdjacentElement( 'afterend', row );
						anchor = row;
					} );
				} );
				sortBtn.classList.add( 'irc-on' );
			} );
		}

		// Details modal.
		var modal = $( '#irc-detail-modal' );
		root.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '[data-detail]' );
			if ( btn ) {
				var data = {};
				try {
					data = JSON.parse( btn.getAttribute( 'data-detail' ) );
				} catch ( err ) {
					data = {};
				}
				$( '#irc-detail-body' ).textContent = ( data.message ? data.message + '\n\n' : '' ) + JSON.stringify( data.detail || {}, null, 2 );
				modal.hidden = false;
			}
			if ( e.target.closest( '[data-close]' ) || e.target === modal ) {
				modal.hidden = true;
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && modal && ! modal.hidden ) {
				modal.hidden = true;
			}
		} );

		// Rerun.
		var rerun = $( '#irc-rerun', root );
		if ( rerun ) {
			rerun.addEventListener( 'click', function () {
				busy( rerun, true );
				api( '/checks/' + id + '/rerun', { method: 'POST' } ).then( function ( res ) {
					window.location.href = res.results_url;
				} ).catch( function ( e2 ) {
					busy( rerun, false );
					toast( errorMessage( e2 ), true );
				} );
			} );
		}
	}

	/* ---------- monitors ---------- */

	function initMonitors() {
		var table = $( '#irc-monitors-table' );
		var form = $( '#irc-monitor-form' );

		if ( form ) {
			var picker = nodePicker( form );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				var btn = $( 'button[type="submit"]', form );
				var err = $( '#irc-monitor-error' );
				var id = form.getAttribute( 'data-id' );
				showError( err, '' );
				busy( btn, true );
				api( '/monitors' + ( id && id !== '0' ? '/' + id : '' ), {
					method: id && id !== '0' ? 'PUT' : 'POST',
					data: {
						name: $( '#irc-m-name', form ).value,
						target: $( '#irc-m-target', form ).value,
						type: $( '#irc-m-type', form ).value,
						mode: ( $( 'input[name="mode"]:checked', form ) || {} ).value || 'compare',
						nodes: picker ? picker.selected() : [],
						interval_min: $( '#irc-m-interval', form ).value,
						port: parseInt( ( $( '#irc-m-port', form ) || {} ).value || '0', 10 ) || 0,
						channels: $$( 'input[name="channels[]"]:checked', form ).map( function ( c ) {
							return c.value;
						} ),
					},
				} ).then( function () {
					window.location.href = cfg.urls.monitors;
				} ).catch( function ( e2 ) {
					busy( btn, false );
					showError( err, errorMessage( e2 ) );
				} );
			} );
		}

		if ( ! table ) {
			return;
		}
		table.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '[data-action]' );
			if ( ! btn ) {
				return;
			}
			var row = btn.closest( 'tr' );
			var id = row.getAttribute( 'data-id' );
			var action = btn.getAttribute( 'data-action' );
			var notice = $( '#irc-monitor-notice' );

			if ( action === 'delete' ) {
				if ( ! window.confirm( i18n.confirmDelete ) ) {
					return;
				}
				busy( btn, true );
				api( '/monitors/' + id, { method: 'DELETE' } ).then( function () {
					row.remove();
				} ).catch( function ( e2 ) {
					busy( btn, false );
					toast( errorMessage( e2 ), true );
				} );
				return;
			}

			busy( btn, true );
			if ( action === 'run' && notice ) {
				notice.textContent = i18n.running || '';
			}
			api( '/monitors/' + id + '/' + action, { method: 'POST' } ).then( function ( res ) {
				if ( action === 'run' && res.check && res.check.results_url ) {
					window.location.href = res.check.results_url;
					return;
				}
				window.location.reload();
			} ).catch( function ( e2 ) {
				busy( btn, false );
				if ( notice ) {
					notice.textContent = '';
				}
				toast( errorMessage( e2 ), true );
			} );
		} );
	}

	/* ---------- settings ---------- */

	function initSettings() {
		var test = $( '#irc-test-conn' );
		if ( test ) {
			test.addEventListener( 'click', function () {
				busy( test, true );
				api( '/service/test', { method: 'POST' } ).then( function ( res ) {
					var box = $( '#irc-conn-status' );
					var text = $( '#irc-conn-text' );
					box.classList.toggle( 'irc-status-ok', res.ok );
					box.classList.toggle( 'irc-status-bad', ! res.ok );
					var dot = $( '.irc-dot', box );
					dot.className = 'irc-dot ' + ( res.ok ? 'irc-d-ok' : 'irc-d-bad' );
					text.innerHTML = res.ok ? '<strong>' + escapeHtml( i18n.connected ) + '</strong> · ' + escapeHtml( res.nodes_human ) + ' · ' + escapeHtml( res.ms_human ) : '<strong>' + escapeHtml( res.message ) + '</strong>';
					busy( test, false );
				} ).catch( function ( e2 ) {
					busy( test, false );
					toast( errorMessage( e2 ), true );
				} );
			} );
		}

		$$( '[data-test]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var notice = $( '#irc-test-notice' );
				busy( btn, true );
				showError( notice, '' );
				api( '/notify/test', { method: 'POST', data: { channel: btn.getAttribute( 'data-test' ) } } ).then( function () {
					busy( btn, false );
					showGood( notice, i18n.sent );
				} ).catch( function ( e2 ) {
					busy( btn, false );
					showError( notice, errorMessage( e2 ) );
				} );
			} );
		} );

		// Tabs: highlight the section in view / clicked.
		var tabs = $$( '.irc-tab' );
		function activate( hash ) {
			tabs.forEach( function ( t ) {
				t.classList.toggle( 'irc-on', t.getAttribute( 'href' ) === hash );
			} );
		}
		tabs.forEach( function ( t ) {
			t.addEventListener( 'click', function () {
				activate( t.getAttribute( 'href' ) );
			} );
		} );
		if ( window.location.hash ) {
			activate( window.location.hash );
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initDashboard();
		initNewCheck();
		initResult();
		initMonitors();
		initSettings();
	} );
}() );

/* ChairIt - blok Openingstijden (website). Houdt "Nu open" en "vandaag" actueel, ook bij gecachete pagina's. */
( function () {
	'use strict';

	function find( list, test ) {
		for ( var i = 0; i < list.length; i++ ) {
			if ( test( list[ i ], i ) ) {
				return i;
			}
		}
		return -1;
	}

	function update( root ) {
		var data;
		try {
			data = JSON.parse( root.getAttribute( 'data-chairit-hours' ) );
		} catch ( e ) {
			return;
		}

		var now = Date.now() / 1000;
		var today = find( data.days, function ( day ) {
			return now >= day.from && now < day.to;
		} );
		if ( today < 0 ) {
			return; // Gegevens te oud (pagina lang gecachet): laat de servertekst staan.
		}

		root.querySelectorAll( '[data-weekday]' ).forEach( function ( row ) {
			var isToday = Number( row.getAttribute( 'data-weekday' ) ) === data.days[ today ].weekday;
			row.classList.toggle( 'is-today', isToday );
		} );

		var status = root.querySelector( '.chairit-hours__status' );
		if ( ! status ) {
			return;
		}

		var open = find( data.slots, function ( slot ) {
			return now >= slot.s && now < slot.e;
		} );
		var text;

		if ( open >= 0 ) {
			text = data.t.open.replace( '%s', data.slots[ open ].el );
		} else {
			var next = find( data.slots, function ( slot ) {
				return slot.s > now;
			} );
			if ( next < 0 ) {
				text = data.t.closed;
			} else {
				var slot = data.slots[ next ];
				var day = find( data.days, function ( d ) {
					return slot.s >= d.from && slot.s < d.to;
				} );
				if ( day === today ) {
					text = data.t.today.replace( '%s', slot.sl );
				} else if ( day === today + 1 ) {
					text = data.t.tomorrow.replace( '%s', slot.sl );
				} else {
					text = data.t.on.replace( '%1$s', data.days[ day ].label ).replace( '%2$s', slot.sl );
				}
			}
		}

		status.textContent = text;
		status.classList.toggle( 'is-open', open >= 0 );
		status.classList.toggle( 'is-closed', open < 0 );
	}

	function run() {
		document.querySelectorAll( '[data-chairit-hours]' ).forEach( update );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', run );
	} else {
		run();
	}
	window.setInterval( run, 60000 );
} )();

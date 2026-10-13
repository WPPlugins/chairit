/* ChairIt - blok Prijslijst (website). Maakt van de doelgroepen toegankelijke tabbladen. */
( function () {
	'use strict';

	function select( root, tab, focus ) {
		root.querySelectorAll( '[role="tab"]' ).forEach( function ( other ) {
			var selected = other === tab;
			other.setAttribute( 'aria-selected', selected ? 'true' : 'false' );
			other.tabIndex = selected ? 0 : -1;
			document.getElementById( other.getAttribute( 'aria-controls' ) ).hidden = ! selected;
		} );
		if ( focus ) {
			tab.focus();
		}
	}

	function enhance( root ) {
		var tablist = root.querySelector( '.chairit-prices__tabs' );
		if ( ! tablist || root.classList.contains( 'is-enhanced' ) ) {
			return;
		}
		var tabs = Array.prototype.slice.call( tablist.querySelectorAll( 'button' ) );

		tablist.setAttribute( 'role', 'tablist' );
		tablist.hidden = false;
		tabs.forEach( function ( tab ) {
			var panel = document.getElementById( tab.getAttribute( 'aria-controls' ) );
			tab.setAttribute( 'role', 'tab' );
			panel.setAttribute( 'role', 'tabpanel' );
			panel.setAttribute( 'aria-labelledby', tab.id );
			panel.tabIndex = 0;

			tab.addEventListener( 'click', function () {
				select( root, tab, false );
			} );
			tab.addEventListener( 'keydown', function ( event ) {
				var index = tabs.indexOf( tab );
				var next = null;
				if ( 'ArrowRight' === event.key ) {
					next = tabs[ ( index + 1 ) % tabs.length ];
				} else if ( 'ArrowLeft' === event.key ) {
					next = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
				} else if ( 'Home' === event.key ) {
					next = tabs[ 0 ];
				} else if ( 'End' === event.key ) {
					next = tabs[ tabs.length - 1 ];
				}
				if ( next ) {
					event.preventDefault();
					select( root, next, true );
				}
			} );
		} );

		root.classList.add( 'is-enhanced' );
		select( root, tabs[ 0 ], false );
	}

	function run() {
		document.querySelectorAll( '.chairit-prices' ).forEach( enhance );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', run );
	} else {
		run();
	}
} )();

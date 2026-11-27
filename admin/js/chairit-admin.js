/* ChairIt - admin scripts */
( function () {
	'use strict';

	var counter = 0;

	// Unieke sleutel voor nieuwe formuliervelden (PHP leest ze als array-sleutel).
	function uid() {
		counter += 1;
		return 'n' + Date.now().toString( 36 ) + counter;
	}

	function addRange( container, start, end ) {
		var template = document.getElementById( 'chairit-range-template' );
		if ( ! template ) {
			return;
		}
		var name = container.getAttribute( 'data-name' ) + '[' + uid() + ']';
		container.insertAdjacentHTML( 'beforeend', template.innerHTML.split( '__NAME__' ).join( name ) );
		if ( undefined !== start ) {
			var inputs = container.lastElementChild.querySelectorAll( 'input' );
			inputs[ 0 ].value = start;
			inputs[ 1 ].value = end;
		}
	}

	function setDayOpen( row, open ) {
		row.querySelector( '.chairit-open-toggle' ).checked = open;
		row.classList.toggle( 'is-closed', ! open );
	}

	function copyDay( source ) {
		var open = source.querySelector( '.chairit-open-toggle' ).checked;
		var ranges = Array.prototype.map.call( source.querySelectorAll( '.chairit-range' ), function ( range ) {
			var inputs = range.querySelectorAll( 'input' );
			return [ inputs[ 0 ].value, inputs[ 1 ].value ];
		} );

		source.closest( '.chairit-week' ).querySelectorAll( '.chairit-day' ).forEach( function ( row ) {
			if ( row === source ) {
				return;
			}
			var container = row.querySelector( '.chairit-ranges' );
			container.innerHTML = '';
			ranges.forEach( function ( range ) {
				addRange( container, range[ 0 ], range[ 1 ] );
			} );
			setDayOpen( row, open );
		} );
	}

	// Het weekpatroon dat bij een uitzonderingentabel hoort (of het eerste zichtbare).
	function weekFor( element ) {
		var table = element.closest( '[data-chairit-week]' );
		var id = table ? table.getAttribute( 'data-chairit-week' ) : '';
		if ( id && document.getElementById( id ) ) {
			return document.getElementById( id );
		}
		return Array.prototype.find.call( document.querySelectorAll( '.chairit-week' ), function ( week ) {
			return null !== week.offsetParent;
		} ) || null;
	}

	// Gewone tijden van de weekdag van een datum, uit het bijbehorende weekpatroon.
	function weekdayRanges( date, element ) {
		var week = weekFor( element );
		if ( ! date || ! week ) {
			return null;
		}
		var weekday = new Date( date + 'T12:00:00' ).getDay() || 7;
		var row = week.querySelector( '.chairit-day[data-weekday="' + weekday + '"]' );
		if ( ! row || ! row.querySelector( '.chairit-open-toggle' ).checked ) {
			return null;
		}
		var ranges = Array.prototype.map.call( row.querySelectorAll( '.chairit-range' ), function ( range ) {
			var inputs = range.querySelectorAll( 'input' );
			return [ inputs[ 0 ].value, inputs[ 1 ].value ];
		} ).filter( function ( range ) {
			return range[ 0 ] && range[ 1 ];
		} );
		return ranges.length ? ranges : null;
	}

	// Bij een open uitzondering de gewone tijden van die dag voorinvullen, zodat je alleen hoeft aan te passen.
	function prefillException( row ) {
		if ( row.classList.contains( 'is-closed' ) ) {
			return;
		}
		var container = row.querySelector( '.chairit-exception__hours .chairit-ranges' );
		var filled = Array.prototype.some.call( container.querySelectorAll( 'input' ), function ( input ) {
			return '' !== input.value;
		} );
		if ( filled ) {
			return;
		}
		var ranges = weekdayRanges( row.querySelector( '.chairit-exception-start' ).value, row ) || [ [ '09:00', '17:00' ] ];
		container.innerHTML = '';
		ranges.forEach( function ( range ) {
			addRange( container, range[ 0 ], range[ 1 ] );
		} );
	}

	function markDuration() {
		var duration = document.getElementById( 'chairit-duration' );
		if ( ! duration ) {
			return;
		}
		document.querySelectorAll( '[data-chairit-duration]' ).forEach( function ( chip ) {
			var active = chip.getAttribute( 'data-chairit-duration' ) === duration.value;
			chip.classList.toggle( 'is-active', active );
			chip.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
		} );
	}

	function markPriceType() {
		var type = document.getElementById( 'chairit-price-type' );
		if ( type ) {
			type.closest( '.chairit-price' ).classList.toggle( 'is-on-request', 'on_request' === type.value );
		}
	}

	// Weekpatroon vullen met tijden per weekdag (bijv. de openingstijden van een vestiging).
	function fillWeek( week, hours ) {
		week.querySelectorAll( '.chairit-day' ).forEach( function ( row ) {
			var ranges = hours[ row.getAttribute( 'data-weekday' ) ] || [];
			var container = row.querySelector( '.chairit-ranges' );
			container.innerHTML = '';
			if ( ranges.length ) {
				ranges.forEach( function ( range ) {
					addRange( container, range[ 0 ], range[ 1 ] );
				} );
			} else {
				addRange( container );
			}
			setDayOpen( row, ranges.length > 0 );
		} );
	}

	// Nieuwe vestiging aangevinkt terwijl een andere al een rooster heeft: niet voorvullen,
	// anders overlappen de roosters (iemand kan niet op twee plekken tegelijk werken).
	function avoidOverlap( locationId ) {
		var section = document.querySelector( '[data-chairit-location="' + locationId + '"]' );
		var notice = section ? section.querySelector( '.notice-info p' ) : null;
		if ( ! notice ) {
			return; // Al eens opgeslagen: niets aanpassen.
		}
		var busy = Array.prototype.some.call( document.querySelectorAll( '[data-chairit-location]:not([hidden])' ), function ( other ) {
			return other !== section && other.querySelector( '.chairit-open-toggle:checked' );
		} );
		if ( ! busy ) {
			return;
		}
		section.querySelectorAll( '.chairit-day' ).forEach( function ( row ) {
			setDayOpen( row, false );
		} );
		notice.textContent = section.getAttribute( 'data-chairit-empty-text' );
	}

	// Rooster per vestiging alleen tonen als de behandelaar daar werkt.
	function syncScheduleSections() {
		document.querySelectorAll( '[data-chairit-location]' ).forEach( function ( section ) {
			var checkbox = document.querySelector( '.chairit-locations input[value="' + section.getAttribute( 'data-chairit-location' ) + '"]' );
			section.hidden = !! checkbox && ! checkbox.checked;
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		markDuration();
		markPriceType();
		syncScheduleSections();
	} );

	document.addEventListener( 'input', function ( event ) {
		if ( 'chairit-duration' === event.target.id ) {
			markDuration();
		}
	} );

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;

		// Bevestiging bij links met data-chairit-confirm (bijv. verwijderen).
		var link = target.closest( '[data-chairit-confirm]' );
		if ( link && ! window.confirm( link.getAttribute( 'data-chairit-confirm' ) ) ) {
			event.preventDefault();
			return;
		}

		// Behandeling: snelkeuze voor de duur.
		var chip = target.closest( '[data-chairit-duration]' );
		if ( chip ) {
			var duration = document.getElementById( 'chairit-duration' );
			duration.value = chip.getAttribute( 'data-chairit-duration' );
			duration.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			return;
		}

		// Behandeling: nieuwe categorie in plaats van een bestaande.
		if ( target.closest( '.chairit-new-category-toggle' ) ) {
			var category = target.closest( '.chairit-category' );
			category.classList.add( 'is-new' );
			category.querySelector( '.chairit-new-category' ).focus();
			return;
		}

		// Alles / niets selecteren in een paneel.
		var check = target.closest( '[data-chairit-check]' );
		if ( check ) {
			var all = 'all' === check.getAttribute( 'data-chairit-check' );
			check.closest( '.chairit-panel' ).querySelectorAll( 'input[type="checkbox"]' ).forEach( function ( input ) {
				input.checked = all;
			} );
			return;
		}

		if ( target.closest( '.chairit-add-range' ) ) {
			var container = target.closest( '.chairit-day__hours, .chairit-exception__hours' ).querySelector( '.chairit-ranges' );
			var hasRanges = container.querySelector( '.chairit-range' );
			addRange( container, hasRanges ? '' : undefined, '' );
			container.lastElementChild.querySelector( 'input' ).focus();
			return;
		}

		if ( target.closest( '.chairit-remove-range' ) ) {
			var range = target.closest( '.chairit-range' );
			var ranges = range.parentNode;
			range.remove();
			var day = ranges.closest( '.chairit-day' );
			if ( day && ! ranges.querySelector( '.chairit-range' ) ) {
				addRange( ranges );
				setDayOpen( day, false );
			}
			return;
		}

		var copyHours = target.closest( '[data-chairit-hours]' );
		if ( copyHours ) {
			fillWeek( copyHours.closest( '.chairit-section' ).querySelector( '.chairit-week' ), JSON.parse( copyHours.getAttribute( 'data-chairit-hours' ) ) );
			return;
		}

		if ( target.closest( '.chairit-copy-day' ) ) {
			copyDay( target.closest( '.chairit-day' ) );
			return;
		}

		if ( target.closest( '.chairit-add-exception' ) ) {
			var template = document.getElementById( 'chairit-exception-template' );
			var empty = document.querySelector( '.chairit-exceptions-empty' );
			if ( template && empty ) {
				empty.insertAdjacentHTML( 'beforebegin', template.innerHTML.split( '__INDEX__' ).join( uid() ) );
				empty.previousElementSibling.querySelector( 'input[type="date"]' ).focus();
			}
			return;
		}

		if ( target.closest( '.chairit-remove-exception' ) ) {
			target.closest( '.chairit-exception' ).remove();
		}
	} );

	document.addEventListener( 'change', function ( event ) {
		var target = event.target;

		// Snelkeuze-knop van de huidige duur markeren.
		if ( 'chairit-duration' === target.id ) {
			markDuration();
		}

		// Prijssoort "op aanvraag": geen bedrag nodig.
		if ( 'chairit-price-type' === target.id ) {
			markPriceType();
		}

		if ( target.classList.contains( 'chairit-open-toggle' ) ) {
			target.closest( '.chairit-day' ).classList.toggle( 'is-closed', ! target.checked );
		}

		if ( target.closest( '.chairit-locations' ) ) {
			if ( target.checked ) {
				avoidOverlap( target.value );
			}
			syncScheduleSections();
		}

		if ( target.classList.contains( 'chairit-exception-open' ) ) {
			var row = target.closest( '.chairit-exception' );
			row.classList.toggle( 'is-closed', ! target.checked );
			prefillException( row );
		}

		if ( target.classList.contains( 'chairit-exception-start' ) ) {
			prefillException( target.closest( '.chairit-exception' ) );
		}
	} );

	// Foto van een behandelaar: kiezen uit de mediabibliotheek of weghalen.
	function setPhoto( field, id, url ) {
		var img = field.querySelector( 'img' );
		field.querySelector( 'input[name="photo_id"]' ).value = id || 0;
		img.src = url || '';
		img.hidden = ! url;
		field.querySelector( '.chairit-photo__initials' ).hidden = !! url;
		field.querySelector( '[data-chairit-photo-remove]' ).hidden = ! url;
	}

	document.addEventListener( 'click', function ( event ) {
		var choose = event.target.closest( '[data-chairit-photo-choose]' );
		var remove = event.target.closest( '[data-chairit-photo-remove]' );
		var field = ( choose || remove ) && ( choose || remove ).closest( '[data-chairit-photo]' );
		if ( ! field ) {
			return;
		}
		event.preventDefault();

		if ( remove ) {
			setPhoto( field, 0, '' );
			return;
		}
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		if ( ! field.chairitFrame ) {
			field.chairitFrame = window.wp.media( {
				title: field.getAttribute( 'data-title' ),
				button: { text: field.getAttribute( 'data-button' ) },
				library: { type: 'image' },
				multiple: false,
			} );
			field.chairitFrame.on( 'select', function () {
				var photo = field.chairitFrame.state().get( 'selection' ).first().toJSON();
				var sizes = photo.sizes || {};
				setPhoto( field, photo.id, ( sizes.thumbnail || sizes.medium || photo ).url );
			} );
		}
		field.chairitFrame.open();
	} );

	// Instellingen: tabbladen zonder herladen. Alle tabbladen zitten in één formulier; na opslaan terug op hetzelfde tabblad.
	var settingsTabs = document.querySelector( '[data-chairit-settings-tabs]' );
	if ( settingsTabs ) {
		var settingsForm = settingsTabs.closest( 'form' );
		var showTab = function ( key, remember ) {
			var panel = document.querySelector( '[data-chairit-settings-panel="' + key + '"]' );
			if ( ! panel ) {
				return;
			}
			document.querySelectorAll( '[data-chairit-settings-panel]' ).forEach( function ( element ) {
				element.hidden = element !== panel;
			} );
			settingsTabs.querySelectorAll( '[data-tab]' ).forEach( function ( link ) {
				var on = link.getAttribute( 'data-tab' ) === key;
				link.classList.toggle( 'nav-tab-active', on );
				if ( on ) {
					link.setAttribute( 'aria-current', 'page' );
				} else {
					link.removeAttribute( 'aria-current' );
				}
			} );
			if ( remember ) {
				var url = new URL( window.location.href );
				url.searchParams.set( 'tab', key );
				url.searchParams.delete( 'settings-updated' );
				window.history.replaceState( null, '', url.pathname + url.search );
				// options.php stuurt na opslaan terug naar deze pagina: met het tabblad erbij.
				var referer = settingsForm && settingsForm.querySelector( 'input[name="_wp_http_referer"]' );
				if ( referer ) {
					referer.value = url.pathname + url.search;
				}
			}
		};
		settingsTabs.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( '[data-tab]' );
			if ( link ) {
				event.preventDefault();
				showTab( link.getAttribute( 'data-tab' ), true );
			}
		} );
		// Een veld met een fout op een verborgen tabblad: dat tabblad tonen, anders blokkeert de browser stil.
		if ( settingsForm ) {
			settingsForm.addEventListener(
				'invalid',
				function ( event ) {
					var panel = event.target.closest( '[data-chairit-settings-panel]' );
					if ( panel && panel.hidden ) {
						showTab( panel.getAttribute( 'data-chairit-settings-panel' ), true );
					}
				},
				true
			);
		}
		// Een oude link naar een sectie (#chairit_gift_cards): het tabblad van die sectie.
		var target = window.location.hash ? document.getElementById( window.location.hash.slice( 1 ) ) : null;
		var targetPanel = target ? target.closest( '[data-chairit-settings-panel]' ) : null;
		if ( targetPanel ) {
			showTab( targetPanel.getAttribute( 'data-chairit-settings-panel' ), true );
			target.scrollIntoView();
		}
	}

	// Bericht (Pro): alleen de velden die bij het moment, de ontvanger en de kanalen horen; tekens en sms'jes tellen.
	var messageForm = document.querySelector( '[data-chairit-message-form]' );
	if ( messageForm ) {
		var eventSelect = messageForm.querySelector( '[data-chairit-message-event]' );
		var smsText = messageForm.querySelector( '[data-chairit-sms-text]' );
		var smsCount = messageForm.querySelector( '[data-chairit-sms-count]' );
		var smsPreview = messageForm.querySelector( '[data-chairit-sms-preview]' );
		var sample = {};
		try {
			sample = smsText ? JSON.parse( smsText.getAttribute( 'data-sample' ) || '{}' ) : {};
		} catch ( error ) {
			sample = {};
		}
		var gsm = /^[@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&'()*+,\-.\/0-9:;<=>?¡A-ZÄÖÑÜ§¿a-zäöñüà^{}\\\[~\]|€]*$/;

		var count = function () {
			if ( ! smsText || ! smsCount ) {
				return;
			}
			// Zoals de klant de sms krijgt: plaatshouders ingevuld met de voorbeeldgegevens.
			var text = smsText.value.replace( /\{[a-z_]+\}/g, function ( placeholder ) {
				return Object.prototype.hasOwnProperty.call( sample, placeholder ) ? sample[ placeholder ] : placeholder;
			} );
			var plain = gsm.test( text );
			var single = plain ? 160 : 70;
			var part = plain ? 153 : 67;
			var parts = text.length <= single ? 1 : Math.ceil( text.length / part );
			smsCount.textContent = smsCount.getAttribute( 'data-label' ).replace( '%1$d', text.length ).replace( '%2$d', parts ) + ( parts > 1 ? ' ' + smsCount.getAttribute( 'data-long' ) : '' );
			smsCount.classList.toggle( 'is-long', parts > 1 );
			if ( smsPreview ) {
				smsPreview.textContent = text;
			}
		};

		var update = function () {
			var event = eventSelect.value;
			var timed = 'before' === event || 'after' === event;
			// Klantmomenten (verjaardag, jubileum, een tijd niet geweest, actie): altijd aan de klant, altijd een aanbod.
			var clientEvent = -1 !== [ 'birthday', 'anniversary', 'inactive', 'campaign' ].indexOf( event );
			messageForm.querySelectorAll( '[data-chairit-message-recipient]' ).forEach( function ( radio ) {
				if ( clientEvent ) {
					radio.checked = 'client' === radio.value;
				}
				radio.disabled = clientEvent && 'client' !== radio.value;
			} );
			var marketing = messageForm.querySelector( 'input[name="chairit_message[marketing]"]' );
			if ( marketing ) {
				if ( clientEvent ) {
					marketing.checked = true;
				}
				marketing.disabled = clientEvent;
			}
			var recipient = messageForm.querySelector( '[data-chairit-message-recipient]:checked' );
			var client = ! recipient || 'client' === recipient.value;

			var time = messageForm.querySelector( '[data-chairit-message-time]' );
			time.hidden = ! timed && ( ! clientEvent || 'campaign' === event );
			messageForm.querySelector( '[data-chairit-message-unit]' ).hidden = clientEvent;
			messageForm.querySelectorAll( '[data-chairit-message-days]' ).forEach( function ( element ) {
				element.hidden = -1 === element.getAttribute( 'data-chairit-message-days' ).split( ' ' ).indexOf( event );
			} );
			var discount = messageForm.querySelector( '[data-chairit-message-discount]' );
			if ( discount ) {
				messageForm.querySelector( '[data-chairit-message-discount-fields]' ).hidden = 'none' === discount.value;
			}
			messageForm.querySelectorAll( '[data-chairit-message-after]' ).forEach( function ( row ) {
				row.hidden = 'after' !== event;
			} );
			messageForm.querySelectorAll( '[data-chairit-message-client]' ).forEach( function ( element ) {
				element.hidden = ! client;
			} );
			// Eén kanaal per bericht: alleen de velden van e-mail of van sms.
			messageForm.querySelectorAll( '[data-chairit-message-channel]' ).forEach( function ( radio ) {
				messageForm.querySelectorAll( '[data-chairit-message-section="' + radio.getAttribute( 'data-chairit-message-channel' ) + '"]' ).forEach( function ( section ) {
					section.hidden = ! radio.checked;
				} );
			} );
		};

		messageForm.addEventListener( 'change', update );
		if ( smsText ) {
			smsText.addEventListener( 'input', count );
		}
		update();
		count();
	}

	// Sms-koppeling (Berichten > Instellingen): alleen de velden van de gekozen aanbieder.
	var providerSelect = document.querySelector( '[data-chairit-sms-provider-select]' );
	if ( providerSelect ) {
		var showProvider = function () {
			document.querySelectorAll( '[data-chairit-sms-provider]' ).forEach( function ( row ) {
				row.hidden = row.getAttribute( 'data-chairit-sms-provider' ) !== providerSelect.value;
			} );
		};
		providerSelect.addEventListener( 'change', showProvider );
		showProvider();
	}
} )();

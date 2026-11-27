/* ChairIt - blok Afspraak maken (website). Boekingsflow zonder bibliotheken of build-stap.
 *
 * Twee opbouwen met dezelfde onderdelen:
 * - steps:  één keuze per scherm, met voortgangsbalk;
 * - single: alles op één scherm; gemaakte keuzes klappen in tot één regel met "Wijzigen".
 * Met display "popup" staat er alleen een knop op de pagina en opent de stappen-opbouw in een pop-up.
 *
 * Een afspraak kan meerdere behandelingen hebben: ze worden aan- en uitgezet en daarna bevestigd met
 * "Verder". Ze komen na elkaar bij dezelfde behandelaar; alleen behandelaren die alles doen, tellen mee.
 */
( function () {
	'use strict';

	var P = 'chairit-booking__';

	function esc( value ) {
		return String( null === value || undefined === value ? '' : value )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	function format( text, value ) {
		return String( text ).replace( '%s', value );
	}

	// Datum (Y-m-d) plus een aantal dagen, zonder tijdzone-effecten.
	function addDays( date, days ) {
		var parts = date.split( '-' ).map( Number );
		var d = new Date( Date.UTC( parts[ 0 ], parts[ 1 ] - 1, parts[ 2 ] + days ) );
		return d.toISOString().slice( 0, 10 );
	}

	// Rondje met foto, of met de initialen in de kleur van de behandelaar.
	function avatar( member, extra ) {
		if ( member.photo ) {
			return '<span class="' + P + 'avatar has-photo' + extra + '" aria-hidden="true"><img src="' + esc( member.photo ) + '" alt="" loading="lazy"></span>';
		}
		return '<span class="' + P + 'avatar' + extra + '" style="--chairit-avatar:' + esc( member.color ) + '" aria-hidden="true">' + esc( member.initials ) + '</span>';
	}

	function icsDate( iso ) {
		return new Date( iso ).toISOString().replace( /[-:]/g, '' ).replace( /\.\d{3}/, '' );
	}

	// Gegevens die de klant op dit apparaat laat onthouden (alleen in de eigen browser).
	var STORE = 'chairit-booking';

	function loadStore() {
		try {
			var saved = JSON.parse( window.localStorage.getItem( STORE ) || 'null' );
			return saved && 'object' === typeof saved ? saved : null;
		} catch ( e ) {
			return null;
		}
	}

	function saveStore( value ) {
		try {
			if ( value ) {
				window.localStorage.setItem( STORE, JSON.stringify( value ) );
			} else {
				window.localStorage.removeItem( STORE );
			}
		} catch ( e ) {
			// Opslag niet beschikbaar (privévenster): gewoon niet onthouden.
		}
	}

	function Booking( root ) {
		this.root = root;
		this.data = JSON.parse( root.getAttribute( 'data-chairit-booking' ) );
		this.t = this.data.texts;
		this.popup = 'popup' === this.data.display;
		this.single = ! this.popup && 'single' === this.data.layout;
		this.saved = loadStore();
		var remembered = this.saved && this.saved.remember ? this.saved : {};
		this.state = {
			step: null,
			editing: null,
			location: 1 === this.data.locations.length ? this.data.locations[ 0 ].id : null,
			audience: this.data.audiences.length ? this.data.audiences[ 0 ].key : '',
			services: [],
			servicesConfirmed: false,
			staff: null,
			from: null,
			availability: null,
			date: null,
			slot: null,
			loading: false,
			error: '',
			result: null,
			form: {
				name: remembered.name || '',
				email: remembered.email || '',
				phone: remembered.phone || '',
				notes: '',
				newsletter: false,
				sms: true,
				remember: !! remembered.remember,
				payment: 'online',
				code: '',
				birthday_day: '',
				birthday_month: '',
			},
			// Gecontroleerde code (Pro: cadeaubon), voor de behandelingen in key.
			code: null,
			codeError: '',
			codeBusy: false,
		};

		var params = new URLSearchParams( window.location.search );
		var token = params.get( 'chairit_appointment' );
		var preset = this.find( this.data.locations, Number( params.get( 'chairit_location' ) ) );
		if ( preset ) {
			this.state.location = preset.id;
		}
		root.innerHTML = '';
		root.classList.add( 'is-ready', this.single ? 'is-single' : 'is-steps' );
		this.container = root;
		if ( this.popup ) {
			root.classList.add( 'is-popup' );
			this.buildPopup();
		}
		this.bind();

		if ( token && /^[a-f0-9]{32}$/.test( token ) ) {
			this.manage( token );
			// Link uit de e-mail: de pop-up gaat meteen open.
			this.open();
		} else {
			// Met een vooraf gekozen vestiging begint het bij de behandeling (en gaat de pop-up open).
			this.go( preset && ! this.single ? 'service' : this.steps()[ 0 ] );
			if ( preset ) {
				this.open();
			}
		}
	}

	Booking.prototype = {
		// ==== Pop-up ====

		buildPopup: function () {
			var self = this;
			var t = this.t;
			this.root.innerHTML =
				'<button type="button" class="' + P + 'open" data-action="open" aria-haspopup="dialog">' + esc( this.data.buttonText || t.openButton ) + '</button>' +
				'<dialog class="' + P + 'dialog" aria-labelledby="' + P + 'dialog-title">' +
				'<div class="' + P + 'dialog-head"><span class="' + P + 'dialog-title" id="' + P + 'dialog-title">' + esc( t.openButton ) + '</span>' +
				'<button type="button" class="' + P + 'close" data-action="close" aria-label="' + esc( t.close ) + '"><span aria-hidden="true">×</span></button></div>' +
				'<div class="' + P + 'dialog-body"></div></dialog>';
			this.dialog = this.root.querySelector( 'dialog' );
			this.container = this.root.querySelector( '.' + P + 'dialog-body' );

			// Klik op de donkere achtergrond sluit de pop-up.
			this.dialog.addEventListener( 'click', function ( event ) {
				if ( event.target === self.dialog ) {
					self.close();
				}
			} );
			// Ook bij Escape: pagina weer laten scrollen en na afronden opnieuw beginnen.
			this.dialog.addEventListener( 'close', function () {
				document.documentElement.classList.remove( 'chairit-modal-open' );
				if ( 'done' === self.state.step || 'manage' === self.state.step ) {
					self.restart();
				}
				if ( self.opener && self.opener.focus ) {
					self.opener.focus();
				}
			} );
		},

		open: function ( opener ) {
			if ( ! this.popup || this.dialog.open ) {
				return;
			}
			this.opener = opener || this.root.querySelector( '.' + P + 'open' );
			this.dialog.showModal();
			document.documentElement.classList.add( 'chairit-modal-open' );
			this.container.scrollTop = 0;
			var heading = this.container.querySelector( '.' + P + 'title' );
			if ( heading ) {
				heading.focus( { preventScroll: true } );
			}
		},

		close: function () {
			if ( this.popup && this.dialog.open ) {
				this.dialog.close();
			}
		},

		restart: function () {
			this.resetFrom( 'service' );
			this.state.result = null;
			this.state.editing = null;
			if ( -1 !== window.location.search.indexOf( 'chairit_appointment' ) ) {
				window.history.replaceState( null, '', window.location.pathname );
			}
			this.started = false;
			this.go( this.steps()[ 0 ] );
		},

		// Naar het begin van het formulier (in de pop-up: het venster zelf).
		toTop: function () {
			if ( this.popup ) {
				this.container.scrollTop = 0;
			} else {
				this.root.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			}
		},

		// ==== Hulpfuncties ====

		steps: function () {
			var steps = [];
			if ( this.data.locations.length > 1 ) {
				steps.push( 'location' );
			}
			steps.push( 'service' );
			if ( ! this.state.services.length || this.eligibleStaff().length > 1 ) {
				steps.push( 'staff' );
			}
			steps.push( 'time', 'details' );
			return steps;
		},

		stepLabel: function ( step ) {
			return {
				location: this.t.stepLocation,
				service: this.t.stepService,
				staff: this.t.stepStaff,
				time: this.t.stepTime,
				details: this.t.stepDetails,
			}[ step ];
		},

		find: function ( list, id ) {
			for ( var i = 0; i < list.length; i++ ) {
				if ( list[ i ].id === id ) {
					return list[ i ];
				}
			}
			return null;
		},

		// Gekozen behandelingen, in volgorde van kiezen.
		selected: function () {
			var self = this;
			return this.state.services
				.map( function ( id ) {
					return self.find( self.data.services, id );
				} )
				.filter( Boolean );
		},

		// Eén behandeling, of meerdere samen (naam "A + B", duur en prijs opgeteld, behandelaren die alles doen).
		service: function () {
			return this.combine( this.selected() );
		},

		combine: function ( list ) {
			if ( ! list.length ) {
				return null;
			}
			if ( 1 === list.length ) {
				return list[ 0 ];
			}
			var staff = {};
			Object.keys( list[ 0 ].staff ).forEach( function ( location ) {
				var ids = list[ 0 ].staff[ location ].slice();
				list.slice( 1 ).forEach( function ( service ) {
					var other = service.staff[ location ] || [];
					ids = ids.filter( function ( id ) {
						return -1 !== other.indexOf( id );
					} );
				} );
				if ( ids.length ) {
					staff[ location ] = ids;
				}
			} );
			var minutes = 0;
			var amount = 0;
			var types = {};
			list.forEach( function ( service ) {
				minutes += service.minutes;
				amount += null === service.amount ? 0 : service.amount;
				types[ service.priceType ] = true;
			} );
			var type = types.on_request ? 'on_request' : ( types.from ? 'from' : 'fixed' );
			return {
				id: list[ 0 ].id,
				name: list
					.map( function ( service ) {
						return service.name;
					} )
					.join( ' + ' ),
				duration: this.formatDuration( minutes ),
				price: this.formatPrice( amount, type ),
				minutes: minutes,
				amount: amount,
				priceType: type,
				staff: staff,
			};
		},

		// Kan deze behandeling erbij (iemand op de vestiging doet dan nog alles)?
		compatible: function ( id ) {
			if ( -1 !== this.state.services.indexOf( id ) ) {
				return true;
			}
			var combined = this.combine( this.selected().concat( [ this.find( this.data.services, id ) ] ) );
			return !! combined && !! combined.staff[ String( this.state.location ) ];
		},

		formatDuration: function ( minutes ) {
			var t = this.t;
			var hours = Math.floor( minutes / 60 );
			var rest = minutes % 60;
			if ( ! hours ) {
				return String( t.minutesFormat ).replace( '%d', rest );
			}
			if ( ! rest ) {
				return String( t.hoursFormat ).replace( '%d', hours );
			}
			return String( t.hoursMinutes ).replace( '%1$d', hours ).replace( '%2$d', rest );
		},

		formatPrice: function ( amount, type ) {
			if ( 'on_request' === type ) {
				return this.t.onRequest;
			}
			var money = this.data.money;
			var decimals = Math.abs( amount - Math.round( amount ) ) < 0.005 ? 0 : 2;
			var text;
			try {
				text = new Intl.NumberFormat( money.locale, { style: 'currency', currency: money.currency, minimumFractionDigits: decimals, maximumFractionDigits: decimals } ).format( amount );
			} catch ( e ) {
				text = money.currency + ' ' + amount.toFixed( decimals );
			}
			return 'from' === type ? format( this.t.priceFrom, text ) : text;
		},

		location: function () {
			return this.find( this.data.locations, this.state.location );
		},

		member: function () {
			return this.state.staff ? this.find( this.data.staff, this.state.staff ) : null;
		},

		// Behandelingen die op de gekozen vestiging te boeken zijn.
		services: function () {
			var location = String( this.state.location );
			var audience = this.state.audience;
			return this.data.services.filter( function ( service ) {
				return service.staff[ location ] && ( ! audience || service.audience === audience || 'all' === service.audience );
			} );
		},

		eligibleStaff: function () {
			var service = this.service();
			var ids = service && service.staff[ String( this.state.location ) ] ? service.staff[ String( this.state.location ) ] : [];
			var self = this;
			return ids
				.map( function ( id ) {
					return self.find( self.data.staff, id );
				} )
				.filter( Boolean );
		},

		// Vorige boeking op dit apparaat, als die behandeling hier nog te boeken is.
		rebookOption: function () {
			var last = this.saved && this.saved.remember && this.saved.last;
			if ( ! last || this.state.services.length ) {
				return null;
			}
			var self = this;
			var wanted = last.services || ( last.service ? [ last.service ] : [] );
			var list = wanted
				.map( function ( id ) {
					return self.find( self.data.services, id );
				} )
				.filter( Boolean );
			var service = list.length === wanted.length ? this.combine( list ) : null;
			var location = this.find( this.data.locations, last.location );
			var ids = service && location ? service.staff[ String( location.id ) ] : null;
			if ( ! ids || ! ids.length ) {
				return null;
			}
			return {
				location: location,
				service: service,
				services: wanted,
				staff: last.staff && -1 !== ids.indexOf( last.staff ) ? this.find( this.data.staff, last.staff ) : null,
			};
		},

		renderRebook: function () {
			var option = this.rebookOption();
			if ( ! option ) {
				return '';
			}
			var meta = [ option.service.duration ];
			if ( option.staff ) {
				meta.push( this.t.with + ' ' + option.staff.name );
			}
			if ( this.data.locations.length > 1 ) {
				meta.push( option.location.name );
			}
			return (
				'<div class="' + P + 'rebook">' +
				'<span class="' + P + 'rebook-main"><span class="' + P + 'rebook-label">' + esc( this.t.lastTime ) + '</span>' +
				'<strong>' + esc( option.service.name ) + '</strong><span class="' + P + 'rebook-meta">' + esc( meta.join( ' · ' ) ) + '</span></span>' +
				'<button type="button" class="' + P + 'button is-secondary" data-action="rebook">' + esc( this.t.rebook ) + '</button>' +
				'</div>'
			);
		},

		// ==== Navigatie ====

		go: function ( step ) {
			this.state.error = '';

			if ( this.single ) {
				this.state.step = 'single';
				this.render();
				this.ensureTimes();
				return;
			}

			// Met één behandelaar wordt die automatisch gekozen en de stap overgeslagen.
			if ( 'staff' === step && this.state.services.length && 1 === this.eligibleStaff().length ) {
				this.state.staff = this.eligibleStaff()[ 0 ].id;
				step = 'time';
			}
			this.state.step = step;
			this.render();
			this.ensureTimes();
			var heading = this.root.querySelector( '.' + P + 'title' );
			if ( heading && this.started ) {
				heading.focus( { preventScroll: true } );
				this.toTop();
			}
			this.started = true;
		},

		next: function () {
			var steps = this.steps();
			this.go( steps[ Math.min( steps.indexOf( this.state.step ) + 1, steps.length - 1 ) ] );
		},

		back: function () {
			var steps = this.steps();
			this.go( steps[ Math.max( steps.indexOf( this.state.step ) - 1, 0 ) ] );
		},

		// Na een keuze: bij stappen naar de volgende stap, op één scherm naar het volgende onderdeel.
		chosen: function ( section ) {
			if ( ! this.single ) {
				this.next();
				return;
			}
			this.state.editing = null;
			this.state.error = '';
			this.render();
			this.ensureTimes();
			this.reveal( section );
		},

		// Laadt vrije tijden zodra behandeling en behandelaar bekend zijn.
		ensureTimes: function () {
			var needed = this.single ? this.state.servicesConfirmed && null !== this.state.staff : 'time' === this.state.step;
			if ( needed && ! this.state.availability && ! this.state.loading ) {
				this.load( this.state.from );
			} else if ( this.root.querySelector( '.' + P + 'times' ) ) {
				this.renderTimes();
			}
		},

		// Scrolt een onderdeel in beeld (alleen als het nodig is) en zet de focus op de kop.
		reveal: function ( section ) {
			var element = this.root.querySelector( '[data-section="' + section + '"]' );
			if ( ! element ) {
				return;
			}
			var box = element.getBoundingClientRect();
			if ( box.top < 0 || box.top > window.innerHeight * 0.6 ) {
				element.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			}
			var heading = element.querySelector( '.' + P + 'section-title' );
			if ( heading ) {
				heading.focus( { preventScroll: true } );
			}
		},

		announce: function ( message ) {
			var live = this.root.querySelector( '.' + P + 'live' );
			if ( live ) {
				live.textContent = message;
			}
		},

		// ==== Gebeurtenissen ====

		bind: function () {
			var self = this;

			this.root.addEventListener( 'click', function ( event ) {
				var target = event.target.closest( '[data-action]' );
				if ( ! target || ! self.root.contains( target ) ) {
					return;
				}
				var action = target.getAttribute( 'data-action' );
				var value = target.getAttribute( 'data-value' );
				event.preventDefault();

				switch ( action ) {
					case 'location':
						self.state.location = Number( value );
						self.resetFrom( 'service' );
						self.chosen( 'service' );
						break;
					case 'audience':
						self.state.audience = value;
						self.render();
						self.ensureTimes();
						self.root.querySelector( '[data-action="audience"][data-value="' + value + '"]' ).focus();
						break;
					case 'service':
						// Aan- of uitzetten; met "Verder" verder naar de behandelaar.
						var id = Number( value );
						var at = self.state.services.indexOf( id );
						if ( -1 !== at ) {
							self.state.services.splice( at, 1 );
						} else if ( self.state.services.length < self.data.maxServices && self.compatible( id ) ) {
							self.state.services.push( id );
						}
						self.resetFrom( 'staff' );
						self.state.servicesConfirmed = false;
						self.render();
						self.announce( self.state.services.length ? self.service().name + ' · ' + self.service().duration + ' · ' + self.service().price : '' );
						break;
					case 'services-done':
						self.servicesDone();
						break;
					case 'staff':
						self.state.staff = Number( value );
						self.resetFrom( 'time' );
						self.chosen( 'time' );
						break;
					case 'week':
						self.state.date = null;
						self.load( addDays( self.state.availability.days[ 0 ].date, Number( value ) ) );
						break;
					case 'jump':
						self.state.date = null;
						self.load( value );
						break;
					case 'day':
						self.state.date = value;
						self.renderTimes();
						break;
					case 'slot':
						self.state.slot = self.slot( value );
						self.chosen( 'details' );
						break;
					case 'goto':
						if ( self.single ) {
							self.state.editing = value;
							self.render();
							self.ensureTimes();
							self.reveal( value );
						} else {
							self.go( value );
						}
						break;
					case 'back':
						self.back();
						break;
					case 'rebook':
						var option = self.rebookOption();
						if ( option ) {
							self.state.location = option.location.id;
							self.state.services = option.services.slice();
							self.resetFrom( 'staff' );
							self.state.servicesConfirmed = true;
							var eligible = self.eligibleStaff();
							if ( option.staff ) {
								self.state.staff = option.staff.id;
							} else {
								self.state.staff = 1 === eligible.length ? eligible[ 0 ].id : 0;
							}
							if ( self.single ) {
								self.chosen( 'time' );
							} else {
								self.go( 'time' );
							}
						}
						break;
					case 'open':
						self.open( target );
						break;
					case 'close':
						self.close();
						break;
					case 'restart':
						self.restart();
						break;
					case 'cancel-ask':
						self.root.querySelector( '.' + P + 'cancel' ).classList.add( 'is-asking' );
						self.root.querySelector( '[data-action="cancel-confirm"]' ).focus();
						break;
					case 'cancel-keep':
						self.root.querySelector( '.' + P + 'cancel' ).classList.remove( 'is-asking' );
						break;
					case 'cancel-confirm':
						self.cancel();
						break;
					case 'code-apply':
						self.applyCode();
						break;
					case 'code-remove':
						self.removeCode( value );
						break;
				}
			} );

			// Pijltjestoetsen in de tabbladen (doelgroep) en dagen.
			this.root.addEventListener( 'keydown', function ( event ) {
				var group = event.target.closest( '[data-keys]' );
				if ( ! group || -1 === [ 'ArrowLeft', 'ArrowRight' ].indexOf( event.key ) ) {
					return;
				}
				var items = Array.prototype.slice.call( group.querySelectorAll( 'button:not([disabled])' ) );
				var index = items.indexOf( event.target );
				if ( -1 === index ) {
					return;
				}
				event.preventDefault();
				var next = items[ ( index + ( 'ArrowRight' === event.key ? 1 : -1 ) + items.length ) % items.length ];
				next.focus();
				next.click();
			} );

			var remember = function ( event ) {
				var input = event.target;
				if ( input.name && self.state.form.hasOwnProperty( input.name ) ) {
					self.state.form[ input.name ] = 'checkbox' === input.type ? input.checked : input.value;
				}
				if ( 'payment' === input.name ) {
					var submit = self.root.querySelector( '.' + P + 'form [type="submit"] span' );
					if ( submit ) {
						submit.textContent = self.submitLabel();
					}
				}
			};
			this.root.addEventListener( 'input', remember );
			this.root.addEventListener( 'change', remember );

			this.root.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				// Enter in het codeveld controleert de code in plaats van te boeken.
				if ( document.activeElement && 'code' === document.activeElement.name ) {
					self.applyCode();
					return;
				}
				self.submit( event.target );
			} );
		},

		// ==== Codes (Pro: kortingscode en cadeaubon) ====

		// Uitkomst van de gecontroleerde codes (items, due, due_value, note), als die nog bij de gekozen behandelingen hoort.
		appliedCode: function () {
			var code = this.state.code;
			return code && code.key === this.state.services.join( ',' ) && code.items.length ? code : null;
		},

		// Codes laten controleren (alle tegelijk: de server rekent eerst de korting, dan de bon).
		checkCodes: function ( codes, focus ) {
			var self = this;
			this.state.codeBusy = true;
			this.state.codeError = '';
			this.renderForm();
			this.request( 'POST', 'codes/check', { codes: codes, services: this.state.services, email: String( this.state.form.email || '' ).trim() } ).then(
				function ( result ) {
					self.state.codeBusy = false;
					if ( result.ok ) {
						self.state.code = result.json;
						self.state.code.key = self.state.services.join( ',' );
						self.state.code.codes = codes;
						self.state.form.code = '';
					} else {
						self.state.codeError = result.json && result.json.message ? result.json.message : self.data.codes.texts.error;
					}
					self.renderForm();
					var element = self.root.querySelector( focus && self.appliedCode() ? '[data-action="code-remove"]' : '[name="code"]' );
					if ( element ) {
						element.focus();
					}
				},
				function () {
					self.state.codeBusy = false;
					self.state.codeError = self.data.codes.texts.error;
					self.renderForm();
				}
			);
		},

		applyCode: function () {
			var value = String( this.state.form.code || '' ).trim();
			if ( ! value || this.state.codeBusy ) {
				return;
			}
			var applied = this.appliedCode();
			this.checkCodes( ( applied ? applied.codes : [] ).concat( [ value ] ), true );
		},

		// Hoofdletters, spaties en streepjes maken niet uit (zoals op de server).
		removeCode: function ( remove ) {
			var key = function ( code ) {
				return String( code ).replace( /[^a-z0-9]/gi, '' ).toUpperCase();
			};
			var applied = this.appliedCode();
			var codes = applied ? applied.codes.filter( function ( code ) {
				return key( code ) !== key( remove );
			} ) : [];
			this.state.code = null;
			this.state.codeError = '';
			if ( codes.length ) {
				this.checkCodes( codes, false );
			} else {
				this.renderForm();
			}
		},

		// Formulier en samenvatting opnieuw tekenen (de ingevulde velden staan in state.form).
		renderForm: function () {
			this.render();
			this.ensureTimes();
		},

		// Verjaardag (Pro, optioneel): alleen dag en maand.
		birthdayBody: function () {
			var config = this.data.birthday;
			if ( ! config ) {
				return '';
			}
			var form = this.state.form;
			var days = '<option value="">' + esc( config.day ) + '</option>';
			for ( var day = 1; day <= 31; day++ ) {
				days += '<option value="' + day + '"' + ( String( day ) === String( form.birthday_day ) ? ' selected' : '' ) + '>' + day + '</option>';
			}
			var months = '<option value="">' + esc( config.month ) + '</option>';
			config.months.forEach( function ( name, index ) {
				months += '<option value="' + ( index + 1 ) + '"' + ( String( index + 1 ) === String( form.birthday_month ) ? ' selected' : '' ) + '>' + esc( name ) + '</option>';
			} );
			return (
				'<fieldset class="' + P + 'birthday"><legend>' + esc( config.label ) + '</legend>' +
				'<span class="' + P + 'birthday-row"><select name="birthday_day" aria-label="' + esc( config.day ) + '">' + days + '</select>' +
				'<select name="birthday_month" aria-label="' + esc( config.month ) + '">' + months + '</select></span>' +
				'<span class="' + P + 'help">' + esc( config.help ) + '</span></fieldset>'
			);
		},

		codeBody: function () {
			if ( ! this.data.codes ) {
				return '';
			}
			var texts = this.data.codes.texts;
			var applied = this.appliedCode();
			var html = '';
			if ( applied ) {
				html += '<div class="' + P + 'code is-applied">';
				applied.items.forEach( function ( item ) {
					html +=
						'<p class="' + P + 'code-line"><strong>' + esc( item.label ) + ' · ' + esc( item.code ) + '</strong> <span>' + esc( item.amount ) +
						' <button type="button" class="' + P + 'link" data-action="code-remove" data-value="' + esc( item.code ) + '">' + esc( texts.remove ) + '</button></span></p>';
				} );
				html += ( applied.note ? '<p class="' + P + 'help">' + esc( applied.note ) + '</p>' : '' ) + '</div>';
				// Hooguit één kortingscode en één cadeaubon.
				if ( applied.items.length >= 2 ) {
					return html;
				}
			}
			return (
				html +
				'<div class="' + P + 'code"><p class="' + P + 'field"><label for="chairit-code">' + esc( applied ? texts.another : texts.label ) + '</label>' +
				'<span class="' + P + 'code-row"><input id="chairit-code" name="code" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="40" value="' + esc( this.state.form.code ) + '" aria-describedby="chairit-code-help chairit-code-error"' + ( this.state.codeError ? ' aria-invalid="true"' : '' ) + '>' +
				'<button type="button" class="' + P + 'button is-secondary" data-action="code-apply"' + ( this.state.codeBusy ? ' disabled' : '' ) + '>' + esc( this.state.codeBusy ? texts.checking : texts.apply ) + '</button></span>' +
				'<span class="' + P + 'help" id="chairit-code-help">' + esc( texts.help ) + '</span>' +
				'<span class="' + P + 'field-error" id="chairit-code-error" aria-live="polite">' + esc( this.state.codeError ) + '</span></p></div>'
			);
		},

		// Keuze van behandelingen bevestigen en verder naar behandelaar (of tijd).
		servicesDone: function () {
			if ( ! this.state.services.length ) {
				return;
			}
			this.state.servicesConfirmed = true;
			if ( this.single ) {
				// Op één scherm meteen tijden tonen: "geen voorkeur" (of de enige behandelaar).
				var staff = this.eligibleStaff();
				this.state.staff = 1 === staff.length ? staff[ 0 ].id : 0;
			}
			this.chosen( this.single && 1 === this.eligibleStaff().length ? 'time' : 'staff' );
		},

		// copy: de zwevende kopie, verborgen voor schermlezers en niet met tab bereikbaar (de echte knop staat in het blok).
		basketHtml: function ( copy ) {
			var chosen = this.service();
			return (
				'<div class="' + P + 'basket"' + ( copy ? ' aria-hidden="true"' : '' ) + '>' +
				'<span class="' + P + 'basket-main"><strong>' + esc( chosen.name ) + '</strong><span class="' + P + 'basket-meta">' + esc( chosen.duration ) + ' · ' + esc( chosen.price ) + '</span></span>' +
				'<button type="button" class="' + P + 'button is-primary" data-action="services-done"' + ( copy ? ' tabindex="-1"' : '' ) + '>' + esc( this.t.continue ) + '</button>' +
				'</div>'
			);
		},

		// Op de pagina: de balk met "Verder" staat in het blok, onder de behandelingen. Zolang die buiten beeld is
		// (lange prijslijst) en het blok wel in beeld, zweeft een kopie onderaan het scherm. Die staat buiten
		// het thema (geen last van overflow of transform).
		updateFloating: function () {
			var self = this;
			if ( this.popup ) {
				return;
			}
			var choosing = this.single ? ! this.state.servicesConfirmed || 'service' === this.state.editing : 'service' === this.state.step;
			var show = this.state.services.length > 0 && choosing && 'done' !== this.state.step && 'manage' !== this.state.step;

			if ( ! this.floating ) {
				this.floating = document.createElement( 'div' );
				this.floating.className = 'chairit-booking is-floating-basket';
				this.floating.hidden = true;
				document.body.appendChild( this.floating );
				this.floating.addEventListener( 'click', function ( event ) {
					if ( event.target.closest( '[data-action="services-done"]' ) ) {
						self.servicesDone();
					}
				} );
				this.inView = false;
				this.basketInView = true;
				if ( 'IntersectionObserver' in window ) {
					this.observer = new window.IntersectionObserver( function ( entries ) {
						entries.forEach( function ( entry ) {
							if ( entry.target === self.root ) {
								self.inView = entry.isIntersecting;
							} else if ( entry.target === self.observedBasket ) {
								self.basketInView = entry.isIntersecting;
							}
						} );
						self.updateFloating();
					} );
					this.observer.observe( this.root );
				}
			}
			// De balk in het blok wordt bij elke render opnieuw gemaakt: de nieuwe volgen.
			var basket = this.container.querySelector( '.' + P + 'basket' );
			if ( this.observer && basket !== this.observedBasket ) {
				if ( this.observedBasket ) {
					this.observer.unobserve( this.observedBasket );
				}
				this.observedBasket = basket;
				if ( basket ) {
					this.observer.observe( basket );
				}
			}
			// Dezelfde kleuren als het blok.
			var style = window.getComputedStyle( this.root );
			[ '--chairit-accent', '--chairit-on-accent' ].forEach( function ( name ) {
				var value = style.getPropertyValue( name );
				if ( value ) {
					self.floating.style.setProperty( name, value.trim() );
				}
			} );
			this.floating.innerHTML = show ? this.basketHtml( true ) : '';
			this.floating.hidden = ! show || ! basket || ! this.inView || this.basketInView;
		},

		resetFrom: function ( step ) {
			var order = [ 'service', 'staff', 'time' ];
			var index = order.indexOf( step );
			if ( index <= 0 ) {
				this.state.services = [];
				this.state.servicesConfirmed = false;
			}
			if ( index <= 1 ) {
				this.state.staff = null;
			}
			this.state.from = null;
			this.state.availability = null;
			this.state.date = null;
			this.state.slot = null;
		},

		slot: function ( time ) {
			var day = this.day( this.state.date );
			for ( var i = 0; day && i < day.slots.length; i++ ) {
				if ( day.slots[ i ].time === time ) {
					return { date: day.date, time: time, label: day.slots[ i ].label, dayLabel: day.label };
				}
			}
			return null;
		},

		day: function ( date ) {
			var days = this.state.availability ? this.state.availability.days : [];
			for ( var i = 0; i < days.length; i++ ) {
				if ( days[ i ].date === date ) {
					return days[ i ];
				}
			}
			return null;
		},

		// ==== Server ====

		request: function ( method, path, body ) {
			return window
				.fetch( this.data.rest + path, {
					method: method,
					headers: body ? { 'Content-Type': 'application/json' } : {},
					body: body ? JSON.stringify( body ) : undefined,
					credentials: 'same-origin',
				} )
				.then( function ( response ) {
					return response.json().then( function ( json ) {
						return { ok: response.ok, status: response.status, json: json };
					} );
				} );
		},

		load: function ( from ) {
			var self = this;
			var query = this.state.services
				.map( function ( id ) {
					return 'services[]=' + id;
				} )
				.concat( [
				'location=' + this.state.location,
				'staff=' + ( this.state.staff || 0 ),
				'days=7',
			] );
			if ( from ) {
				query.push( 'from=' + from );
			}
			this.state.from = from || null;
			this.state.loading = true;
			this.renderTimes();

			this.request( 'GET', 'availability?' + query.join( '&' ) ).then(
				function ( result ) {
					self.state.loading = false;
					if ( ! result.ok ) {
						self.state.error = self.t.error;
						self.renderTimes();
						return;
					}
					self.state.availability = result.json;
					if ( ! self.day( self.state.date ) ) {
						var first = result.json.days.filter( function ( day ) {
							return day.slots.length;
						} )[ 0 ];
						self.state.date = first ? first.date : result.json.days[ 0 ].date;
					}
					self.renderTimes();
				},
				function () {
					self.state.loading = false;
					self.state.error = self.t.error;
					self.renderTimes();
				}
			);
		},

		// Online betalen voor de gekozen behandeling: '' (niet), 'choice' (klant kiest) of 'required'.
		paymentMode: function () {
			var payments = this.data.payments;
			// Alleen als elke gekozen behandeling online te betalen is (vaste prijs).
			var all =
				!! payments &&
				this.state.services.length > 0 &&
				this.state.services.every( function ( id ) {
					return -1 !== payments.services.indexOf( id );
				} );
			// Betaalt een cadeaubon alles, dan valt er niets online te betalen.
			var code = this.appliedCode();
			if ( ! all || ( code && code.due_value <= 0 ) ) {
				return '';
			}
			return payments.required || this.payRequiredFor === this.payKey() ? 'required' : 'choice';
		},

		// Behandeling + e-mailadres: de server kan online betalen per klant verplichten (nieuw of eerder niet gekomen).
		payKey: function () {
			return this.state.services.join( ',' ) + '|' + String( this.state.form.email ).trim().toLowerCase();
		},

		paysOnline: function () {
			var mode = this.paymentMode();
			return 'required' === mode || ( 'choice' === mode && 'online' === this.state.form.payment );
		},

		submitLabel: function () {
			if ( this.paysOnline() ) {
				return this.data.payments.texts.button;
			}
			return this.data.needsApproval ? this.t.request : this.t.book;
		},

		submit: function ( form ) {
			var self = this;
			var invalid = null;

			if ( ! this.state.slot ) {
				this.reveal( 'time' );
				return;
			}

			// Telefoonnummer: verplicht volgens de instellingen, of nodig voor het sms-vinkje.
			var smsWanted = !! ( this.data.sms && this.state.form.sms );
			[ 'name', 'email', 'phone' ].forEach( function ( field ) {
				var input = form.elements[ field ];
				var message = '';
				if ( 'phone' === field && ! self.data.phoneRequired && ! smsWanted ) {
					message = '';
				} else if ( ! input.value.trim() ) {
					message = 'phone' === field && ! self.data.phoneRequired ? self.t.smsPhone : self.t.required;
				} else if ( 'email' === field && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( input.value.trim() ) ) {
					message = self.t.invalidEmail;
				}
				input.setAttribute( 'aria-invalid', message ? 'true' : 'false' );
				form.querySelector( '#' + input.id + '-error' ).textContent = message;
				if ( message && ! invalid ) {
					invalid = input;
				}
			} );
			if ( invalid ) {
				invalid.focus();
				return;
			}

			var button = form.querySelector( '[type="submit"]' );
			button.disabled = true;
			button.classList.add( 'is-busy' );
			button.querySelector( 'span' ).textContent = this.t.booking;

			this.request( 'POST', 'appointments', {
				services: this.state.services,
				location: this.state.location,
				staff: this.state.staff || 0,
				date: this.state.slot.date,
				time: this.state.slot.time,
				name: this.state.form.name,
				email: this.state.form.email,
				phone: this.state.form.phone,
				notes: this.state.form.notes,
				newsletter: !! ( this.data.newsletter && this.state.form.newsletter ),
				sms: this.data.sms ? !! this.state.form.sms : true,
				payment: this.paymentMode() ? ( this.paysOnline() ? 'online' : 'salon' ) : '',
				// De gecontroleerde codes, plus een code die wel is ingevuld maar niet toegepast (de server controleert hem).
				codes: ( this.appliedCode() ? this.appliedCode().codes : [] ).concat( String( this.state.form.code || '' ).trim() ? [ String( this.state.form.code ).trim() ] : [] ),
				birthday: this.data.birthday && this.state.form.birthday_day && this.state.form.birthday_month ? ( '0' + this.state.form.birthday_month ).slice( -2 ) + '-' + ( '0' + this.state.form.birthday_day ).slice( -2 ) : '',
				website: form.elements.website.value,
				page: window.location.href.split( '#' )[ 0 ],
			} ).then(
				function ( result ) {
					if ( result.ok && result.json.payment_url ) {
						self.rememberDetails();
						button.querySelector( 'span' ).textContent = self.data.payments.texts.redirecting;
						self.announce( self.data.payments.texts.redirecting );
						window.location.assign( result.json.payment_url );
						return;
					}
					if ( result.ok ) {
						self.rememberDetails();
						self.state.code = null;
						self.state.form.code = '';
						self.state.result = result.json;
						self.state.step = 'done';
						self.render();
						self.root.querySelector( '.' + P + 'title' ).focus();
						self.toTop();
						return;
					}
					if ( 409 === result.status ) {
						// Tijd net weg: tijden opnieuw laden en de melding bij de tijden tonen.
						self.state.availability = null;
						self.state.slot = null;
						self.go( 'time' );
						self.state.error = result.json.message;
						self.reveal( 'time' );
						return;
					}
					if ( result.json && 'chairit_payment_required' === result.json.code ) {
						// Deze klant moet online betalen: de keuze verdwijnt en de knop wordt "Bevestigen en betalen".
						self.payRequiredFor = self.payKey();
					}
					self.state.error = result.json && result.json.message ? result.json.message : self.t.error;
					self.render();
					self.ensureTimes();
				},
				function () {
					self.state.error = self.t.error;
					self.render();
					self.ensureTimes();
				}
			);
		},

		// Na een geslaagde boeking: gegevens en keuze onthouden, of juist vergeten.
		rememberDetails: function () {
			var form = this.state.form;
			this.saved = form.remember
				? {
						remember: true,
						name: form.name,
						email: form.email,
						phone: form.phone,
						last: { location: this.state.location, services: this.state.services.slice(), staff: this.state.staff || 0 },
				  }
				: null;
			saveStore( this.saved );
		},

		manage: function ( token ) {
			var self = this;
			this.state.step = 'manage';
			this.token = token;
			this.render();
			this.request( 'GET', 'appointments/' + token ).then(
				function ( result ) {
					self.state.result = result.ok ? result.json : null;
					self.state.error = result.ok ? '' : self.t.notFound;
					self.render();
				},
				function () {
					self.state.error = self.t.error;
					self.render();
				}
			);
		},

		cancel: function () {
			var self = this;
			this.request( 'POST', 'appointments/' + this.token + '/cancel' ).then( function ( result ) {
				if ( result.ok ) {
					self.state.result = result.json;
					self.state.error = '';
					self.render();
					self.announce( self.t.cancelled );
				} else {
					self.state.error = result.json && result.json.message ? result.json.message : self.t.cannotCancel;
					self.render();
				}
			} );
		},

		// ==== Weergave ====

		render: function () {
			var step = this.state.step;
			var finished = 'manage' === step || 'done' === step;
			var html = '';

			// Focus bewaren bij opnieuw tekenen (bijv. op één scherm).
			var active = document.activeElement && this.root.contains( document.activeElement ) ? document.activeElement : null;
			var focusKey = active && active.getAttribute( 'data-action' ) ? '[data-action="' + active.getAttribute( 'data-action' ) + '"][data-value="' + active.getAttribute( 'data-value' ) + '"]' : active && active.id ? '#' + active.id : null;

			if ( ! finished && this.popup ) {
				// Compact: smalle voortgangsbalk en één regel met de keuzes tot nu toe.
				html += this.renderProgressCompact() + this.renderStrip();
			} else if ( ! finished && ! this.single ) {
				html += this.renderProgress();
			}
			html += '<div class="' + P + 'layout' + ( finished ? ' is-single' : '' ) + '">';
			html += '<div class="' + P + 'main">';
			if ( finished ) {
				html += '<section class="' + P + 'panel is-' + step + '">' + this[ 'panel_' + step ]() + '</section>';
			} else if ( this.single ) {
				html += this.renderRebook() + this.renderSingle();
			} else {
				// "Opnieuw boeken" alleen bij de eerste stap.
				html += ( step === this.steps()[ 0 ] ? this.renderRebook() : '' ) + '<section class="' + P + 'panel is-' + step + '">' + this[ 'panel_' + step ]() + '</section>';
			}
			html += '</div>';
			if ( ! finished && ! this.popup ) {
				html += '<aside class="' + P + 'summary" aria-label="' + esc( this.t.summary ) + '">' + this.renderSummary() + '</aside>';
			}
			html += '</div><div class="' + P + 'live screen-reader-text" aria-live="polite"></div>';

			this.container.innerHTML = html;
			this.updateFloating();

			if ( focusKey ) {
				var again = this.root.querySelector( focusKey );
				if ( again ) {
					again.focus( { preventScroll: true } );
				}
			}
		},

		renderProgress: function () {
			var steps = this.steps();
			var current = steps.indexOf( this.state.step );
			var self = this;
			return (
				'<ol class="' + P + 'progress">' +
				steps
					.map( function ( step, index ) {
						var state = index < current ? 'is-done' : index === current ? 'is-current' : '';
						var label = '<span class="' + P + 'progress-dot" aria-hidden="true">' + ( index < current ? '✓' : index + 1 ) + '</span><span class="' + P + 'progress-label">' + esc( self.stepLabel( step ) ) + '</span>';
						return (
							'<li class="' + state + '"' + ( index === current ? ' aria-current="step"' : '' ) + '>' +
							( index < current ? '<button type="button" class="' + P + 'progress-item" data-action="goto" data-value="' + step + '">' + label + '</button>' : '<span class="' + P + 'progress-item">' + label + '</span>' ) +
							'</li>'
						);
					} )
					.join( '' ) +
				'</ol>'
			);
		},

		// Pop-up: segmenten plus "Stap 2 van 4 · Behandeling".
		renderProgressCompact: function () {
			var steps = this.steps();
			var current = steps.indexOf( this.state.step );
			var bar = steps
				.map( function ( step, index ) {
					return '<span class="' + ( index < current ? 'is-done' : index === current ? 'is-current' : '' ) + '"></span>';
				} )
				.join( '' );
			var label = String( this.t.stepOf ).replace( '%1$s', current + 1 ).replace( '%2$s', steps.length );
			return (
				'<div class="' + P + 'steps-compact">' +
				'<div class="' + P + 'steps-bar" aria-hidden="true">' + bar + '</div>' +
				'<p class="' + P + 'steps-label">' + esc( label ) + ' · <strong>' + esc( this.stepLabel( this.state.step ) ) + '</strong></p>' +
				'</div>'
			);
		},

		// Pop-up: één regel met wat er al gekozen is, in plaats van de zijbalk.
		renderStrip: function () {
			var service = this.service();
			if ( ! service ) {
				return '';
			}
			var member = this.member();
			var meta = [ service.duration ];
			if ( member ) {
				meta.push( member.name );
			} else if ( 0 === this.state.staff ) {
				meta.push( this.t.noPreference );
			}
			if ( this.state.slot ) {
				meta.push( this.state.slot.dayLabel + ', ' + this.state.slot.label );
			}
			return (
				'<div class="' + P + 'strip" aria-label="' + esc( this.t.summary ) + '">' +
				'<span class="' + P + 'strip-main"><strong>' + esc( service.name ) + '</strong><span class="' + P + 'strip-meta">' + esc( meta.join( ' · ' ) ) + '</span></span>' +
				'<span class="' + P + 'strip-price">' + esc( service.price ) + '</span>' +
				'</div>'
			);
		},

		header: function ( title, withBack ) {
			return (
				'<div class="' + P + 'header">' +
				( withBack ? '<button type="button" class="' + P + 'back" data-action="back"><span aria-hidden="true">←</span> ' + esc( this.t.back ) + '</button>' : '' ) +
				'<h3 class="' + P + 'title" tabindex="-1">' + esc( title ) + '</h3>' +
				'</div>' +
				( this.state.error ? '<p class="' + P + 'error" role="alert">' + esc( this.state.error ) + '</p>' : '' )
			);
		},

		// ---- Stappen ----

		panel_location: function () {
			return this.header( this.t.chooseLocation, false ) + this.locationBody();
		},

		panel_service: function () {
			return this.header( this.t.chooseService, this.data.locations.length > 1 ) + this.serviceBody();
		},

		panel_staff: function () {
			return this.header( this.t.chooseStaff, true ) + this.staffBody( false );
		},

		panel_time: function () {
			return this.header( this.t.chooseTime, true ) + '<div class="' + P + 'times"></div>';
		},

		panel_details: function () {
			return this.header( this.t.yourDetails, true ) + this.formBody( false );
		},

		// ---- Alles op één scherm ----

		renderSingle: function () {
			var t = this.t;
			var s = this.state;
			var service = this.service();
			var html = '';
			var number = 0;

			var section = function ( key, title, done, body, disabled ) {
				number++;
				return (
					'<section class="' + P + 'section' + ( done ? ' is-done' : '' ) + ( disabled ? ' is-disabled' : '' ) + '" data-section="' + key + '">' +
					'<div class="' + P + 'section-head"><span class="' + P + 'section-num" aria-hidden="true">' + ( done ? '✓' : number ) + '</span>' +
					'<h3 class="' + P + 'section-title" tabindex="-1">' + esc( title ) + '</h3></div>' +
					'<div class="' + P + 'section-body">' + body + '</div></section>'
				);
			};

			var chosenLine = function ( main, meta, key ) {
				return (
					'<div class="' + P + 'chosen"><span><strong>' + esc( main ) + '</strong>' + ( meta ? ' <span class="' + P + 'muted">' + esc( meta ) + '</span>' : '' ) + '</span>' +
					'<button type="button" class="' + P + 'link" data-action="goto" data-value="' + key + '">' + esc( t.change ) + '</button></div>'
				);
			};

			if ( this.data.locations.length > 1 ) {
				var location = this.location();
				html += section(
					'location',
					t.chooseLocation,
					!! location && 'location' !== s.editing,
					location && 'location' !== s.editing ? chosenLine( location.name, '', 'location' ) : this.locationBody()
				);
			}

			var ready = !! service && s.servicesConfirmed;
			html += section(
				'service',
				t.chooseService,
				ready && 'service' !== s.editing,
				ready && 'service' !== s.editing ? chosenLine( service.name, service.duration + ' · ' + service.price, 'service' ) : this.serviceBody(),
				! s.location
			);

			var staff = this.eligibleStaff();
			if ( staff.length > 1 || ! ready ) {
				html += section( 'staff', t.chooseStaff, ready && null !== s.staff && s.staff > 0, ready ? this.staffBody( true ) : '<p class="' + P + 'muted">' + esc( t.chooseStaffFirst ) + '</p>', ! ready );
			}

			html += section( 'time', t.chooseTime, !! s.slot, ready ? '<div class="' + P + 'times"></div>' : '<p class="' + P + 'muted">' + esc( t.chooseStaffFirst ) + '</p>', ! ready );

			var intro = '';
			if ( ! s.slot ) {
				intro = '<p class="' + P + 'muted">' + esc( t.chooseTimeFirst ) + '</p>';
			} else if ( s.error ) {
				// Fout van de server bij versturen.
				intro = '<p class="' + P + 'error" role="alert">' + esc( s.error ) + '</p>';
			}
			html += section( 'details', t.yourDetails, false, intro + this.formBody( ! s.slot ), ! s.slot );

			return html;
		},

		// ---- Onderdelen ----

		locationBody: function () {
			var self = this;
			return (
				'<div class="' + P + 'cards">' +
				this.data.locations
					.map( function ( location ) {
						return (
							'<button type="button" class="' + P + 'card" data-action="location" data-value="' + location.id + '" aria-pressed="' + ( self.state.location === location.id ) + '">' +
							( location.photo ? '<span class="' + P + 'card-photo" aria-hidden="true"><img src="' + esc( location.photo ) + '" alt="" loading="lazy"></span>' : '' ) +
							'<span class="' + P + 'card-title">' + esc( location.name ) + '</span>' +
							'<span class="' + P + 'card-text">' + esc( location.address ).replace( /\n/g, '<br>' ) + '</span>' +
							'</button>'
						);
					} )
					.join( '' ) +
				'</div>'
			);
		},

		serviceBody: function () {
			var self = this;
			var html = '';

			if ( this.data.audiences.length ) {
				html += '<div class="' + P + 'tabs" role="tablist" data-keys>';
				this.data.audiences.forEach( function ( audience ) {
					var selected = self.state.audience === audience.key;
					html += '<button type="button" role="tab" aria-selected="' + selected + '" tabindex="' + ( selected ? 0 : -1 ) + '" data-action="audience" data-value="' + audience.key + '">' + esc( audience.label ) + '</button>';
				} );
				html += '</div>';
			}

			var groups = [];
			var byName = {};
			this.services().forEach( function ( service ) {
				if ( ! byName[ service.category ] ) {
					byName[ service.category ] = { name: service.category, services: [] };
					groups.push( byName[ service.category ] );
				}
				byName[ service.category ].services.push( service );
			} );

			html += '<p class="' + P + 'hint">' + esc( this.t.multiHint ) + '</p>';
			var full = this.state.services.length >= this.data.maxServices;

			groups.forEach( function ( group ) {
				html += '<div class="' + P + 'group"><h4 class="' + P + 'group-title">' + esc( group.name ) + '</h4><div class="' + P + 'list">';
				group.services.forEach( function ( service ) {
					var on = -1 !== self.state.services.indexOf( service.id );
					var possible = on || ( ! full && self.compatible( service.id ) );
					html +=
						'<button type="button" class="' + P + 'service' + ( on ? ' is-selected' : '' ) + '" data-action="service" data-value="' + service.id + '" aria-pressed="' + on + '"' + ( possible ? '' : ' disabled' ) + '>' +
						'<span class="' + P + 'tick" aria-hidden="true"></span>' +
						'<span class="' + P + 'service-main"><span class="' + P + 'service-name">' + esc( service.name ) + '</span>' +
						'<span class="' + P + 'service-meta">' + esc( service.duration ) + ( possible ? ( service.description ? ' · ' + esc( service.description ) : '' ) : ' · ' + esc( full ? self.t.maxReached : self.t.notTogether ) ) + '</span></span>' +
						'<span class="' + P + 'service-price">' + esc( service.price ) + '</span>' +
						'</button>';
				} );
				html += '</div></div>';
			} );

			// Balk met de keuze en "Verder" (in de pop-up vast onderaan het venster; op de pagina zie updateFloating()).
			if ( this.service() ) {
				html += this.basketHtml();
			}
			return html;
		},

		// Kaarten (stappen) of compacte keuzeknoppen (één scherm).
		staffBody: function ( compact ) {
			var self = this;
			var t = this.t;
			var staff = this.eligibleStaff();

			if ( compact ) {
				var pills = '<div class="' + P + 'pills" role="group" aria-label="' + esc( t.chooseStaff ) + '">';
				pills += '<button type="button" class="' + P + 'pill" data-action="staff" data-value="0" aria-pressed="' + ( 0 === this.state.staff ) + '"><span class="' + P + 'avatar is-any is-small" aria-hidden="true">✦</span>' + esc( t.noPreference ) + '</button>';
				staff.forEach( function ( member ) {
					pills +=
						'<button type="button" class="' + P + 'pill" data-action="staff" data-value="' + member.id + '" aria-pressed="' + ( self.state.staff === member.id ) + '"' + ( member.description ? ' title="' + esc( member.description ) + '"' : '' ) + '>' +
						avatar( member, ' is-small' ) + esc( member.name ) + '</button>';
				} );
				return pills + '</div>';
			}

			var html = '<div class="' + P + 'cards is-staff">';
			html +=
				'<button type="button" class="' + P + 'card is-any" data-action="staff" data-value="0" aria-pressed="' + ( 0 === this.state.staff ) + '">' +
				'<span class="' + P + 'avatar is-any" aria-hidden="true">✦</span>' +
				'<span class="' + P + 'card-title">' + esc( t.noPreference ) + '</span>' +
				'<span class="' + P + 'card-text">' + esc( t.noPreferenceTip ) + '</span></button>';
			staff.forEach( function ( member ) {
				html +=
					'<button type="button" class="' + P + 'card" data-action="staff" data-value="' + member.id + '" aria-pressed="' + ( self.state.staff === member.id ) + '">' +
					avatar( member, '' ) +
					'<span class="' + P + 'card-title">' + esc( member.name ) + '</span>' +
					( member.description ? '<span class="' + P + 'card-text">' + esc( member.description ) + '</span>' : '' ) +
					'</button>';
			} );
			return html + '</div>';
		},

		renderTimes: function () {
			var box = this.root.querySelector( '.' + P + 'times' );
			if ( ! box ) {
				return;
			}
			var self = this;
			var data = this.state.availability;
			var selected = this.state.slot;
			var html = '';

			if ( this.state.error && ( ! this.single || ! this.state.slot ) ) {
				html += '<p class="' + P + 'error" role="alert">' + esc( this.state.error ) + '</p>';
			}

			if ( ! data ) {
				box.innerHTML = html + this.skeleton();
				return;
			}

			// Week: navigatie en dagen.
			html += '<div class="' + P + 'week"><button type="button" class="' + P + 'arrow" data-action="week" data-value="-7" aria-label="' + esc( this.t.previousWeek ) + '"' + ( data.has_previous ? '' : ' disabled' ) + '>‹</button>';
			html += '<div class="' + P + 'days" data-keys>';
			data.days.forEach( function ( day ) {
				var current = self.state.date === day.date;
				html +=
					'<button type="button" class="' + P + 'day" data-action="day" data-value="' + day.date + '" aria-pressed="' + current + '" aria-label="' + esc( day.label ) + '"' + ( day.slots.length ? '' : ' disabled' ) + '>' +
					'<span class="' + P + 'day-name">' + esc( day.weekday ) + '</span><span class="' + P + 'day-number">' + esc( day.day ) + '</span><span class="' + P + 'day-month">' + esc( day.month ) + '</span></button>';
			} );
			html += '</div><button type="button" class="' + P + 'arrow" data-action="week" data-value="7" aria-label="' + esc( this.t.nextWeek ) + '"' + ( data.has_next ? '' : ' disabled' ) + '>›</button></div>';

			// Tijden van de gekozen dag.
			var day = this.day( this.state.date );
			html += '<div class="' + P + 'slots' + ( this.state.loading ? ' is-loading' : '' ) + '">';
			if ( this.state.loading ) {
				html += this.skeleton();
			} else if ( day && day.slots.length ) {
				html += '<p class="' + P + 'slots-day">' + esc( day.label ) + '</p>';
				[ 'morning', 'afternoon', 'evening' ].forEach( function ( period ) {
					var slots = day.slots.filter( function ( slot ) {
						return slot.period === period;
					} );
					if ( ! slots.length ) {
						return;
					}
					html += '<div class="' + P + 'period"><p class="' + P + 'period-title">' + esc( self.t[ period ] ) + '</p><div class="' + P + 'slot-grid">';
					slots.forEach( function ( slot ) {
						var on = selected && selected.date === day.date && selected.time === slot.time;
						html += '<button type="button" class="' + P + 'slot' + ( on ? ' is-selected' : '' ) + '" data-action="slot" data-value="' + slot.time + '" aria-pressed="' + !! on + '">' + esc( slot.label ) + '</button>';
					} );
					html += '</div></div>';
				} );
			} else {
				var any = data.days.some( function ( d ) {
					return d.slots.length;
				} );
				html += '<div class="' + P + 'empty"><p>' + esc( any ? this.t.noSlotsDay : this.t.noSlotsWeek ) + '</p>';
				if ( ! any && data.next_available ) {
					html += '<button type="button" class="' + P + 'button is-secondary" data-action="jump" data-value="' + data.next_available + '">' + esc( format( this.t.firstAvailable, this.dateLabel( data.next_available ) ) ) + '</button>';
				} else if ( ! any ) {
					html += '<p>' + esc( this.t.noSlotsAtAll ) + '</p>';
				}
				html += '</div>';
			}
			html += '</div>';

			box.innerHTML = html;
			if ( ! this.state.loading ) {
				this.announce( day && day.slots.length ? day.label : '' );
			}
		},

		dateLabel: function ( date ) {
			var parts = date.split( '-' ).map( Number );
			return new Date( parts[ 0 ], parts[ 1 ] - 1, parts[ 2 ] ).toLocaleDateString( document.documentElement.lang || undefined, { weekday: 'long', day: 'numeric', month: 'long' } );
		},

		skeleton: function () {
			var pills = '';
			for ( var i = 0; i < 8; i++ ) {
				pills += '<span></span>';
			}
			return '<div class="' + P + 'skeleton" aria-hidden="true">' + pills + '</div><p class="screen-reader-text">' + esc( this.t.loading ) + '</p>';
		},

		formBody: function ( disabled ) {
			var t = this.t;
			var form = this.state.form;
			var field = function ( name, type, label, attrs, help ) {
				return (
					'<p class="' + P + 'field">' +
					'<label for="chairit-' + name + '">' + esc( label ) + '</label>' +
					( 'textarea' === type
						? '<textarea id="chairit-' + name + '" name="' + name + '" rows="3" placeholder="' + esc( t.notesPlaceholder ) + '">' + esc( form[ name ] ) + '</textarea>'
						: '<input id="chairit-' + name + '" name="' + name + '" type="' + type + '" value="' + esc( form[ name ] ) + '" ' + attrs + ' aria-describedby="chairit-' + name + '-error' + ( help ? ' chairit-' + name + '-help' : '' ) + '">' ) +
					( help ? '<span class="' + P + 'help" id="chairit-' + name + '-help">' + esc( help ) + '</span>' : '' ) +
					'<span class="' + P + 'field-error" id="chairit-' + name + '-error" aria-live="polite"></span>' +
					'</p>'
				);
			};

			var check = function ( name, label ) {
				return '<label class="' + P + 'optin"><input type="checkbox" name="' + name + '" id="chairit-' + name + '"' + ( form[ name ] ? ' checked' : '' ) + '><span>' + esc( label ) + '</span></label>';
			};

			return (
				'<form class="' + P + 'form" novalidate><fieldset' + ( disabled ? ' disabled' : '' ) + '>' +
				'<div class="' + P + 'fields">' +
				field( 'name', 'text', t.name, 'autocomplete="name" required maxlength="191"' ) +
				field( 'email', 'email', t.email, 'autocomplete="email" required maxlength="191"' ) +
				field( 'phone', 'tel', t.phone, 'autocomplete="tel" maxlength="50"' + ( this.data.phoneRequired ? ' required' : '' ), this.data.phoneRequired ? t.phoneHelpNeeded : t.phoneHelp ) +
				field( 'notes', 'textarea', t.notes, '' ) +
				'</div>' +
				this.birthdayBody() +
				this.codeBody() +
				this.paymentBody() +
				'<div class="' + P + 'optins">' +
				( this.data.sms ? check( 'sms', this.data.sms.label ) : '' ) +
				( this.data.newsletter ? check( 'newsletter', t.newsletterLabel ) : '' ) +
				check( 'remember', t.remember ) +
				'</div>' +
				'<p class="' + P + 'honeypot" aria-hidden="true"><label>' + esc( t.honeypot ) + ' <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>' +
				( t.cancelPolicy ? '<p class="' + P + 'policy">' + esc( t.cancelPolicy ) + '</p>' : '' ) +
				'<p class="' + P + 'privacy">' + esc( t.privacy ) + ( this.data.privacyUrl ? ' <a href="' + esc( this.data.privacyUrl ) + '" target="_blank" rel="noopener">' + esc( t.privacyLink ) + '</a>' : '' ) + '</p>' +
				'<button type="submit" class="' + P + 'button is-primary is-large"><span>' + esc( this.submitLabel() ) + '</span></button>' +
				'</fieldset></form>'
			);
		},

		paymentBody: function () {
			var mode = this.paymentMode();
			if ( ! mode ) {
				return '';
			}
			var texts = this.data.payments.texts;
			var current = this.state.form.payment;
			var test = this.data.payments.testMode ? '<p class="' + P + 'pay-test">' + esc( texts.testMode ) + '</p>' : '';

			if ( 'required' === mode ) {
				return '<div class="' + P + 'pay"><p class="' + P + 'pay-required">' + esc( texts.required ) + '</p>' + test + '</div>';
			}
			var option = function ( value, label, help ) {
				return (
					'<label class="' + P + 'pay-option">' +
					'<input type="radio" name="payment" value="' + value + '"' + ( value === current ? ' checked' : '' ) + '>' +
					'<span><strong>' + esc( label ) + '</strong>' + ( help ? '<small>' + esc( help ) + '</small>' : '' ) + '</span>' +
					'</label>'
				);
			};
			return (
				'<fieldset class="' + P + 'pay"><legend>' + esc( texts.title ) + '</legend>' +
				option( 'online', texts.online, texts.onlineHelp ) +
				option( 'salon', texts.salon, '' ) +
				test +
				'</fieldset>'
			);
		},

		renderSummary: function () {
			var t = this.t;
			var service = this.service();
			var location = this.location();
			var member = this.member();
			var rows = '';

			if ( ! service ) {
				return '<p class="' + P + 'summary-title">' + esc( t.summary ) + '</p><p class="' + P + 'summary-empty">' + esc( t.nothingYet ) + '</p>';
			}

			var row = function ( label, value, step ) {
				return (
					'<div class="' + P + 'summary-row"><dt>' + esc( label ) + '</dt><dd>' + value +
					( step ? ' <button type="button" class="' + P + 'link" data-action="goto" data-value="' + step + '">' + esc( t.change ) + '</button>' : '' ) +
					'</dd></div>'
				);
			};

			var list = this.selected();
			if ( list.length > 1 ) {
				list.forEach( function ( item ) {
					rows += '<div class="' + P + 'summary-service"><span class="' + P + 'summary-name">' + esc( item.name ) + '</span><span class="' + P + 'summary-price">' + esc( item.price ) + '</span></div>';
				} );
				rows += '<div class="' + P + 'summary-service is-total"><span class="' + P + 'summary-name">' + esc( t.total ) + '</span><span class="' + P + 'summary-price">' + esc( service.price ) + '</span></div>';
			} else {
				rows += '<div class="' + P + 'summary-service"><span class="' + P + 'summary-name">' + esc( service.name ) + '</span><span class="' + P + 'summary-price">' + esc( service.price ) + '</span></div>';
			}
			var code = this.appliedCode();
			if ( code ) {
				code.items.forEach( function ( item ) {
					rows += '<div class="' + P + 'summary-service"><span class="' + P + 'summary-name">' + esc( item.label ) + '</span><span class="' + P + 'summary-price">' + esc( item.amount ) + '</span></div>';
				} );
				rows += '<div class="' + P + 'summary-service is-total"><span class="' + P + 'summary-name">' + esc( this.data.codes.texts.toPay ) + '</span><span class="' + P + 'summary-price">' + esc( code.due ) + '</span></div>';
			}
			rows += '<dl>';
			rows += row( t.duration, esc( service.duration ), '' );
			if ( null !== this.state.staff && this.eligibleStaff().length > 1 ) {
				rows += row( t.with, member ? esc( member.name ) : esc( t.noPreference ), this.single ? '' : 'staff' );
			} else if ( member ) {
				rows += row( t.with, esc( member.name ), '' );
			}
			if ( this.state.slot ) {
				rows += row( t.when, esc( this.state.slot.dayLabel ) + '<br>' + esc( this.state.slot.label ), this.single ? '' : 'time' );
			}
			if ( location ) {
				rows += row( t.at, esc( location.name ), this.data.locations.length > 1 ? 'location' : '' );
			}
			rows += '</dl>';

			return '<p class="' + P + 'summary-title">' + esc( t.summary ) + '</p>' + rows;
		},

		details: function ( result ) {
			var t = this.t;
			var self = this;
			return (
				'<dl class="' + P + 'details">' +
				'<div><dt>' + esc( t.stepService ) + '</dt><dd>' +
				( result.services && result.services.length > 1
					? result.services
							.map( function ( item ) {
								return esc( item.name ) + ' <span class="' + P + 'muted">' + esc( item.duration ) + '</span>';
							} )
							.join( '<br>' ) + '<br>' + esc( t.total ) + ': ' + esc( result.duration )
					: esc( result.service ) + ' · ' + esc( result.duration ) ) +
				'</dd></div>' +
				'<div><dt>' + esc( t.when ) + '</dt><dd>' + esc( result.weekday ) + ' ' + esc( result.date ) + '<br>' + esc( result.time ) + ' – ' + esc( result.end_time ) + '</dd></div>' +
				'<div><dt>' + esc( t.with ) + '</dt><dd>' + esc( result.staff ) + '</dd></div>' +
				'<div><dt>' + esc( t.at ) + '</dt><dd>' + esc( result.location ) + ( result.address ? '<br><span class="' + P + 'muted">' + esc( result.address ).replace( /\n/g, ', ' ) + '</span>' : '' ) + '</dd></div>' +
				'<div><dt>' + esc( t.price ) + '</dt><dd>' + esc( result.price ) + '</dd></div>' +
				( result.adjustments
					? result.adjustments
							.map( function ( item ) {
								return '<div><dt>' + esc( item.label ) + '</dt><dd>' + esc( item.amount ) + '</dd></div>';
							} )
							.join( '' ) + ( self.data.codes ? '<div><dt>' + esc( self.data.codes.texts.toPay ) + '</dt><dd>' + esc( result.due ) + '</dd></div>' : '' )
					: '' ) +
				( result.payment ? '<div><dt>' + esc( result.payment.title ) + '</dt><dd>' + esc( result.payment.label ) + ' · ' + esc( result.payment.amount ) + '</dd></div>' : '' ) +
				'</dl>'
			);
		},

		ics: function ( result ) {
			var lines = [
				'BEGIN:VCALENDAR',
				'VERSION:2.0',
				'PRODID:-//ChairIt//Appointments//EN',
				'BEGIN:VEVENT',
				'UID:chairit-' + result.id + '@' + window.location.hostname,
				'DTSTAMP:' + icsDate( new Date().toISOString() ),
				'DTSTART:' + icsDate( result.start ),
				'DTEND:' + icsDate( result.end ),
				'SUMMARY:' + ( result.service + ' – ' + result.location ).replace( /([,;])/g, '\\$1' ),
				'LOCATION:' + ( result.address || result.location ).replace( /\n/g, ', ' ).replace( /([,;])/g, '\\$1' ),
				'END:VEVENT',
				'END:VCALENDAR',
			];
			return 'data:text/calendar;charset=utf-8,' + encodeURIComponent( lines.join( '\r\n' ) );
		},

		panel_done: function () {
			var t = this.t;
			var result = this.state.result;
			var pending = 'pending' === result.status;
			var email = this.state.form.email;

			return (
				'<div class="' + P + 'done">' +
				'<div class="' + P + 'check' + ( pending ? ' is-pending' : '' ) + '" aria-hidden="true"><svg viewBox="0 0 52 52"><circle cx="26" cy="26" r="24"/><path d="M15 27l7 7 15-16"/></svg></div>' +
				'<h3 class="' + P + 'title" tabindex="-1">' + esc( pending ? t.requestTitle : t.doneTitle ) + '</h3>' +
				'<p class="' + P + 'lead">' + esc( format( pending ? t.requestText : t.doneText, email ) ) + '</p>' +
				this.details( result ) +
				'<div class="' + P + 'actions">' +
				( pending ? '' : '<a class="' + P + 'button is-primary" href="' + this.ics( result ) + '" download="appointment.ics">' + esc( t.addToCalendar ) + '</a>' ) +
				'<button type="button" class="' + P + 'button is-secondary" data-action="' + ( this.popup ? 'close' : 'restart' ) + '">' + esc( this.popup ? t.close : t.bookAnother ) + '</button>' +
				'</div></div>'
			);
		},

		panel_manage: function () {
			var t = this.t;
			var result = this.state.result;

			if ( ! result ) {
				return (
					'<h3 class="' + P + 'title" tabindex="-1">' + esc( t.manageTitle ) + '</h3>' +
					( this.state.error ? '<p class="' + P + 'error" role="alert">' + esc( this.state.error ) + '</p>' : this.skeleton() )
				);
			}

			var html =
				'<div class="' + P + 'header"><h3 class="' + P + 'title" tabindex="-1">' + esc( t.manageTitle ) + '</h3>' +
				'<span class="' + P + 'status is-' + esc( result.status ) + '">' + esc( result.status_label ) + '</span></div>' +
				( this.state.error ? '<p class="' + P + 'error" role="alert">' + esc( this.state.error ) + '</p>' : '' ) +
				this.details( result );

			var payment = result.payment;
			if ( payment && payment.note ) {
				html += '<p class="' + P + 'pay-note is-' + esc( payment.status ) + '">' + esc( payment.note ) + '</p>';
			}
			if ( payment && payment.checkout_url ) {
				html += '<div class="' + P + 'actions"><a class="' + P + 'button is-primary" href="' + esc( payment.checkout_url ) + '">' + esc( payment.pay_now ) + '</a></div>';
			}

			if ( result.can_cancel ) {
				html +=
					'<div class="' + P + 'cancel">' +
					'<button type="button" class="' + P + 'button is-secondary" data-action="cancel-ask">' + esc( t.cancel ) + '</button>' +
					'<div class="' + P + 'cancel-confirm"><p>' + esc( t.cancelSure ) + ( payment && payment.refund_note ? ' ' + esc( payment.refund_note ) : '' ) + ( result.restore_note ? ' ' + esc( result.restore_note ) : '' ) + '</p>' +
					'<button type="button" class="' + P + 'button is-danger" data-action="cancel-confirm">' + esc( t.cancelConfirm ) + '</button> ' +
					'<button type="button" class="' + P + 'button is-secondary" data-action="cancel-keep">' + esc( t.keep ) + '</button></div>' +
					'</div>';
			} else if ( 'cancelled' === result.status ) {
				html += '<p class="' + P + 'lead">' + esc( t.cancelled ) + '</p>';
			} else if ( 'confirmed' === result.status || 'pending' === result.status ) {
				html += '<p class="' + P + 'muted">' + esc( t.cannotCancel ) + '</p>';
			}

			return html + '<div class="' + P + 'actions"><button type="button" class="' + P + 'button is-secondary" data-action="restart">' + esc( t.bookAnother ) + '</button></div>';
		},
	};

	function init() {
		document.querySelectorAll( '[data-chairit-booking]' ).forEach( function ( root ) {
			if ( ! root.classList.contains( 'is-ready' ) ) {
				root.chairitBooking = new Booking( root );
			}
		} );
	}

	// Een link naar #chairit-booking (bijv. een menu-item) of .chairit-open-booking opent de pop-up.
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest && event.target.closest( 'a[href$="#chairit-booking"], .chairit-open-booking' );
		var popup = link ? document.querySelector( '.chairit-booking.is-popup' ) : null;
		if ( popup && popup.chairitBooking ) {
			event.preventDefault();
			popup.chairitBooking.open( link );
		}
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();

/* ChairIt - teamagenda (website en beheer). Zonder bibliotheken of build-stap.
 *
 * Dagweergave: een kolom per behandelaar. Weekweergave: een kolom per dag voor één behandelaar.
 * Klik op een leeg vak: afspraak inplannen. Slepen (muis): verplaatsen naar een andere tijd of collega;
 * de onderrand slepen: duur aanpassen. Klik op een afspraak: details, wijzigen, status.
 * Alle wijzigingen via de REST-API chairit/v1/agenda (alleen voor medewerkers).
 */
( function () {
	'use strict';

	var P = 'chairit-agenda__';
	var PPM = 1.6; // Pixels per minuut.
	var SNAP = 5; // Slepen in stappen van 5 minuten.
	var REFRESH = 60000;
	var STORE = 'chairit-agenda';

	// ==== Hulpfuncties ====

	function esc( value ) {
		return String( null === value || undefined === value ? '' : value )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	// "%s" of "%1$s", "%2$s" … invullen.
	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( text ).replace( /%(?:(\d+)\$)?s/g, function ( match, n ) {
			var value = n ? args[ parseInt( n, 10 ) - 1 ] : args[ i++ ];
			return undefined === value ? '' : value;
		} );
	}

	function minutes( time ) {
		var parts = String( time ).split( ':' );
		return parseInt( parts[ 0 ], 10 ) * 60 + parseInt( parts[ 1 ], 10 );
	}

	function hm( total ) {
		total = Math.max( 0, Math.min( 24 * 60 - 1, Math.round( total ) ) );
		var h = Math.floor( total / 60 );
		var m = total % 60;
		return ( h < 10 ? '0' : '' ) + h + ':' + ( m < 10 ? '0' : '' ) + m;
	}

	function addDays( date, days ) {
		var parts = date.split( '-' ).map( Number );
		var d = new Date( Date.UTC( parts[ 0 ], parts[ 1 ] - 1, parts[ 2 ] + days ) );
		return d.toISOString().slice( 0, 10 );
	}

	function weekday( date ) {
		var parts = date.split( '-' ).map( Number );
		return new Date( Date.UTC( parts[ 0 ], parts[ 1 ] - 1, parts[ 2 ] ) ).getUTCDay();
	}

	function snap( value, step ) {
		return Math.round( value / step ) * step;
	}

	function byId( list, id ) {
		for ( var i = 0; i < list.length; i++ ) {
			if ( list[ i ].id === id ) {
				return list[ i ];
			}
		}
		return null;
	}

	function loadStore() {
		try {
			var saved = JSON.parse( window.localStorage.getItem( STORE ) || 'null' );
			return saved && 'object' === typeof saved ? saved : {};
		} catch ( e ) {
			return {};
		}
	}

	function saveStore( value ) {
		try {
			window.localStorage.setItem( STORE, JSON.stringify( value ) );
		} catch ( e ) {}
	}

	// Rondje met foto, of met de initialen in de kleur van de behandelaar.
	function avatar( member ) {
		if ( member.photo ) {
			return '<span class="' + P + 'avatar has-photo" aria-hidden="true"><img src="' + esc( member.photo ) + '" alt=""></span>';
		}
		return '<span class="' + P + 'avatar" style="--chairit-staff:' + esc( member.color ) + '" aria-hidden="true">' + esc( member.initials ) + '</span>';
	}

	// Delen van een item waarin de behandelaar bezig is: alles min de inwerktijd (minuten na het begin).
	function activeParts( item ) {
		var parts = [];
		var cursor = item.s;
		( item.gaps || [] ).forEach( function ( gap ) {
			var start = item.s + gap[ 0 ];
			var end = Math.min( item.e, item.s + gap[ 1 ] );
			if ( end <= start ) {
				return;
			}
			if ( start > cursor ) {
				parts.push( [ cursor, start ] );
			}
			cursor = Math.max( cursor, end );
		} );
		if ( cursor < item.e ) {
			parts.push( [ cursor, item.e ] );
		}
		return parts;
	}

	function partsOverlap( a, b ) {
		return a.some( function ( x ) {
			return b.some( function ( y ) {
				return x[ 0 ] < y[ 1 ] && y[ 0 ] < x[ 1 ];
			} );
		} );
	}

	// Overlappende items naast elkaar: per item lane en lanes. Een afspraak in de inwerktijd van een
	// andere overlapt niet (de behandelaar is dan vrij): die komt eroverheen (inGap).
	function lanes( items ) {
		var sorted = items.slice().sort( function ( a, b ) {
			return a.s - b.s || b.e - a.e;
		} );
		var taken = [];
		sorted.forEach( function ( item ) {
			item.parts = activeParts( item );
			var lane = 0;
			while ( taken[ lane ] && partsOverlap( taken[ lane ], item.parts ) ) {
				lane++;
			}
			taken[ lane ] = ( taken[ lane ] || [] ).concat( item.parts );
			item.lane = lane;
		} );

		// Groepen van items die (via elkaar) overlappen delen de breedte.
		var group = sorted.map( function ( item, index ) {
			return index;
		} );
		function root( i ) {
			while ( group[ i ] !== i ) {
				i = group[ i ];
			}
			return i;
		}
		sorted.forEach( function ( a, i ) {
			sorted.forEach( function ( b, j ) {
				if ( j <= i ) {
					return;
				}
				if ( partsOverlap( a.parts, b.parts ) ) {
					group[ root( j ) ] = root( i );
				} else if ( a.s < b.e && b.s < a.e && 'appointment' === b.kind ) {
					b.inGap = true;
				}
			} );
		} );
		var count = {};
		sorted.forEach( function ( item, i ) {
			var r = root( i );
			count[ r ] = Math.max( count[ r ] || 0, item.lane + 1 );
		} );
		sorted.forEach( function ( item, i ) {
			item.lanes = count[ root( i ) ];
		} );
		return sorted;
	}

	// ==== App ====

	function Agenda( root, data ) {
		var saved = loadStore();
		this.root = root;
		this.data = data;
		this.t = data.texts;
		this.state = {
			date: data.today,
			view: 'week' === saved.view ? 'week' : 'day',
			location: byId( data.locations, saved.location ) ? saved.location : data.location,
			weekStaff: saved.weekStaff || data.own || 0,
			showAll: !! saved.showAll,
		};
		this.range = null;
		this.dialog = null;
		this.drag = null;
		this.suppressClick = false;
		this.scrolled = false;
		this.timeFormat = new Intl.DateTimeFormat( data.locale, { hour: 'numeric', minute: '2-digit', hour12: !! data.hour12, timeZone: 'UTC' } );

		root.classList.add( 'is-ready' );
		root.innerHTML =
			'<div class="' + P + 'toolbar"></div>' +
			'<div class="' + P + 'scroll" tabindex="-1"><div class="' + P + 'board"></div></div>' +
			'<p class="' + P + 'hint">' + esc( this.t.emptyHint + ' ' + this.t.dragHint ) + '</p>' +
			'<div class="' + P + 'toast" role="status" aria-live="polite"></div>';
		this.toolbar = root.querySelector( '.' + P + 'toolbar' );
		this.scroll = root.querySelector( '.' + P + 'scroll' );
		this.board = root.querySelector( '.' + P + 'board' );
		this.toastEl = root.querySelector( '.' + P + 'toast' );

		this.bind();
		this.load();

		var self = this;
		window.setInterval( function () {
			if ( ! self.dialog && ! self.drag && ! self.menu && ! document.hidden ) {
				self.load( true );
			}
		}, REFRESH );
	}

	Agenda.prototype.persist = function () {
		saveStore( {
			view: this.state.view,
			location: this.state.location,
			weekStaff: this.state.weekStaff,
			showAll: this.state.showAll,
		} );
	};

	Agenda.prototype.time = function ( value ) {
		var m = 'number' === typeof value ? value : minutes( value );
		return this.timeFormat.format( new Date( Date.UTC( 2000, 0, 1, Math.floor( m / 60 ), m % 60 ) ) );
	};

	Agenda.prototype.dateLabel = function ( date, options ) {
		var parts = date.split( '-' ).map( Number );
		return new Intl.DateTimeFormat( this.data.locale, Object.assign( { timeZone: 'UTC' }, options ) ).format( new Date( Date.UTC( parts[ 0 ], parts[ 1 ] - 1, parts[ 2 ], 12 ) ) );
	};

	// ==== REST ====

	Agenda.prototype.url = function ( path, query ) {
		var base = this.data.rest;
		var params = [];
		Object.keys( query || {} ).forEach( function ( key ) {
			params.push( encodeURIComponent( key ) + '=' + encodeURIComponent( query[ key ] ) );
		} );
		var q = params.join( '&' );
		// Zonder mooie permalinks is de basis ?rest_route=/chairit/v1/agenda.
		return base + path + ( q ? ( base.indexOf( '?' ) > -1 ? '&' : '?' ) + q : '' );
	};

	Agenda.prototype.api = function ( method, path, body, query ) {
		var t = this.t;
		return window
			.fetch( this.url( path, query ), {
				method: method,
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': this.data.nonce, 'Content-Type': 'application/json', Accept: 'application/json' },
				body: body ? JSON.stringify( body ) : undefined,
			} )
			.then( function ( response ) {
				return response
					.json()
					.catch( function () {
						return {};
					} )
					.then( function ( json ) {
						if ( response.ok ) {
							return json;
						}
						var error = new Error( json && json.message ? json.message : t.error );
						error.code = json && json.code;
						error.status = response.status;
						error.data = json && json.data;
						if ( 'rest_cookie_invalid_nonce' === error.code || 401 === response.status ) {
							error.message = t.sessionExpired;
						}
						throw error;
					} );
			} );
	};

	Agenda.prototype.load = function ( quiet ) {
		var self = this;
		var state = this.state;
		if ( ! state.location ) {
			this.board.innerHTML = '<p class="' + P + 'empty">' + esc( this.t.noStaff ) + '</p>';
			return;
		}
		var from = state.date;
		var days = 'week' === state.view ? 7 : 1;
		if ( 'week' === state.view ) {
			from = addDays( from, -( ( weekday( from ) - this.data.weekStart + 7 ) % 7 ) );
		}
		if ( ! quiet ) {
			this.root.classList.add( 'is-loading' );
		}
		var request = Promise.resolve( from );

		return request
			.then( function ( start ) {
				return self.api( 'GET', '', null, { location: state.location, from: start, days: days } );
			} )
			.then( function ( range ) {
				self.range = range;
				self.root.classList.remove( 'is-loading' );
				if ( ! self.drag ) {
					self.render();
				}
			} )
			.catch( function ( error ) {
				self.root.classList.remove( 'is-loading' );
				self.toast( error.message, true );
			} );
	};

	// ==== Weergave ====

	Agenda.prototype.render = function () {
		this.renderToolbar();
		this.renderBoard();
	};

	Agenda.prototype.locationStaff = function () {
		var location = this.state.location;
		return this.data.staff.filter( function ( member ) {
			return member.locations.indexOf( location ) > -1;
		} );
	};

	Agenda.prototype.renderToolbar = function () {
		var t = this.t;
		var state = this.state;
		var range = this.range;
		var title = '';
		if ( range && range.days.length ) {
			title = 'week' === state.view
				? this.dateLabel( range.days[ 0 ].date, { day: 'numeric', month: 'short' } ) + ' – ' + this.dateLabel( range.days[ range.days.length - 1 ].date, { day: 'numeric', month: 'short', year: 'numeric' } )
				: this.dateLabel( range.days[ 0 ].date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } );
		}

		var html = '<div class="' + P + 'nav">' +
			'<button type="button" class="' + P + 'button" data-action="today">' + esc( t.today ) + '</button>' +
			'<button type="button" class="' + P + 'icon-button" data-action="prev" aria-label="' + esc( t.previous ) + '">‹</button>' +
			'<button type="button" class="' + P + 'icon-button" data-action="next" aria-label="' + esc( t.next ) + '">›</button>' +
			'<label class="' + P + 'title"><span>' + esc( title ) + '</span><input type="date" class="' + P + 'date-input" value="' + esc( state.date || '' ) + '" aria-label="' + esc( t.chooseDate ) + '"></label>' +
			'</div><div class="' + P + 'filters">' +
			'<div class="' + P + 'segmented" role="group">' +
			'<button type="button" data-view="day" aria-pressed="' + ( 'day' === state.view ) + '">' + esc( t.day ) + '</button>' +
			'<button type="button" data-view="week" aria-pressed="' + ( 'week' === state.view ) + '">' + esc( t.week ) + '</button></div>';

		if ( this.data.locations.length > 1 ) {
			html += '<label class="' + P + 'select"><span class="screen-reader-text">' + esc( t.location ) + '</span><select data-filter="location">' +
				this.data.locations.map( function ( location ) {
					return '<option value="' + location.id + '"' + ( location.id === state.location ? ' selected' : '' ) + '>' + esc( location.name ) + '</option>';
				} ).join( '' ) + '</select></label>';
		}

		if ( 'week' === state.view ) {
			var staff = this.locationStaff();
			html += '<label class="' + P + 'select"><span class="screen-reader-text">' + esc( t.staffMember ) + '</span><select data-filter="staff">' +
				staff.map( function ( member ) {
					return '<option value="' + member.id + '"' + ( member.id === state.weekStaff ? ' selected' : '' ) + '>' + esc( member.name ) + '</option>';
				} ).join( '' ) + '</select></label>';
		} else {
			html += '<label class="' + P + 'check"><input type="checkbox" data-filter="all"' + ( state.showAll ? ' checked' : '' ) + '> ' + esc( t.showAll ) + '</label>';
		}

		html += '</div><div class="' + P + 'actions">' +
			'<button type="button" class="' + P + 'button" data-action="block">' + esc( t.blockTime ) + '</button>' +
			'<button type="button" class="' + P + 'button is-primary" data-action="new">+ ' + esc( t.newAppointment ) + '</button></div>';

		this.toolbar.innerHTML = html;
	};

	// Kolommen: dag = per behandelaar, week = per dag voor één behandelaar.
	Agenda.prototype.columns = function () {
		var range = this.range;
		var state = this.state;
		var self = this;
		var columns = [];

		// Notitie in de kop: afwezig, hele dag geblokkeerd, of vrij.
		function note( info, blocks ) {
			var whole = blocks.filter( function ( b ) {
				return b.all_day;
			} )[ 0 ];
			var text = info.absence || ( whole ? whole.title || self.t.blocked : '' ) || ( info.working.length ? '' : self.t.off );
			return text ? '<span class="' + P + 'head-note">' + esc( text ) + '</span>' : '';
		}

		function items( date, staffId ) {
			return {
				appointments: range.appointments.filter( function ( a ) {
					return a.date === date && a.staff_id === staffId;
				} ),
				blocks: range.blocks.filter( function ( b ) {
					return b.date <= date && date <= b.end_date && ( b.staff_id === staffId || 0 === b.staff_id );
				} ),
			};
		}

		if ( 'week' === state.view ) {
			var member = byId( range.staff, state.weekStaff ) || range.staff[ 0 ];
			if ( ! member ) {
				return [];
			}
			state.weekStaff = member.id;
			range.days.forEach( function ( day ) {
				var info = day.staff[ member.id ] || { working: [], absence: '', elsewhere: [] };
				var own = items( day.date, member.id );
				columns.push( {
					date: day.date,
					staff: member,
					info: info,
					appointments: own.appointments,
					blocks: own.blocks,
					open: day.open,
					head: '<span class="' + P + 'head-day' + ( day.date === range.today ? ' is-today' : '' ) + '"><strong>' + esc( self.dateLabel( day.date, { weekday: 'short' } ) ) + '</strong> <span>' + esc( self.dateLabel( day.date, { day: 'numeric', month: 'short' } ) ) + '</span></span>' +
						note( info, own.blocks ),
				} );
			} );
			return columns;
		}

		var day = range.days[ 0 ];
		range.staff.forEach( function ( member ) {
			var info = day.staff[ member.id ] || { working: [], absence: '', elsewhere: [] };
			var own = items( day.date, member.id );
			var personal = own.blocks.filter( function ( b ) {
				return 0 !== b.staff_id;
			} );
			var visible = state.showAll || info.working.length || own.appointments.length || personal.length || member.id === self.data.own;
			columns.push( {
				date: day.date,
				staff: member,
				info: info,
				appointments: own.appointments,
				blocks: own.blocks,
				open: day.open,
				visible: visible,
				head: avatar( member ) + '<span class="' + P + 'head-name"><strong>' + esc( member.name ) + '</strong>' +
					( member.id === self.data.own ? ' <span class="' + P + 'you">' + esc( self.t.you ) + '</span>' : '' ) +
					note( info, own.blocks ) +
					'</span>',
			} );
		} );
		var shown = columns.filter( function ( c ) {
			return c.visible;
		} );
		this.nobody = ! shown.length && columns.length;
		return shown.length ? shown : columns;
	};

	// Begin en eind van de tijdas: openingstijden, werktijden en afspraken, op hele uren.
	Agenda.prototype.hours = function ( columns ) {
		var start = Infinity;
		var end = -Infinity;
		function take( ranges ) {
			( ranges || [] ).forEach( function ( r ) {
				start = Math.min( start, minutes( r[ 0 ] ) );
				end = Math.max( end, minutes( r[ 1 ] ) );
			} );
		}
		columns.forEach( function ( c ) {
			take( c.open );
			take( c.info.working );
			take( c.appointments.map( function ( a ) {
				return [ a.start, a.end ];
			} ) );
			take( c.blocks.filter( function ( b ) {
				return ! b.all_day;
			} ).map( function ( b ) {
				return [ b.start, b.end ];
			} ) );
		} );
		if ( ! isFinite( start ) ) {
			start = 9 * 60;
			end = 18 * 60;
		}
		start = Math.max( 0, Math.floor( start / 60 ) * 60 );
		end = Math.min( 24 * 60, Math.ceil( end / 60 ) * 60 );
		if ( end - start < 4 * 60 ) {
			end = Math.min( 24 * 60, start + 4 * 60 );
		}
		return { start: start, end: end };
	};

	Agenda.prototype.renderBoard = function () {
		var self = this;
		var t = this.t;
		var range = this.range;
		if ( ! range ) {
			return;
		}
		if ( ! range.staff.length ) {
			this.board.innerHTML = '<p class="' + P + 'empty">' + esc( t.noStaff ) + '</p>';
			return;
		}

		var columns = this.columns();
		var hours = this.hours( columns );
		this.hoursRange = hours;
		this.columnsData = columns;
		var height = ( hours.end - hours.start ) * PPM;

		var html = '<div class="' + P + 'grid" style="--chairit-cols:' + columns.length + ';--chairit-hour:' + 60 * PPM + 'px">';
		html += '<div class="' + P + 'corner"></div>';
		columns.forEach( function ( c ) {
			html += '<div class="' + P + 'head">' + c.head + '</div>';
		} );

		html += '<div class="' + P + 'times" style="height:' + height + 'px">';
		for ( var m = hours.start; m < hours.end; m += 60 ) {
			html += '<span style="top:' + ( m - hours.start ) * PPM + 'px">' + esc( self.time( m ) ) + '</span>';
		}
		html += '</div>';

		columns.forEach( function ( c, index ) {
			html += '<div class="' + P + 'col" data-index="' + index + '" style="height:' + height + 'px">';
			html += self.renderOff( c, hours );
			c.info.elsewhere.forEach( function ( r ) {
				html += '<div class="' + P + 'elsewhere" style="' + self.position( r[ 0 ], r[ 1 ], hours ) + '"><span>' + esc( t.elsewhere ) + '</span></div>';
			} );

			// Hele dagen: over de volle hoogte, achter de afspraken.
			c.blocks.filter( function ( b ) {
				return b.all_day;
			} ).forEach( function ( b ) {
				html += '<button type="button" class="' + P + 'block is-all-day" data-block="' + b.id + '">' +
					'<strong>' + esc( b.title || t.blocked ) + '</strong>' +
					'<span>' + esc( t.wholeDay + ( b.end_date !== b.date ? ' · ' + self.dateLabel( b.date, { day: 'numeric', month: 'short' } ) + ' – ' + self.dateLabel( b.end_date, { day: 'numeric', month: 'short' } ) : '' ) ) + '</span>' +
					( 0 === b.staff_id ? '<span>' + esc( t.everyone ) + '</span>' : '' ) + '</button>';
			} );

			var items = c.blocks.filter( function ( b ) {
				return ! b.all_day;
			} ).map( function ( b ) {
				return { kind: 'block', item: b, s: minutes( b.start ), e: minutes( b.end ) };
			} ).concat( c.appointments.map( function ( a ) {
				return { kind: 'appointment', item: a, s: minutes( a.start ), e: minutes( a.end ), gaps: a.processing || [] };
			} ) );
			if ( c.info.break ) {
				items.push( { kind: 'break', item: c.info.break, s: minutes( c.info.break.start ), e: minutes( c.info.break.end ) } );
			}

			lanes( items ).forEach( function ( entry ) {
				var style = self.position( entry.s, entry.e, hours ) + ';--chairit-lane:' + entry.lane + ';--chairit-lanes:' + entry.lanes;
				if ( 'break' === entry.kind ) {
					html += '<button type="button" class="' + P + 'break' + ( entry.item.moved ? ' is-moved' : '' ) + '" data-break="' + index + '" style="' + style + '" title="' + esc( t.breakHint ) + '">' +
						'<span class="' + P + 'card-time">' + esc( self.time( entry.item.start ) + ' – ' + self.time( entry.item.end ) ) + '</span>' +
						'<strong>' + esc( t.breakLabel ) + '</strong>' +
						( entry.item.moved ? '<span class="' + P + 'break-moved">' + esc( t.breakMoved ) + '</span>' : '' ) +
						'<span class="' + P + 'resize" aria-hidden="true"></span></button>';
					return;
				}
				if ( 'block' === entry.kind ) {
					html += '<button type="button" class="' + P + 'block" data-block="' + entry.item.id + '" style="' + style + '">' +
						'<span class="' + P + 'card-time">' + esc( self.time( entry.item.start ) + ' – ' + self.time( entry.item.end ) ) + '</span>' +
						'<strong>' + esc( entry.item.title || t.blocked ) + '</strong>' +
						( 0 === entry.item.staff_id ? '<span>' + esc( t.everyone ) + '</span>' : '' ) + '</button>';
					return;
				}
				var a = entry.item;
				var short = entry.e - entry.s < 30;
				// Inwerktijd: gestreept, klikbaar om iemand anders in te plannen.
				var gaps = ( a.processing || [] ).map( function ( gap ) {
					return '<span class="' + P + 'processing" style="top:' + gap[ 0 ] * PPM + 'px;height:' + ( gap[ 1 ] - gap[ 0 ] ) * PPM + 'px" data-gap="' + ( entry.s + gap[ 0 ] ) + '" title="' + esc( t.processingHint ) + '"><span>' + esc( t.processing ) + '</span></span>';
				} ).join( '' );
				html += '<button type="button" class="' + P + 'card is-' + esc( a.status ) + ( short ? ' is-short' : '' ) + ( a.editable ? ' is-editable' : '' ) + ( entry.inGap ? ' is-in-gap' : '' ) + ( gaps ? ' has-processing' : '' ) + '" data-appointment="' + a.id + '" style="' + style + ';--chairit-staff:' + esc( c.staff.color ) + '">' + gaps +
					'<span class="' + P + 'card-time">' + esc( self.time( a.start ) ) + ( short ? '' : ' – ' + esc( self.time( a.end ) ) ) + '</span>' +
					'<strong class="' + P + 'card-name">' + esc( a.name ) + ( a.no_shows ? ' <span class="' + P + 'flag">' + a.no_shows + '×</span>' : '' ) + '</strong>' +
					'<span class="' + P + 'card-service">' + esc( a.service ) + '</span>' +
					( 'confirmed' !== a.status ? '<span class="' + P + 'card-status">' + esc( a.status_label ) + '</span>' : '' ) +
					( a.editable ? '<span class="' + P + 'resize" aria-hidden="true"></span>' : '' ) + '</button>';
			} );

			if ( c.date === range.today ) {
				var now = minutes( range.now );
				if ( now >= hours.start && now <= hours.end ) {
					html += '<div class="' + P + 'now" style="top:' + ( now - hours.start ) * PPM + 'px"></div>';
				}
			}
			html += '<div class="' + P + 'slot" aria-hidden="true"></div></div>';
		} );
		html += '</div>';

		if ( this.nobody ) {
			html = '<p class="' + P + 'notice">' + esc( t.nobodyWorking ) + '</p>' + html;
		}
		this.board.innerHTML = html;

		// Eerste keer: naar het huidige uur scrollen (of het begin van de dag).
		if ( ! this.scrolled ) {
			this.scrolled = true;
			var target = range.days[ 0 ].date === range.today ? minutes( range.now ) - 60 : hours.start;
			this.scroll.scrollTop = Math.max( 0, ( target - hours.start ) * PPM );
		}
	};

	Agenda.prototype.position = function ( start, end, hours ) {
		var s = 'number' === typeof start ? start : minutes( start );
		var e = 'number' === typeof end ? end : minutes( end );
		s = Math.max( s, hours.start );
		e = Math.min( e, hours.end );
		return 'top:' + ( s - hours.start ) * PPM + 'px;height:' + Math.max( 14, ( e - s ) * PPM - 2 ) + 'px';
	};

	// Grijs: buiten de werktijden (rooster ∩ openingstijden).
	Agenda.prototype.renderOff = function ( column, hours ) {
		var html = '';
		var cursor = hours.start;
		var self = this;
		column.info.working
			.map( function ( r ) {
				return [ minutes( r[ 0 ] ), minutes( r[ 1 ] ) ];
			} )
			.sort( function ( a, b ) {
				return a[ 0 ] - b[ 0 ];
			} )
			.forEach( function ( r ) {
				if ( r[ 0 ] > cursor ) {
					html += '<div class="' + P + 'off" style="' + self.position( cursor, r[ 0 ], hours ) + '"></div>';
				}
				cursor = Math.max( cursor, r[ 1 ] );
			} );
		if ( cursor < hours.end ) {
			html += '<div class="' + P + 'off" style="' + self.position( cursor, hours.end, hours ) + '"></div>';
		}
		return html;
	};

	// ==== Interactie ====

	Agenda.prototype.bind = function () {
		var self = this;
		var state = this.state;

		this.toolbar.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( 'button' );
			if ( ! button ) {
				return;
			}
			var step = 'week' === state.view ? 7 : 1;
			switch ( button.getAttribute( 'data-action' ) ) {
				case 'today':
					state.date = self.range ? self.range.today : null;
					self.scrolled = false;
					break;
				case 'prev':
					state.date = addDays( state.date, -step );
					break;
				case 'next':
					state.date = addDays( state.date, step );
					break;
				case 'new':
					self.openAppointment( null, { date: state.date, staff: 'week' === state.view ? state.weekStaff : self.data.own } );
					return;
				case 'block':
					self.openBlock( null, { date: state.date, staff: 'week' === state.view ? state.weekStaff : self.data.own } );
					return;
				default:
					if ( button.hasAttribute( 'data-view' ) ) {
						state.view = button.getAttribute( 'data-view' );
						self.persist();
						break;
					}
					return;
			}
			self.load();
		} );

		this.toolbar.addEventListener( 'change', function ( e ) {
			var filter = e.target.getAttribute( 'data-filter' );
			if ( e.target.classList.contains( P + 'date-input' ) && e.target.value ) {
				state.date = e.target.value;
			} else if ( 'location' === filter ) {
				state.location = parseInt( e.target.value, 10 );
			} else if ( 'staff' === filter ) {
				state.weekStaff = parseInt( e.target.value, 10 );
				self.persist();
				self.renderBoard();
				return;
			} else if ( 'all' === filter ) {
				state.showAll = e.target.checked;
				self.persist();
				self.renderBoard();
				return;
			} else {
				return;
			}
			self.persist();
			self.load();
		} );

		// Klikken: afspraak of blokkade openen, of een leeg vak voor een nieuwe afspraak.
		this.board.addEventListener( 'click', function ( e ) {
			if ( self.suppressClick ) {
				self.suppressClick = false;
				return;
			}
			var pause = e.target.closest( '[data-break]' );
			if ( pause ) {
				self.openBreak( self.columnsData[ parseInt( pause.getAttribute( 'data-break' ), 10 ) ] );
				return;
			}
			var card = e.target.closest( '[data-appointment]' );
			if ( card && ! e.target.closest( '[data-gap]' ) ) {
				self.openAppointment( byId( self.range.appointments, parseInt( card.getAttribute( 'data-appointment' ), 10 ) ) );
				return;
			}
			var block = e.target.closest( '[data-block]' );
			if ( block ) {
				self.openBlock( byId( self.range.blocks, parseInt( block.getAttribute( 'data-block' ), 10 ) ) );
				return;
			}
			var col = e.target.closest( '.' + P + 'col' );
			if ( col ) {
				var spot = self.spot( col, e.clientY, self.data.interval );
				self.slotMenu( e.clientX, e.clientY, { date: spot.column.date, staff: spot.column.staff.id, time: hm( spot.minute ) }, spot.column.staff );
			}
		} );

		// Voorproef van het vak onder de muis.
		this.board.addEventListener( 'mousemove', function ( e ) {
			var col = e.target.closest( '.' + P + 'col' );
			var empty = ! e.target.closest( '[data-appointment],[data-block],[data-break]' ) || !! e.target.closest( '[data-gap]' );
			var slot = col && empty && ! self.drag ? col.querySelector( '.' + P + 'slot' ) : null;
			Array.prototype.forEach.call( self.board.querySelectorAll( '.' + P + 'slot.is-visible' ), function ( other ) {
				if ( other !== slot ) {
					other.classList.remove( 'is-visible' );
				}
			} );
			if ( ! slot ) {
				return;
			}
			var spot = self.spot( col, e.clientY, self.data.interval );
			slot.style.top = ( spot.minute - self.hoursRange.start ) * PPM + 'px';
			slot.style.height = self.data.interval * PPM + 'px';
			slot.textContent = '+ ' + self.time( spot.minute );
			slot.classList.add( 'is-visible' );
		} );
		this.board.addEventListener( 'mouseleave', function () {
			Array.prototype.forEach.call( self.board.querySelectorAll( '.' + P + 'slot.is-visible' ), function ( slot ) {
				slot.classList.remove( 'is-visible' );
			} );
		} );

		this.bindDrag();
	};

	// Kolom en minuut onder de muis.
	Agenda.prototype.spot = function ( col, clientY, step ) {
		var rect = col.getBoundingClientRect();
		var minute = this.hoursRange.start + ( clientY - rect.top ) / PPM;
		minute = Math.floor( minute / step ) * step;
		minute = Math.max( this.hoursRange.start, Math.min( this.hoursRange.end - step, minute ) );
		return { column: this.columnsData[ parseInt( col.getAttribute( 'data-index' ), 10 ) ], minute: minute };
	};

	// Keuzemenu bij een leeg vak: afspraak inplannen of de tijd blokkeren.
	Agenda.prototype.slotMenu = function ( x, y, preset, member ) {
		var self = this;
		var t = this.t;
		this.closeMenu();

		var menu = document.createElement( 'div' );
		menu.className = P + 'menu';
		menu.setAttribute( 'role', 'menu' );
		menu.setAttribute( 'aria-label', this.time( preset.time ) + ' · ' + member.name );
		menu.innerHTML = '<p class="' + P + 'menu-title">' + esc( this.dateLabel( preset.date, { weekday: 'short', day: 'numeric', month: 'short' } ) + ' · ' + this.time( preset.time ) + ' · ' + member.name ) + '</p>' +
			'<button type="button" role="menuitem" data-menu="appointment"><span aria-hidden="true">+</span>' + esc( t.newAppointment ) + '</button>' +
			'<button type="button" role="menuitem" data-menu="block"><span aria-hidden="true">⊘</span>' + esc( t.blockTime ) + '</button>' +
			'<button type="button" role="menuitem" data-menu="break"><span aria-hidden="true">Ⅱ</span>' + esc( t.breakHere ) + '</button>';
		this.root.appendChild( menu );

		// Naast de muis, maar binnen het scherm.
		var rect = menu.getBoundingClientRect();
		menu.style.left = Math.max( 8, Math.min( x + 4, window.innerWidth - rect.width - 8 ) ) + 'px';
		menu.style.top = Math.max( 8, Math.min( y + 4, window.innerHeight - rect.height - 8 ) ) + 'px';

		menu.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( '[data-menu]' );
			if ( ! button ) {
				return;
			}
			self.closeMenu();
			if ( 'break' === button.getAttribute( 'data-menu' ) ) {
				// Zelfde lengte als de pauze van die dag (of een halfuur).
				var column = self.columnsData.filter( function ( c ) {
					return c.date === preset.date && c.staff.id === preset.staff;
				} )[ 0 ];
				var current = column && column.info.break;
				var length = current ? minutes( current.end ) - minutes( current.start ) : 30;
				self.saveBreak( column, { action: 'move', start: preset.time, end: hm( minutes( preset.time ) + length ) } );
			} else if ( 'block' === button.getAttribute( 'data-menu' ) ) {
				self.openBlock( null, preset );
			} else {
				self.openAppointment( null, preset );
			}
		} );
		menu.addEventListener( 'keydown', function ( e ) {
			var items = Array.prototype.slice.call( menu.querySelectorAll( 'button' ) );
			var index = items.indexOf( document.activeElement );
			if ( 'Escape' === e.key ) {
				e.preventDefault();
				self.closeMenu( true );
			} else if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				items[ ( index + ( 'ArrowDown' === e.key ? 1 : items.length - 1 ) ) % items.length ].focus();
			}
		} );

		// Sluiten bij klikken ernaast of scrollen.
		this.menuClose = function ( e ) {
			if ( ! menu.contains( e.target ) ) {
				self.closeMenu();
			}
		};
		window.setTimeout( function () {
			document.addEventListener( 'mousedown', self.menuClose );
			document.addEventListener( 'touchstart', self.menuClose );
			self.scroll.addEventListener( 'scroll', self.menuClose );
		}, 0 );

		this.menu = { el: menu, previous: document.activeElement };
		menu.querySelector( 'button' ).focus();
	};

	Agenda.prototype.closeMenu = function ( restoreFocus ) {
		if ( ! this.menu ) {
			return;
		}
		var previous = this.menu.previous;
		this.menu.el.remove();
		this.menu = null;
		document.removeEventListener( 'mousedown', this.menuClose );
		document.removeEventListener( 'touchstart', this.menuClose );
		this.scroll.removeEventListener( 'scroll', this.menuClose );
		if ( restoreFocus && previous && previous.focus ) {
			previous.focus();
		}
	};

	// Slepen met de muis of pen (op een touchscreen: wijzigen via het venster).
	Agenda.prototype.bindDrag = function () {
		var self = this;

		this.board.addEventListener( 'pointerdown', function ( e ) {
			var pause = e.target.closest( '.' + P + 'break' );
			if ( pause && 'touch' !== e.pointerType && 0 === e.button ) {
				self.drag = {
					kind: 'break',
					card: pause,
					column: self.columnsData[ parseInt( pause.getAttribute( 'data-break' ), 10 ) ],
					resize: e.target.classList.contains( P + 'resize' ),
					x: e.clientX,
					y: e.clientY,
					offset: e.clientY - pause.getBoundingClientRect().top,
					moved: false,
					target: null,
				};
				pause.setPointerCapture( e.pointerId );
				return;
			}
			var card = e.target.closest( '.' + P + 'card.is-editable' );
			if ( ! card || e.target.closest( '[data-gap]' ) || 'touch' === e.pointerType || 0 !== e.button ) {
				return;
			}
			var appointment = byId( self.range.appointments, parseInt( card.getAttribute( 'data-appointment' ), 10 ) );
			var rect = card.getBoundingClientRect();
			self.drag = {
				card: card,
				appointment: appointment,
				resize: e.target.classList.contains( P + 'resize' ),
				x: e.clientX,
				y: e.clientY,
				offset: e.clientY - rect.top,
				moved: false,
				target: null,
			};
			card.setPointerCapture( e.pointerId );
		} );

		this.board.addEventListener( 'pointermove', function ( e ) {
			var drag = self.drag;
			if ( ! drag ) {
				return;
			}
			if ( ! drag.moved && Math.abs( e.clientX - drag.x ) + Math.abs( e.clientY - drag.y ) < 5 ) {
				return;
			}
			drag.moved = true;
			var a = drag.appointment;
			var hours = self.hoursRange;

			if ( 'break' === drag.kind ) {
				var b = drag.column.info.break;
				var top = drag.card.parentNode.getBoundingClientRect().top;
				var from = minutes( b.start );
				var to;
				if ( drag.resize ) {
					to = hours.start + ( e.clientY - top ) / PPM;
					to = Math.max( from + SNAP, Math.min( hours.end, snap( to, SNAP ) ) );
				} else {
					var length = minutes( b.end ) - from;
					from = hours.start + ( e.clientY - drag.offset - top ) / PPM;
					from = Math.max( hours.start, Math.min( hours.end - length, snap( from, SNAP ) ) );
					to = from + length;
					drag.card.style.top = ( from - hours.start ) * PPM + 'px';
				}
				drag.card.style.height = ( to - from ) * PPM - 2 + 'px';
				drag.card.querySelector( '.' + P + 'card-time' ).textContent = self.time( from ) + ' – ' + self.time( to );
				drag.target = { start: hm( from ), end: hm( to ) };
				return;
			}

			if ( drag.resize ) {
				var col = drag.card.parentNode;
				var end = hours.start + ( e.clientY - col.getBoundingClientRect().top ) / PPM;
				end = Math.max( minutes( a.start ) + SNAP, Math.min( hours.end, snap( end, SNAP ) ) );
				drag.card.style.height = ( end - minutes( a.start ) ) * PPM - 2 + 'px';
				drag.card.querySelector( '.' + P + 'card-time' ).textContent = self.time( a.start ) + ' – ' + self.time( end );
				drag.target = { duration: end - minutes( a.start ) };
				return;
			}

			drag.card.classList.add( 'is-dragging' );
			var under = document.elementsFromPoint( e.clientX, e.clientY ).filter( function ( node ) {
				return node.classList && node.classList.contains( P + 'col' );
			} )[ 0 ];
			if ( ! under ) {
				return;
			}
			var duration = minutes( a.end ) - minutes( a.start );
			var start = hours.start + ( e.clientY - drag.offset - under.getBoundingClientRect().top ) / PPM;
			start = Math.max( hours.start, Math.min( hours.end - duration, snap( start, SNAP ) ) );
			var column = self.columnsData[ parseInt( under.getAttribute( 'data-index' ), 10 ) ];

			var ghost = self.board.querySelector( '.' + P + 'ghost' );
			if ( ! ghost ) {
				ghost = document.createElement( 'div' );
				ghost.className = P + 'ghost';
			}
			if ( ghost.parentNode !== under ) {
				under.appendChild( ghost );
			}
			ghost.style.cssText = self.position( start, start + duration, hours ) + ';--chairit-staff:' + column.staff.color;
			ghost.textContent = self.time( start ) + ' · ' + a.name;
			drag.target = { date: column.date, staff: column.staff, time: hm( start ) };
		} );

		function end() {
			var drag = self.drag;
			if ( ! drag ) {
				return;
			}
			self.drag = null;
			if ( ! drag.moved ) {
				return;
			}
			self.suppressClick = true;
			window.setTimeout( function () {
				self.suppressClick = false;
			}, 0 );

			var a = drag.appointment;
			var target = drag.target;
			if ( ! target ) {
				self.renderBoard();
				return;
			}
			if ( 'break' === drag.kind ) {
				var b = drag.column.info.break;
				if ( target.start === b.start && target.end === b.end ) {
					self.renderBoard();
					return;
				}
				self.saveBreak( drag.column, { action: 'move', start: target.start, end: target.end } );
				return;
			}
			if ( drag.resize ) {
				if ( target.duration === minutes( a.end ) - minutes( a.start ) ) {
					return;
				}
				self.change( a, { duration: target.duration, notify: false } );
				return;
			}
			if ( target.date === a.date && target.time === a.start && target.staff.id === a.staff_id ) {
				self.renderBoard();
				return;
			}
			self.confirmMove( a, target );
		}

		this.board.addEventListener( 'pointerup', end );
		this.board.addEventListener( 'pointercancel', function () {
			self.drag = null;
			self.renderBoard();
		} );
	};

	Agenda.prototype.confirmMove = function ( a, target ) {
		var self = this;
		var t = this.t;
		var when = this.dateLabel( target.date, { weekday: 'short', day: 'numeric', month: 'short' } ) + ' ' + this.time( target.time );
		var body = '<p>' + esc( format( t.moveText, a.name, when, target.staff.name ) ) + '</p>' +
			( a.email ? '<label class="' + P + 'check"><input type="checkbox" name="notify" checked> ' + esc( t.notifyChange ) + '</label>' : '' );

		this.modal( t.moveTitle, body, [ { label: t.move, primary: true, action: 'submit' }, { label: t.cancel, action: 'close' } ], function ( form ) {
			return self.change( a, { date: target.date, time: target.time, staff: target.staff.id, notify: !! ( form.notify && form.notify.checked ) }, true );
		}, function () {
			self.renderBoard();
		} );
	};

	// Wijzigen met afhandeling van waarschuwingen ("toch inplannen?").
	Agenda.prototype.change = function ( a, fields, fromModal ) {
		var self = this;
		return this.api( 'POST', '/appointments/' + a.id, fields )
			.then( function () {
				self.toast( self.t.saved );
				self.closeModal();
				self.load( true );
			} )
			.catch( function ( error ) {
				if ( 'chairit_conflict' === error.code ) {
					return self.conflict( error, function () {
						return self.change( a, Object.assign( {}, fields, { force: true } ), fromModal );
					} );
				}
				self.toast( error.message, true );
				if ( ! fromModal ) {
					self.renderBoard();
				}
				throw error;
			} );
	};

	// Pauze van één dag: andere tijd, vandaag geen pauze, of terug naar de vaste tijd.
	Agenda.prototype.openBreak = function ( column ) {
		var self = this;
		var t = this.t;
		var b = column.info.break;
		var body = '<p>' + esc( column.staff.name + ' · ' + this.dateLabel( column.date, { weekday: 'long', day: 'numeric', month: 'long' } ) ) + '</p>' +
			'<div class="' + P + 'row">' +
			this.field( 'start', t.start, '<input type="time" id="chairit-agenda-start" name="start" step="300" required value="' + esc( b.start ) + '">' ) +
			this.field( 'end', t.end, '<input type="time" id="chairit-agenda-end" name="end" step="300" required value="' + esc( b.end ) + '">' ) + '</div>' +
			'<p class="' + P + 'hint">' + esc( t.breakHint ) + '</p>';
		var buttons = [ { label: t.save, primary: true, action: 'submit' }, { label: t.noBreakToday, action: 'skip' } ];
		if ( b.moved ) {
			buttons.push( { label: t.usualBreak, action: 'reset' } );
		}
		buttons.push( { label: t.cancel, action: 'close' } );

		this.modal( t.breakLabel, body, buttons, function ( f ) {
			if ( ! f.start.value || ! f.end.value ) {
				f.querySelector( '.' + P + 'modal-error' ).textContent = t.required;
				return false;
			}
			return self.saveBreak( column, { action: 'move', start: f.start.value, end: f.end.value }, true );
		}, null, function ( action ) {
			return self.saveBreak( column, { action: action }, true );
		} );
	};

	// Pauze opslaan, met afhandeling van waarschuwingen ("toch verschuiven?").
	Agenda.prototype.saveBreak = function ( column, values, fromModal ) {
		var self = this;
		var body = Object.assign( { location: this.state.location, staff: column.staff.id, date: column.date }, values );
		return this.api( 'POST', '/breaks', body )
			.then( function () {
				self.toast( self.t.saved );
				self.closeModal();
				self.load( true );
			} )
			.catch( function ( error ) {
				if ( 'chairit_conflict' === error.code ) {
					return self.conflict( error, function () {
						return self.saveBreak( column, Object.assign( {}, values, { force: true } ), fromModal );
					} );
				}
				self.toast( error.message, true );
				if ( ! fromModal ) {
					self.renderBoard();
					return;
				}
				throw error;
			} );
	};

	Agenda.prototype.conflict = function ( error, retry ) {
		var self = this;
		var list = ( error.data && error.data.conflicts ) || [ error.message ];
		var body = '<ul class="' + P + 'conflicts">' + list.map( function ( item ) {
			return '<li>' + esc( item ) + '</li>';
		} ).join( '' ) + '</ul>';
		this.modal( this.t.conflictTitle, body, [ { label: this.t.planAnyway, primary: true, action: 'submit' }, { label: this.t.cancel, action: 'close' } ], function () {
			return retry();
		}, function () {
			self.load( true );
		} );
	};

	// ==== Vensters ====

	/**
	 * Eenvoudig modaal venster met een formulier.
	 *
	 * @param {string}   title    Titel.
	 * @param {string}   body     HTML van de inhoud.
	 * @param {Array}    buttons  { label, primary, action (submit/close/eigen naam), danger }.
	 * @param {Function} onSubmit Krijgt het formulier; mag een promise teruggeven.
	 * @param {Function} onClose  Na sluiten zonder opslaan.
	 * @param {Function} onAction Voor eigen knoppen (naam, formulier).
	 */
	Agenda.prototype.modal = function ( title, body, buttons, onSubmit, onClose, onAction ) {
		var self = this;
		this.closeModal( true );

		var overlay = document.createElement( 'div' );
		overlay.className = P + 'overlay';
		overlay.innerHTML = '<form class="' + P + 'modal" role="dialog" aria-modal="true" aria-labelledby="chairit-agenda-title" novalidate>' +
			'<header><h2 id="chairit-agenda-title">' + esc( title ) + '</h2><button type="button" class="' + P + 'icon-button" data-modal="close" aria-label="' + esc( this.t.close ) + '">×</button></header>' +
			'<div class="' + P + 'modal-body">' + body + '</div>' +
			'<div class="' + P + 'modal-error" role="alert"></div>' +
			'<footer>' + buttons.map( function ( b ) {
				return '<button type="' + ( 'submit' === b.action ? 'submit' : 'button' ) + '" class="' + P + 'button' + ( b.primary ? ' is-primary' : '' ) + ( b.danger ? ' is-danger' : '' ) + '" data-modal="' + esc( b.action ) + '"' + ( b.confirm ? ' data-confirm="' + esc( b.confirm ) + '"' : '' ) + '>' + esc( b.label ) + '</button>';
			} ).join( '' ) + '</footer></form>';

		var form = overlay.querySelector( 'form' );
		var previous = document.activeElement;
		this.dialog = { overlay: overlay, onClose: onClose, previous: previous };

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var result = onSubmit ? onSubmit( form ) : null;
			if ( result && result.then ) {
				form.classList.add( 'is-busy' );
				result.then( null, function ( error ) {
					form.classList.remove( 'is-busy' );
					if ( error && error.message ) {
						var box = form.querySelector( '.' + P + 'modal-error' );
						if ( box ) {
							box.textContent = error.message;
						}
					}
				} );
			} else if ( false !== result ) {
				self.closeModal();
			}
		} );

		form.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( '[data-modal]' );
			if ( ! button || 'submit' === button.getAttribute( 'data-modal' ) ) {
				return;
			}
			var action = button.getAttribute( 'data-modal' );
			if ( 'close' === action ) {
				self.closeModal();
				return;
			}
			if ( button.hasAttribute( 'data-confirm' ) && ! window.confirm( button.getAttribute( 'data-confirm' ) ) ) {
				return;
			}
			if ( onAction ) {
				var result = onAction( action, form );
				if ( result && result.then ) {
					form.classList.add( 'is-busy' );
					result.then( null, function ( error ) {
						form.classList.remove( 'is-busy' );
						form.querySelector( '.' + P + 'modal-error' ).textContent = error && error.message ? error.message : self.t.error;
					} );
				}
			}
		} );

		overlay.addEventListener( 'mousedown', function ( e ) {
			if ( e.target === overlay ) {
				self.closeModal();
			}
		} );
		overlay.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				e.preventDefault();
				self.closeModal();
			}
		} );

		this.root.appendChild( overlay );
		var first = form.querySelector( '[autofocus]' ) || form.querySelector( 'input:not([type=hidden]),select,textarea,button[type=submit]' );
		if ( first ) {
			first.focus();
		}
		return form;
	};

	Agenda.prototype.closeModal = function ( replacing ) {
		var dialog = this.dialog;
		if ( ! dialog ) {
			return;
		}
		this.dialog = null;
		dialog.overlay.remove();
		if ( ! replacing ) {
			if ( dialog.onClose ) {
				dialog.onClose();
			}
			if ( dialog.previous && dialog.previous.focus && document.body.contains( dialog.previous ) ) {
				dialog.previous.focus();
			}
		}
	};

	Agenda.prototype.toast = function ( message, isError ) {
		var el = this.toastEl;
		el.textContent = message;
		el.classList.toggle( 'is-error', !! isError );
		el.classList.add( 'is-visible' );
		window.clearTimeout( this.toastTimer );
		this.toastTimer = window.setTimeout( function () {
			el.classList.remove( 'is-visible' );
		}, isError ? 6000 : 2500 );
	};

	// ==== Afspraak: nieuw of bestaand ====

	Agenda.prototype.staffOptions = function ( selected ) {
		var staff = this.locationStaff();
		if ( selected && ! byId( staff, selected ) ) {
			var extra = byId( this.range.staff, selected );
			if ( extra ) {
				staff = staff.concat( [ extra ] );
			}
		}
		return staff.map( function ( member ) {
			return '<option value="' + member.id + '"' + ( member.id === selected ? ' selected' : '' ) + '>' + esc( member.name ) + '</option>';
		} ).join( '' );
	};

	Agenda.prototype.serviceOptions = function ( chosen ) {
		var t = this.t;
		var groups = {};
		var order = [];
		this.data.services.forEach( function ( service ) {
			if ( -1 !== chosen.indexOf( service.id ) ) {
				return;
			}
			if ( ! groups[ service.category ] ) {
				groups[ service.category ] = [];
				order.push( service.category );
			}
			groups[ service.category ].push( service );
		} );
		var html = '<option value="">' + esc( chosen.length ? t.addTreatment : t.chooseTreatment ) + '</option>';
		order.forEach( function ( category ) {
			html += '<optgroup label="' + esc( category ) + '">' + groups[ category ].map( function ( service ) {
				return '<option value="' + service.id + '">' + esc( service.name ) + ' · ' + service.duration + ' ' + esc( t.minutes ) + '</option>';
			} ).join( '' ) + '</optgroup>';
		} );
		return html;
	};

	// Gekozen behandelingen als labels met ×, plus de keuzelijst om er een toe te voegen.
	Agenda.prototype.bindTreatments = function ( form, chosen, names ) {
		var self = this;
		var t = this.t;
		var box = form.querySelector( '.' + P + 'treatments' );

		function render() {
			box.innerHTML = chosen.map( function ( id ) {
				var service = byId( self.data.services, id );
				var name = service ? service.name : ( names[ id ] || '' ) + ' (' + t.current + ')';
				return '<span class="' + P + 'chip">' + esc( name ) + ( service ? ' <small>' + service.duration + ' ' + esc( t.minutes ) + '</small>' : '' ) +
					( chosen.length > 1 ? '<button type="button" data-remove="' + id + '" aria-label="' + esc( t.remove + ': ' + name ) + '">×</button>' : '' ) + '</span>';
			} ).join( '' );
			form.service.innerHTML = self.serviceOptions( chosen );
		}

		// Duur = de behandelingen samen (een eigen duur kan daarna nog worden aangepast).
		function duration() {
			var total = 0;
			chosen.forEach( function ( id ) {
				var service = byId( self.data.services, id );
				total += service ? service.duration : 0;
			} );
			if ( total ) {
				form.duration.value = total;
			}
		}

		form.service.addEventListener( 'change', function () {
			var id = parseInt( form.service.value, 10 );
			if ( id && -1 === chosen.indexOf( id ) && chosen.length < self.data.maxServices ) {
				chosen.push( id );
				duration();
			}
			render();
		} );
		box.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( '[data-remove]' );
			if ( ! button || chosen.length < 2 ) {
				return;
			}
			chosen.splice( chosen.indexOf( parseInt( button.getAttribute( 'data-remove' ), 10 ) ), 1 );
			duration();
			render();
			form.service.focus();
		} );
		form.chairitServices = chosen;
		render();
	};

	Agenda.prototype.field = function ( name, label, input, extra ) {
		return '<div class="' + P + 'field' + ( extra || '' ) + '"><label for="chairit-agenda-' + name + '">' + esc( label ) + '</label>' + input + '</div>';
	};

	Agenda.prototype.openAppointment = function ( a, preset ) {
		var self = this;
		var t = this.t;
		var isNew = ! a;
		preset = preset || {};

		var staffId = a ? a.staff_id : preset.staff || ( this.locationStaff()[ 0 ] || {} ).id;
		if ( ! a && ! byId( this.locationStaff(), staffId ) ) {
			staffId = ( this.locationStaff()[ 0 ] || {} ).id;
		}
		// Eerste behandeling die deze behandelaar doet.
		var serviceId = a ? a.service_id : 0;
		if ( ! serviceId ) {
			var fitting = this.data.services.filter( function ( s ) {
				return s.staff.indexOf( staffId ) > -1;
			} );
			serviceId = ( fitting[ 0 ] || this.data.services[ 0 ] || {} ).id || 0;
		}
		var service = byId( this.data.services, serviceId );
		var duration = a ? a.duration : ( service ? service.duration : 30 );
		var chosen = a && a.service_ids && a.service_ids.length ? a.service_ids.slice() : ( serviceId ? [ serviceId ] : [] );
		var names = {};
		( a && a.service_ids ? a.service_ids : [] ).forEach( function ( id, index ) {
			names[ id ] = a.service_names ? a.service_names[ index ] : a.service;
		} );
		var editable = isNew || a.editable;
		var body = '';

		if ( a ) {
			body += '<div class="' + P + 'summary">' +
				'<span class="' + P + 'badge is-' + esc( a.status ) + '">' + esc( a.status_label ) + '</span>' +
				( a.no_shows ? ' <span class="' + P + 'badge is-no_show">' + a.no_shows + '× ' + esc( t.noShows ) + '</span>' : '' ) +
				'<p class="' + P + 'meta">' + esc( a.date_label + ' · ' + a.time_label ) + '<br>' + esc( a.service ) + ( a.price ? ' · ' + esc( a.price ) : '' ) + '<br>' +
				esc( 'salon' === a.source ? ( a.created_by ? format( t.plannedBy, a.created_by ) : t.plannedBySalon ) : t.bookedOnline ) + '</p>' +
				( a.price_lines && a.price_lines.length
					? '<dl class="' + P + 'price-lines">' + a.price_lines.map( function ( line ) {
						return '<dt>' + esc( line.label ) + '</dt><dd>' + esc( line.value ) + '</dd>';
					} ).join( '' ) + '</dl>'
					: '' ) +
				'<p class="' + P + 'contact">' +
				( a.phone ? '<a href="tel:' + esc( a.phone.replace( /[^0-9+]/g, '' ) ) + '">' + esc( a.phone ) + '</a>' : '' ) +
				( a.email ? '<a href="mailto:' + esc( a.email ) + '">' + esc( a.email ) + '</a>' : '' ) +
				( a.client_id && this.data.clientsUrl ? '<a href="' + esc( this.data.clientsUrl + a.client_id ) + '">' + esc( t.openClient ) + '</a>' : '' ) +
				'</p></div>';
		}

		if ( ! editable ) {
			body += '<p class="' + P + 'notice">' + esc( t.readOnly ) + '</p>';
			if ( a.notes ) {
				body += '<p class="' + P + 'note">“' + esc( a.notes ) + '”</p>';
			}
		} else {
			if ( isNew ) {
				body += '<div class="' + P + 'client-search">' + this.field( 'search', t.client, '<input type="search" id="chairit-agenda-search" name="search" autocomplete="off" placeholder="' + esc( t.searchClient ) + '" autofocus>' ) +
					'<ul class="' + P + 'results" role="listbox" hidden></ul><input type="hidden" name="client" value="0"><div class="' + P + 'chosen" hidden></div></div>';
			}
			body += '<div class="' + P + 'client-fields">' +
				'<div class="' + P + 'row">' + this.field( 'name', t.name, '<input type="text" id="chairit-agenda-name" name="name" value="' + esc( a ? a.name : '' ) + '" maxlength="191" autocomplete="off">' ) +
				this.field( 'phone', t.phone, '<input type="tel" id="chairit-agenda-phone" name="phone" value="' + esc( a ? a.phone : '' ) + '" autocomplete="off">' ) + '</div>' +
				this.field( 'email', t.email, '<input type="email" id="chairit-agenda-email" name="email" value="' + esc( a ? a.email : '' ) + '" autocomplete="off"><small>' + esc( t.emailHelp ) + '</small>' ) +
				'</div>';
			body += '<div class="' + P + 'row">' +
				this.field( 'service', t.treatment, '<div class="' + P + 'treatments"></div><select id="chairit-agenda-service" name="service"></select>', ' is-wide' ) +
				this.field( 'staff', t.staffMember, '<select id="chairit-agenda-staff" name="staff">' + this.staffOptions( staffId ) + '</select>' ) + '</div>';
			body += '<div class="' + P + 'row">' +
				this.field( 'date', t.date, '<input type="date" id="chairit-agenda-date" name="date" required value="' + esc( a ? a.date : preset.date || this.state.date ) + '">' ) +
				this.field( 'time', t.time, '<input type="time" id="chairit-agenda-time" name="time" required step="300" value="' + esc( a ? a.start : preset.time || '' ) + '">' ) +
				this.field( 'duration', t.duration, '<span class="' + P + 'suffix"><input type="number" id="chairit-agenda-duration" name="duration" min="5" max="720" step="5" value="' + duration + '"><span>' + esc( t.minutes ) + '</span></span>' ) + '</div>';
			body += this.field( 'notes', t.note, '<textarea id="chairit-agenda-notes" name="notes" rows="2" maxlength="1000">' + esc( a ? a.notes : '' ) + '</textarea>' );
			body += '<label class="' + P + 'check ' + P + 'notify"' + ( a && ! a.email ? ' hidden' : '' ) + '><input type="checkbox" name="notify" checked> ' + esc( isNew ? t.notifyNew : t.notifyChange ) + '</label>';
		}

		var buttons = [];
		if ( editable ) {
			buttons.push( { label: isNew ? t.plan : t.save, primary: true, action: 'submit' } );
		}
		( a ? a.actions : [] ).forEach( function ( action ) {
			var labels = { confirm: t.confirm, decline: t.decline, cancel: t.cancelAppointment, no_show: t.noShow, undo_no_show: t.undoNoShow };
			var confirms = { decline: t.declineSure, cancel: t.cancelSure };
			buttons.push( { label: labels[ action ], action: action, danger: 'cancel' === action || 'decline' === action, confirm: confirms[ action ] } );
		} );
		buttons.push( { label: t.close, action: 'close' } );

		var form = this.modal(
			isNew ? t.newAppointment : a.name,
			body,
			buttons,
			function ( f ) {
				return isNew ? self.submitNew( f ) : self.submitEdit( a, f );
			},
			null,
			function ( action ) {
				var notify = form.notify ? form.notify.checked : true;
				return self.api( 'POST', '/appointments/' + a.id + '/status', { action: action, notify: notify && !! a.email } ).then( function () {
					self.toast( t.saved );
					self.closeModal();
					self.load( true );
				} );
			}
		);

		if ( ! editable ) {
			return;
		}

		this.bindTreatments( form, chosen, names );
		form.email.addEventListener( 'input', function () {
			var label = form.querySelector( '.' + P + 'notify' );
			if ( ! isNew && label ) {
				label.hidden = ! form.email.value;
			}
		} );

		if ( isNew ) {
			this.bindClientSearch( form );
		}
	};

	Agenda.prototype.bindClientSearch = function ( form ) {
		var self = this;
		var t = this.t;
		var list = form.querySelector( '.' + P + 'results' );
		var chosen = form.querySelector( '.' + P + 'chosen' );
		var fields = form.querySelector( '.' + P + 'client-fields' );
		var timer = null;
		var results = [];

		function choose( client ) {
			form.client.value = client ? client.id : 0;
			list.hidden = true;
			if ( client ) {
				form.name.value = client.name;
				form.email.value = client.email;
				form.phone.value = client.phone;
				chosen.innerHTML = '<strong>' + esc( client.name ) + '</strong> <span>' + esc( [ client.phone, client.email ].filter( Boolean ).join( ' · ' ) ) + '</span>' +
					( client.no_shows ? ' <span class="' + P + 'badge is-no_show">' + client.no_shows + '× ' + esc( t.noShows ) + '</span>' : '' ) +
					' <button type="button" class="' + P + 'link">' + esc( t.otherClient ) + '</button>';
				chosen.hidden = false;
				fields.hidden = true;
				form.search.parentNode.hidden = true;
			} else {
				chosen.hidden = true;
				fields.hidden = false;
				form.search.parentNode.hidden = false;
				form.search.value = '';
				form.name.value = '';
				form.email.value = '';
				form.phone.value = '';
				form.search.focus();
			}
		}

		chosen.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( 'button' ) ) {
				choose( null );
			}
		} );

		form.search.addEventListener( 'input', function () {
			var query = form.search.value.trim();
			window.clearTimeout( timer );
			if ( query.length < 2 ) {
				list.hidden = true;
				return;
			}
			timer = window.setTimeout( function () {
				self.api( 'GET', '/clients', null, { search: query } ).then( function ( rows ) {
					results = rows;
					if ( ! rows.length ) {
						list.innerHTML = '<li class="' + P + 'no-results">' + esc( t.noResults ) + '</li>';
						// Vast invullen als nieuwe klant.
						if ( ! form.name.value && ! /[@0-9]/.test( query ) ) {
							form.name.value = query;
						}
					} else {
						list.innerHTML = rows.map( function ( client, i ) {
							return '<li role="option"><button type="button" data-client="' + i + '"><strong>' + esc( client.name ) + '</strong><span>' + esc( [ client.phone, client.email ].filter( Boolean ).join( ' · ' ) ) + '</span><span>' + client.visits + ' ' + esc( t.visits ) + ( client.no_shows ? ' · ' + client.no_shows + '× ' + esc( t.noShows ) : '' ) + '</span></button></li>';
						} ).join( '' );
					}
					list.hidden = false;
				} ).catch( function () {} );
			}, 250 );
		} );

		list.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( '[data-client]' );
			if ( button ) {
				choose( results[ parseInt( button.getAttribute( 'data-client' ), 10 ) ] );
			}
		} );
	};

	Agenda.prototype.formValues = function ( form ) {
		return {
			staff: parseInt( form.staff.value, 10 ),
			services: ( form.chairitServices || [] ).slice(),
			date: form.date.value,
			time: form.time.value,
			duration: parseInt( form.duration.value, 10 ),
			name: form.name.value.trim(),
			email: form.email.value.trim(),
			phone: form.phone.value.trim(),
			notes: form.notes.value,
			notify: !! ( form.notify && form.notify.checked ),
		};
	};

	Agenda.prototype.validate = function ( form, values, needsName ) {
		var t = this.t;
		var problem = null;
		if ( needsName && ! values.name ) {
			problem = [ form.client && '0' === form.client.value && form.search ? form.search : form.name, t.chooseClient ];
		} else if ( ! values.services.length ) {
			problem = [ form.service, t.chooseTreatment ];
		} else if ( ! values.date ) {
			problem = [ form.date, t.required ];
		} else if ( ! values.time ) {
			problem = [ form.time, t.required ];
		}
		if ( problem ) {
			form.querySelector( '.' + P + 'modal-error' ).textContent = problem[ 1 ];
			problem[ 0 ].focus();
			return false;
		}
		return true;
	};

	Agenda.prototype.submitNew = function ( form ) {
		var self = this;
		var values = this.formValues( form );
		values.client = parseInt( form.client.value, 10 ) || 0;
		values.location = this.state.location;
		if ( ! this.validate( form, values, ! values.client ) ) {
			return false;
		}
		var send = function ( force ) {
			return self.api( 'POST', '/appointments', Object.assign( {}, values, { force: !! force } ) ).then( function ( created ) {
				self.toast( self.t.saved );
				self.closeModal();
				// Naar de dag van de nieuwe afspraak.
				self.state.date = created.date;
				self.load( true );
			} );
		};
		return this.withConflicts( form, send );
	};

	Agenda.prototype.submitEdit = function ( a, form ) {
		var self = this;
		var values = this.formValues( form );
		if ( ! this.validate( form, values, true ) ) {
			return false;
		}
		// Alleen wat veranderd is.
		var fields = { notify: values.notify };
		var map = { staff: a.staff_id, services: a.service_ids, date: a.date, time: a.start, duration: a.duration, name: a.name, email: a.email, phone: a.phone, notes: a.notes };
		Object.keys( map ).forEach( function ( key ) {
			if ( JSON.stringify( values[ key ] ) !== JSON.stringify( map[ key ] ) ) {
				fields[ key ] = values[ key ];
			}
		} );
		var send = function ( force ) {
			return self.api( 'POST', '/appointments/' + a.id, Object.assign( {}, fields, { force: !! force } ) ).then( function () {
				self.toast( self.t.saved );
				self.closeModal();
				self.load( true );
			} );
		};
		return this.withConflicts( form, send );
	};

	// Waarschuwingen in het venster zelf tonen, met "Toch inplannen".
	Agenda.prototype.withConflicts = function ( form, send ) {
		var t = this.t;
		var box = form.querySelector( '.' + P + 'modal-error' );
		box.innerHTML = '';
		return send( false ).catch( function ( error ) {
			if ( 'chairit_conflict' !== error.code ) {
				throw error;
			}
			var list = ( error.data && error.data.conflicts ) || [ error.message ];
			box.innerHTML = '<div class="' + P + 'conflict"><strong>' + esc( t.conflictTitle ) + '</strong><ul>' + list.map( function ( item ) {
				return '<li>' + esc( item ) + '</li>';
			} ).join( '' ) + '</ul><button type="button" class="' + P + 'button is-warning">' + esc( t.planAnyway ) + '</button></div>';
			form.classList.remove( 'is-busy' );
			box.querySelector( 'button' ).addEventListener( 'click', function () {
				form.classList.add( 'is-busy' );
				send( true ).catch( function ( err ) {
					form.classList.remove( 'is-busy' );
					box.textContent = err.message;
				} );
			} );
			// Geen foutmelding eroverheen.
			return new Promise( function () {} );
		} );
	};

	// ==== Tijd blokkeren ====

	Agenda.prototype.openBlock = function ( block, preset ) {
		var self = this;
		var t = this.t;
		preset = preset || {};
		var staffId = block ? block.staff_id : preset.staff || 0;
		var allDay = !! ( block && block.all_day );
		var start = block && ! allDay ? block.start : preset.time || '12:00';
		var end = block && ! allDay ? block.end : hm( minutes( start ) + 30 );
		var date = block ? block.date : preset.date || this.state.date;

		var body = this.field( 'title', t.description, '<input type="text" id="chairit-agenda-title-input" name="title" maxlength="191" value="' + esc( block ? block.title : '' ) + '" placeholder="' + esc( t.blockPlaceholder ) + '" autofocus>' ) +
			this.field( 'staff', t.forWhom, '<select id="chairit-agenda-staff" name="staff"><option value="0">' + esc( t.wholeTeam ) + '</option>' + this.staffOptions( staffId ) + '</select>' ) +
			'<label class="' + P + 'check"><input type="checkbox" name="all_day"' + ( allDay ? ' checked' : '' ) + '> ' + esc( t.wholeDayLabel ) + '</label>' +
			'<div class="' + P + 'row">' +
			this.field( 'date', allDay ? t.firstDay : t.date, '<input type="date" id="chairit-agenda-date" name="date" required value="' + esc( date ) + '">' ) +
			this.field( 'end_date', t.lastDay, '<input type="date" id="chairit-agenda-end_date" name="end_date" value="' + esc( block ? block.end_date : date ) + '">', ' is-all-day' ) +
			this.field( 'start', t.start, '<input type="time" id="chairit-agenda-start" name="start" step="300" value="' + esc( start ) + '">', ' is-timed' ) +
			this.field( 'end', t.end, '<input type="time" id="chairit-agenda-end" name="end" step="300" value="' + esc( end ) + '">', ' is-timed' ) + '</div>';

		var buttons = [ { label: t.save, primary: true, action: 'submit' } ];
		if ( block ) {
			buttons.push( { label: t.delete, action: 'delete', danger: true, confirm: t.deleteBlock } );
		}
		buttons.push( { label: t.cancel, action: 'close' } );

		var form = this.modal( block ? t.blocked : t.blockTime, body, buttons, function ( f ) {
			var whole = f.all_day.checked;
			if ( ! f.date.value || ( whole ? ! f.end_date.value : ! f.start.value || ! f.end.value ) ) {
				f.querySelector( '.' + P + 'modal-error' ).textContent = t.required;
				return false;
			}
			var values = {
				location: self.state.location,
				staff: parseInt( f.staff.value, 10 ),
				date: f.date.value,
				all_day: whole,
				end_date: whole ? f.end_date.value : '',
				start: f.start.value,
				end: f.end.value,
				title: f.title.value,
			};
			return self.api( 'POST', block ? '/blocks/' + block.id : '/blocks', values ).then( function () {
				self.toast( t.saved );
				self.closeModal();
				self.load( true );
			} );
		}, null, function ( action ) {
			if ( 'delete' === action ) {
				return self.api( 'DELETE', '/blocks/' + block.id ).then( function () {
					self.toast( t.saved );
					self.closeModal();
					self.load( true );
				} );
			}
		} );

		// Hele dag(en): tot en met een datum; anders van–tot op één dag.
		function toggle() {
			var whole = form.all_day.checked;
			form.classList.toggle( 'is-all-day', whole );
			form.querySelector( 'label[for="chairit-agenda-date"]' ).textContent = whole ? t.firstDay : t.date;
			if ( whole && ( ! form.end_date.value || form.end_date.value < form.date.value ) ) {
				form.end_date.value = form.date.value;
			}
		}
		form.all_day.addEventListener( 'change', toggle );
		form.date.addEventListener( 'change', function () {
			if ( form.end_date.value < form.date.value ) {
				form.end_date.value = form.date.value;
			}
		} );
		toggle();
	};

	// ==== Start ====

	function init() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-chairit-agenda]' ), function ( root ) {
			if ( root.chairitAgenda ) {
				return;
			}
			try {
				root.chairitAgenda = new Agenda( root, JSON.parse( root.getAttribute( 'data-chairit-agenda' ) ) );
			} catch ( e ) {
				root.textContent = e.message;
			}
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();

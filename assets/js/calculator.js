/**
 * Danport Delivery Rate Calculator - front end.
 *
 * GOOGLE API COST CONTROL
 * -----------------------
 * `requestRoute()` is the ONLY function in this file that can trigger a
 * billable Google Routes request, and it is called from exactly one place:
 * `maybeRequestRoute()`, which itself only runs after a pickup or destination
 * PLACE ID has changed. Changing the delivery type, weight, date, time,
 * urgency toggle or wait time calls `refreshQuote()`, which never touches the
 * route. Do not add other call sites.
 *
 * PRICING AUTHORITY
 * -----------------
 * The local `localQuote()` mirror exists purely for instant UX. Every
 * displayed figure is replaced by the server response from /danport/v1/quote,
 * and the submitted request is always recalculated server-side.
 */
( function () {
	'use strict';

	var CONFIG = window.DDRC_CONFIG || null;

	if ( ! CONFIG ) {
		return;
	}

	var I18N = CONFIG.i18n || {};
	var PRICING = CONFIG.pricing || {};
	var scrollLock = null;

	/*
	 * Lock the document without losing its current position. Locking only the
	 * <html> overflow is ignored by some mobile browsers, which lets the page
	 * scroll behind an otherwise fixed modal.
	 */
	function lockPageScroll() {
		if ( scrollLock ) {
			return;
		}

		var html = document.documentElement;
		var body = document.body;
		var top = window.pageYOffset || html.scrollTop || body.scrollTop || 0;

		scrollLock = {
			top: top,
			htmlOverflow: html.style.overflow,
			bodyOverflow: body.style.overflow,
			bodyPosition: body.style.position,
			bodyTop: body.style.top,
			bodyWidth: body.style.width
		};

		html.style.overflow = 'hidden';
		body.style.overflow = 'hidden';
		body.style.position = 'fixed';
		body.style.top = '-' + top + 'px';
		body.style.width = '100%';
	}

	function unlockPageScroll() {
		if ( ! scrollLock ) {
			return;
		}

		var html = document.documentElement;
		var body = document.body;
		var top = scrollLock.top;

		html.style.overflow = scrollLock.htmlOverflow;
		body.style.overflow = scrollLock.bodyOverflow;
		body.style.position = scrollLock.bodyPosition;
		body.style.top = scrollLock.bodyTop;
		body.style.width = scrollLock.bodyWidth;
		scrollLock = null;
		window.scrollTo( 0, top );
	}

	/* =====================================================================
	 * Google Maps bootstrap (official dynamic library import)
	 * ================================================================== */

	var mapsBootstrapped = false;

	function bootstrapMaps( key ) {
		if ( mapsBootstrapped ) {
			return;
		}

		mapsBootstrapped = true;

		/* eslint-disable */
		( function ( g ) {
			var h, a, k, p = 'The Google Maps JavaScript API', c = 'google', l = 'importLibrary', q = '__ib__',
				m = document, b = window;
			b = b[ c ] || ( b[ c ] = {} );
			var d = b.maps || ( b.maps = {} ), r = new Set(), e = new URLSearchParams(),
				u = function () {
					return h || ( h = new Promise( function ( f, n ) {
						a = m.createElement( 'script' );
						e.set( 'libraries', [].concat( Array.from( r ) ).join( ',' ) );
						for ( k in g ) {
							e.set( k.replace( /[A-Z]/g, function ( t ) { return '_' + t[ 0 ].toLowerCase(); } ), g[ k ] );
						}
						e.set( 'callback', c + '.maps.' + q );
						a.src = 'https://maps.' + c + 'apis.com/maps/api/js?' + e;
						d[ q ] = f;
						a.onerror = function () { h = n( Error( p + ' could not load.' ) ); };
						a.nonce = ( m.querySelector( 'script[nonce]' ) || {} ).nonce || '';
						m.head.append( a );
					} ) );
				};
			if ( d[ l ] ) {
				return;
			}
			d[ l ] = function ( f ) {
				var n = Array.prototype.slice.call( arguments, 1 );
				return r.add( f ) && u().then( function () {
					return d[ l ].apply( d, [ f ].concat( n ) );
				} );
			};
		}( { key: key, v: 'weekly' } ) );
		/* eslint-enable */
	}

	/* =====================================================================
	 * Money & formatting helpers (integer cents, mirroring the PHP engine)
	 * ================================================================== */

	function roundCents( value ) {
		if ( ! isFinite( value ) ) {
			return 0;
		}

		// Trim binary float noise before rounding half-up, the same guard the
		// PHP Money helper applies.
		return Math.round( parseFloat( value.toFixed( 6 ) ) );
	}

	function percentOf( cents, percent ) {
		return roundCents( cents * ( percent / 100 ) );
	}

	function formatCents( cents ) {
		var symbol = CONFIG.currencySymbol || '$';
		var negative = cents < 0;
		var abs = Math.abs( cents ) / 100;
		var out = symbol + abs.toFixed( 2 ).replace( /\B(?=(\d{3})+(?!\d))/g, ',' );

		return negative ? '-' + out : out;
	}

	function trimNumber( value ) {
		return String( parseFloat( Number( value ).toFixed( 2 ) ) );
	}

	function timeToMinutes( time ) {
		var match = /^(\d{1,2}):(\d{2})/.exec( String( time || '' ).trim() );

		if ( ! match ) {
			return null;
		}

		var hours = parseInt( match[ 1 ], 10 );
		var minutes = parseInt( match[ 2 ], 10 );

		if ( hours > 23 || minutes > 59 ) {
			return null;
		}

		return ( hours * 60 ) + minutes;
	}

	function isValidDate( date ) {
		return /^\d{4}-\d{2}-\d{2}$/.test( String( date || '' ) );
	}

	/* =====================================================================
	 * Local pricing mirror (instant UX only - never authoritative)
	 * ================================================================== */

	function isWeekend( date ) {
		if ( ! isValidDate( date ) ) {
			return false;
		}

		var parts = date.split( '-' );
		var day = new Date( parseInt( parts[ 0 ], 10 ), parseInt( parts[ 1 ], 10 ) - 1, parseInt( parts[ 2 ], 10 ) ).getDay();

		return ( 0 === day || 6 === day );
	}

	function matchHoliday( date ) {
		if ( ! isValidDate( date ) ) {
			return null;
		}

		var list = PRICING.holidays || [];
		var md = date.slice( 5 );

		for ( var i = 0; i < list.length; i++ ) {
			if ( list[ i ].annual ) {
				if ( String( list[ i ].date ).slice( 5 ) === md ) {
					return list[ i ];
				}
			} else if ( list[ i ].date === date ) {
				return list[ i ];
			}
		}

		return null;
	}

	function isOffHours( time ) {
		var minutes = timeToMinutes( time );
		var start = timeToMinutes( PRICING.activeStart );
		var end = timeToMinutes( PRICING.activeEnd );

		if ( null === minutes || null === start || null === end || start === end ) {
			return false;
		}

		var active = start < end
			? ( minutes >= start && minutes < end )
			: ( minutes >= start || minutes < end );

		return ! active;
	}

	function findType( key ) {
		var types = PRICING.types || [];

		for ( var i = 0; i < types.length; i++ ) {
			if ( types[ i ].key === key ) {
				return types[ i ];
			}
		}

		return null;
	}

	function matchWeightRule( weight, typeKey ) {
		var rules = PRICING.weightRules || [];

		for ( var i = 0; i < rules.length; i++ ) {
			var rule = rules[ i ];
			var max = ( null === rule.maxLbs || undefined === rule.maxLbs ) ? Infinity : rule.maxLbs;

			if ( weight < rule.minLbs || weight > max ) {
				continue;
			}

			if ( rule.types && rule.types.length && rule.types.indexOf( typeKey ) === -1 ) {
				continue;
			}

			return rule;
		}

		return null;
	}

	/**
	 * Mirror of Pricing_Engine::calculate(). Kept deliberately small and in the
	 * same order as the PHP so the two cannot drift silently.
	 *
	 * @param {Object} input Calculation input.
	 * @return {Object|null} Breakdown shaped like the REST response.
	 */
	function localQuote( input ) {
		var type = findType( input.delivery_type );

		if ( ! type ) {
			return null;
		}

		var miles = Math.max( 0, input.miles );
		var holiday = matchHoliday( input.date );
		var weekend = isWeekend( input.date );
		var premium = ( weekend || null !== holiday );

		/* Step 1: base + mileage. */
		var baseCents = type.baseCents;
		var includedMiles = Math.max( 0, type.includedMiles || 0 );
		var rateCents;

		if ( premium ) {
			rateCents = PRICING.weekendHolidayPerMileCents;

			if ( ! PRICING.weekendRespectsIncluded ) {
				includedMiles = 0;
			}
		} else {
			rateCents = type.perMileCents;
		}

		var billableMiles = Math.max( 0, miles - includedMiles );
		var mileageCents = roundCents( billableMiles * rateCents );

		/* Step 2: weight. */
		var rule = matchWeightRule( input.weight_lbs, input.delivery_type );
		var weightCents = rule ? rule.chargeCents : 0;

		var applicableCents = baseCents + mileageCents + weightCents;

		/* Step 3: off hours. */
		var offHours = isOffHours( input.time );
		var offPctCents = offHours ? percentOf( applicableCents, PRICING.offHoursPercent ) : 0;
		var offFixedCents = offHours ? PRICING.offHoursFixedCents : 0;

		/* Step 4 + 5: urgency, applied once to the pre-urgency subtotal. */
		var preUrgency = applicableCents + offPctCents + offFixedCents;
		var urgencyCents = input.urgent ? percentOf( preUrgency, PRICING.urgencyPercent ) : 0;

		/* Step 6: wait time - never marked up by urgency. */
		var grace = Math.max( 0, PRICING.waitGraceMinutes );
		var chargeable = Math.max( 0, input.wait_minutes - grace );
		var waitCents = chargeable * PRICING.waitRateCentsPerMinute;

		/* Step 7. */
		var total = baseCents + mileageCents + weightCents + offPctCents + offFixedCents + urgencyCents + waitCents;

		var lines = [];

		lines.push( { key: 'base_fee', label: 'Base Delivery Fee', note: '', cents: baseCents } );

		var note = trimNumber( billableMiles ) + ' mi billable at ' + formatCents( rateCents ) + '/mi';

		if ( includedMiles > 0 ) {
			note += ' (first ' + trimNumber( includedMiles ) + ' mi included)';
		}

		if ( premium ) {
			note += ' (weekend/holiday rate)';
		}

		lines.push( { key: 'mileage_fee', label: 'Mileage Charge', note: note, cents: mileageCents } );

		if ( weightCents ) {
			lines.push( { key: 'weight_fee', label: 'Weight Charge', note: rule ? rule.label : '', cents: weightCents } );
		}

		if ( offHours ) {
			lines.push( {
				key: 'off_hours_percentage_fee',
				label: 'Off-Hours Surcharge (' + trimNumber( PRICING.offHoursPercent ) + '%)',
				note: '',
				cents: offPctCents
			} );

			if ( offFixedCents ) {
				lines.push( { key: 'off_hours_fixed_fee', label: 'Off-Hours Fee', note: '', cents: offFixedCents } );
			}
		}

		if ( input.urgent && urgencyCents ) {
			lines.push( {
				key: 'urgency_fee',
				label: 'Urgent / Immediate Delivery (' + trimNumber( PRICING.urgencyPercent ) + '%)',
				note: '',
				cents: urgencyCents
			} );
		}

		if ( waitCents ) {
			lines.push( {
				key: 'wait_fee',
				label: 'Wait-Time Fee',
				note: chargeable + ' chargeable min (' + grace + ' min grace)',
				cents: waitCents
			} );
		}

		lines.forEach( function ( line ) {
			line.formatted = formatCents( line.cents );
		} );

		return {
			delivery_type: input.delivery_type,
			delivery_type_label: type.label,
			distance: { miles: miles, miles_display: miles.toFixed( 1 ) },
			flags: {
				is_weekend: weekend,
				is_holiday: null !== holiday,
				holiday_name: holiday ? holiday.name : '',
				premium_mileage: premium,
				is_off_hours: offHours,
				is_urgent: !! input.urgent
			},
			line_items: lines,
			cents: { total: total },
			formatted: { total: formatCents( total ) }
		};
	}

	/* =====================================================================
	 * REST helper
	 * ================================================================== */

	function restPost( path, body, signal ) {
		return fetch( CONFIG.restUrl + path, {
			method: 'POST',
			credentials: 'same-origin',
			signal: signal,
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': CONFIG.nonce || ''
			},
			body: JSON.stringify( body )
		} ).then( function ( response ) {
			return response.json().catch( function () {
				return null;
			} ).then( function ( data ) {
				if ( ! response.ok ) {
					var error = new Error( ( data && data.message ) || I18N.genericError );
					error.code = ( data && data.code ) || 'ddrc_error';
					error.fieldErrors = ( data && data.data && data.data.errors ) || {};
					throw error;
				}

				return data;
			} );
		} );
	}

	/* =====================================================================
	 * Calculator instance
	 * ================================================================== */

	function Calculator( root ) {
		this.root = root;
		this.form = root.querySelector( '[data-ddrc-form]' );

		if ( ! this.form ) {
			return;
		}

		// The modal renders as a sibling of the calculator root, not a child.
		this.modal = document.getElementById( root.id + '-modal' ) || root.querySelector( '[data-ddrc-modal]' );

		// Theme sections frequently create their own stacking contexts. Moving
		// the overlay to <body> ensures no page content can paint above it.
		if ( this.modal && this.modal.parentNode !== document.body ) {
			document.body.appendChild( this.modal );
		}

		this.summary = root.querySelector( '[data-ddrc-summary]' );
		this.stateEl = root.querySelector( '[data-ddrc-state]' );
		this.stateText = root.querySelector( '[data-ddrc-state-text]' );
		this.alertEl = root.querySelector( '[data-ddrc-alert]' );
		this.linesEl = root.querySelector( '[data-ddrc-lines]' );
		this.totalWrap = root.querySelector( '[data-ddrc-total-wrap]' );
		this.totalEl = root.querySelector( '[data-ddrc-total]' );
		this.metaEl = root.querySelector( '[data-ddrc-meta]' );
		this.routeStatus = root.querySelector( '[data-ddrc-route-status]' );
		this.cta = root.querySelector( '[data-ddrc-open-modal]' );

		this.places = {
			origin: { id: '', formatted: '' },
			destination: { id: '', formatted: '' }
		};

		this.distance = null;
		this.lastRouteKey = '';
		this.routeController = null;
		this.quoteController = null;
		this.quoteTimer = null;
		this.submitting = false;
		this.lastTrigger = null;

		this.bindInputs();
		this.bindModal();
		this.initAutocomplete();
		this.setState( 'waiting', I18N.waitingAddresses );
	}

	/* ---------------------------------------------------------------- *
	 * Input wiring
	 * ---------------------------------------------------------------- */

	Calculator.prototype.bindInputs = function () {
		var self = this;
		var inputs = this.form.querySelectorAll( '[data-ddrc-input]' );

		Array.prototype.forEach.call( inputs, function ( input ) {
			var eventName = ( 'checkbox' === input.type || 'SELECT' === input.tagName ) ? 'change' : 'input';

			input.addEventListener( eventName, function () {
				// Pricing-only change: no Google request, ever.
				self.refreshQuote();
			} );

			if ( 'input' === eventName ) {
				input.addEventListener( 'change', function () {
					self.refreshQuote();
				} );
			}
		} );

		var urgent = this.form.querySelector( '[data-ddrc-input="urgent"]' );

		if ( urgent ) {
			var text = this.form.querySelector( '.ddrc__toggle-text' );

			if ( text ) {
				text.setAttribute( 'data-on-label', 'on' );
			}
		}
	};

	Calculator.prototype.readInput = function () {
		var get = function ( name ) {
			return this.form.querySelector( '[data-ddrc-input="' + name + '"]' );
		}.bind( this );

		var weightEl = get( 'weight_lbs' );
		var waitEl = get( 'wait_minutes' );
		var typeEl = get( 'delivery_type' );
		var dateEl = get( 'date' );
		var timeEl = get( 'time' );
		var urgentEl = get( 'urgent' );

		return {
			delivery_type: typeEl ? typeEl.value : '',
			weight_lbs: weightEl && '' !== weightEl.value ? parseFloat( weightEl.value ) : NaN,
			date: dateEl ? dateEl.value : '',
			time: timeEl ? timeEl.value : '',
			urgent: !! ( urgentEl && urgentEl.checked ),
			wait_minutes: waitEl && '' !== waitEl.value ? Math.max( 0, parseInt( waitEl.value, 10 ) || 0 ) : 0,
			miles: this.distance ? this.distance.miles : 0
		};
	};

	Calculator.prototype.validateLocal = function ( input ) {
		var errors = {};

		if ( ! input.delivery_type ) {
			errors.delivery_type = I18N.requiredFields;
		}

		if ( isNaN( input.weight_lbs ) || input.weight_lbs <= 0 ) {
			errors.weight_lbs = 'Please enter the shipment weight in pounds.';
		}

		if ( ! isValidDate( input.date ) ) {
			errors.date = 'Please choose a valid delivery date.';
		}

		if ( null === timeToMinutes( input.time ) ) {
			errors.time = 'Please choose a valid delivery time.';
		}

		this.showFieldErrors( errors );

		return errors;
	};

	Calculator.prototype.showFieldErrors = function ( errors ) {
		var self = this;
		var holders = this.form.querySelectorAll( '[data-ddrc-error]' );

		Array.prototype.forEach.call( holders, function ( holder ) {
			var field = holder.getAttribute( 'data-ddrc-error' );
			var input = self.form.querySelector( '[data-ddrc-input="' + field + '"]' );
			var message = errors[ field ];

			if ( message ) {
				holder.textContent = message;
				holder.hidden = false;

				if ( input ) {
					input.setAttribute( 'aria-invalid', 'true' );
				}
			} else {
				holder.textContent = '';
				holder.hidden = true;

				if ( input ) {
					input.removeAttribute( 'aria-invalid' );
				}
			}
		} );
	};

	/* ---------------------------------------------------------------- *
	 * Google Places autocomplete
	 * ---------------------------------------------------------------- */

	Calculator.prototype.initAutocomplete = function () {
		var self = this;
		var key = CONFIG.googleBrowserKey;

		if ( ! key ) {
			this.setRouteStatus( 'error', I18N.mapsUnavailable );
			return;
		}

		bootstrapMaps( key );

		if ( ! window.google || ! window.google.maps || ! window.google.maps.importLibrary ) {
			this.setRouteStatus( 'error', I18N.mapsUnavailable );
			return;
		}

		window.google.maps.importLibrary( 'places' ).then( function ( places ) {
			[ 'origin', 'destination' ].forEach( function ( which ) {
				self.attachAutocomplete( places, which );
			} );
		} ).catch( function () {
			self.setRouteStatus( 'error', I18N.mapsUnavailable );
		} );
	};

	Calculator.prototype.attachAutocomplete = function ( places, which ) {
		var self = this;
		var wrap = this.root.querySelector( '[data-ddrc-autocomplete="' + which + '"]' );
		var input = this.root.querySelector( '[data-ddrc-address-input="' + which + '"]' );

		if ( ! wrap || ! input ) {
			return;
		}

		var regions = ( CONFIG.regionCodes && CONFIG.regionCodes.length ) ? CONFIG.regionCodes : [ 'us' ];

		/* ---- Preferred: Places API (New) PlaceAutocompleteElement ---- */
		if ( 'function' === typeof places.PlaceAutocompleteElement ) {
			var element;

			try {
				element = new places.PlaceAutocompleteElement( { includedRegionCodes: regions } );
			} catch ( e ) {
				element = null;
			}

			if ( element ) {
				var labelId = input.id + '-label-proxy';
				var label = wrap.parentNode.querySelector( '.ddrc__label' );

				if ( label && ! label.id ) {
					label.id = labelId;
				}

				element.setAttribute( 'aria-labelledby', label ? label.id : '' );
				element.setAttribute( 'aria-describedby', input.getAttribute( 'aria-describedby' ) || '' );
				element.className = 'ddrc__ac-element';

				input.hidden = true;
				input.removeAttribute( 'required' );
				wrap.appendChild( element );

				var onSelect = function ( event ) {
					self.handlePlaceEvent( which, event );
				};

				// `gmp-select` is current; `gmp-placeselect` covers earlier
				// releases of the element.
				element.addEventListener( 'gmp-select', onSelect );
				element.addEventListener( 'gmp-placeselect', onSelect );

				// Native input events are composed, so they cross the shadow
				// boundary: any manual edit invalidates the confirmed place.
				element.addEventListener( 'input', function () {
					self.invalidatePlace( which );
				} );

				element.addEventListener( 'gmp-error', function () {
					self.setRouteStatus( 'error', I18N.mapsUnavailable );
				} );

				return;
			}
		}

		/* ---- Fallback: legacy Autocomplete bound to our own input ---- */
		if ( 'function' !== typeof places.Autocomplete ) {
			this.setRouteStatus( 'error', I18N.mapsUnavailable );
			return;
		}

		var autocomplete = new places.Autocomplete( input, {
			fields: [ 'place_id', 'formatted_address' ],
			componentRestrictions: { country: regions },
			types: [ 'geocode' ]
		} );

		autocomplete.addListener( 'place_changed', function () {
			var place = autocomplete.getPlace();

			if ( place && place.place_id ) {
				input.value = place.formatted_address || input.value;
				self.setPlace( which, place.place_id, place.formatted_address || input.value );
			} else {
				self.invalidatePlace( which );
			}
		} );

		input.addEventListener( 'input', function () {
			if ( input.value !== self.places[ which ].formatted ) {
				self.invalidatePlace( which );
			}
		} );

		// Namespace the globally appended suggestion dropdown.
		window.setTimeout( function () {
			var containers = document.querySelectorAll( '.pac-container' );

			Array.prototype.forEach.call( containers, function ( container ) {
				container.classList.add( 'ddrc-pac' );
			} );
		}, 400 );
	};

	Calculator.prototype.handlePlaceEvent = function ( which, event ) {
		var self = this;
		var place = event.place || null;

		if ( ! place && event.placePrediction && 'function' === typeof event.placePrediction.toPlace ) {
			place = event.placePrediction.toPlace();
		}

		if ( ! place ) {
			this.invalidatePlace( which );
			return;
		}

		var finish = function () {
			if ( place.id ) {
				self.setPlace( which, place.id, place.formattedAddress || '' );
			} else {
				self.invalidatePlace( which );
			}
		};

		if ( 'function' === typeof place.fetchFields ) {
			place.fetchFields( { fields: [ 'id', 'formattedAddress' ] } ).then( finish ).catch( finish );
		} else {
			finish();
		}
	};

	Calculator.prototype.setPlace = function ( which, placeId, formatted ) {
		this.places[ which ] = { id: placeId, formatted: formatted || '' };

		var hidden = this.root.querySelector( '[data-ddrc-place-id="' + which + '"]' );

		if ( hidden ) {
			hidden.value = placeId;
		}

		this.setFieldStatus( which, 'ok', formatted || 'Address selected.' );
		this.maybeRequestRoute();
	};

	Calculator.prototype.invalidatePlace = function ( which ) {
		if ( ! this.places[ which ].id ) {
			return;
		}

		this.places[ which ] = { id: '', formatted: '' };

		var hidden = this.root.querySelector( '[data-ddrc-place-id="' + which + '"]' );

		if ( hidden ) {
			hidden.value = '';
		}

		this.distance = null;
		this.lastRouteKey = '';

		this.setFieldStatus( which, 'error', I18N.selectSuggestion );
		this.clearQuote();
		this.setState( 'waiting', I18N.waitingAddresses );
		this.setRouteStatus( '', I18N.waitingAddresses );
	};

	Calculator.prototype.setFieldStatus = function ( which, state, message ) {
		var el = this.root.querySelector( '[data-ddrc-field-status="' + which + '"]' );

		if ( ! el ) {
			return;
		}

		el.textContent = message;

		if ( state ) {
			el.setAttribute( 'data-state', state );
		} else {
			el.removeAttribute( 'data-state' );
		}
	};

	/* ---------------------------------------------------------------- *
	 * Route lookup - the ONLY billable Google path
	 * ---------------------------------------------------------------- */

	Calculator.prototype.maybeRequestRoute = function () {
		var origin = this.places.origin.id;
		var destination = this.places.destination.id;

		if ( ! origin || ! destination ) {
			this.setState( 'waiting', I18N.waitingAddresses );
			return;
		}

		if ( origin === destination ) {
			this.setRouteStatus( 'error', 'The pickup and delivery addresses must be different.' );
			this.setState( 'error', 'The pickup and delivery addresses must be different.' );
			return;
		}

		var key = origin + '|' + destination;

		// Addresses unchanged: reuse the distance we already have.
		if ( key === this.lastRouteKey && this.distance ) {
			this.refreshQuote();
			return;
		}

		this.requestRoute( origin, destination, key );
	};

	Calculator.prototype.requestRoute = function ( origin, destination, key ) {
		var self = this;

		if ( this.routeController ) {
			this.routeController.abort();
		}

		this.routeController = ( 'undefined' !== typeof AbortController ) ? new AbortController() : null;

		this.setRouteStatus( 'loading', I18N.calculatingRoute );
		this.setState( 'loading', I18N.calculatingRoute );
		this.showAlert( '' );

		restPost(
			'/route',
			{ origin_place_id: origin, destination_place_id: destination },
			this.routeController ? this.routeController.signal : undefined
		).then( function ( data ) {
			self.distance = {
				miles: data.distance.miles,
				display: data.distance.miles_display
			};

			self.lastRouteKey = key;
			self.places.origin.formatted = data.origin.formatted_address || self.places.origin.formatted;
			self.places.destination.formatted = data.destination.formatted_address || self.places.destination.formatted;

			self.setRouteStatus( 'ready', I18N.distanceReady + ' ' + data.distance.miles_display + ' ' + I18N.milesSuffix + '.' );
			self.refreshQuote();
		} ).catch( function ( error ) {
			if ( 'AbortError' === error.name ) {
				return;
			}

			self.distance = null;
			self.lastRouteKey = '';
			self.setRouteStatus( 'error', error.message || I18N.genericError );
			self.setState( 'error', error.message || I18N.genericError );
			self.clearQuote();
		} );
	};

	/* ---------------------------------------------------------------- *
	 * Quote refresh - local mirror first, server authority second
	 * ---------------------------------------------------------------- */

	Calculator.prototype.refreshQuote = function () {
		var self = this;

		if ( ! this.distance ) {
			return;
		}

		var input = this.readInput();
		var errors = this.validateLocal( input );

		if ( Object.keys( errors ).length ) {
			this.clearQuote();
			this.setState( 'error', I18N.requiredFields );
			return;
		}

		// Instant, non-authoritative preview.
		var preview = localQuote( input );

		if ( preview ) {
			this.renderQuote( preview, false );
		}

		this.setState( 'loading', I18N.updating );

		window.clearTimeout( this.quoteTimer );

		this.quoteTimer = window.setTimeout( function () {
			self.fetchQuote( input );
		}, 350 );
	};

	Calculator.prototype.fetchQuote = function ( input ) {
		var self = this;

		if ( this.quoteController ) {
			this.quoteController.abort();
		}

		this.quoteController = ( 'undefined' !== typeof AbortController ) ? new AbortController() : null;

		var payload = {
			origin_place_id: this.places.origin.id,
			destination_place_id: this.places.destination.id,
			delivery_type: input.delivery_type,
			weight_lbs: input.weight_lbs,
			date: input.date,
			time: input.time,
			urgent: input.urgent,
			wait_minutes: input.wait_minutes
		};

		restPost( '/quote', payload, this.quoteController ? this.quoteController.signal : undefined )
			.then( function ( data ) {
				self.quote = data.quote;
				self.renderQuote( data.quote, true );
				self.setState( 'ready', I18N.quoteReady );
				self.showAlert( '' );
			} )
			.catch( function ( error ) {
				if ( 'AbortError' === error.name ) {
					return;
				}

				if ( error.fieldErrors ) {
					self.showFieldErrors( error.fieldErrors );
				}

				self.quote = null;
				self.setState( 'error', error.message || I18N.genericError );
				self.showAlert( error.message || I18N.genericError );
				self.setCtaEnabled( false );
			} );
	};

	/* ---------------------------------------------------------------- *
	 * Rendering
	 * ---------------------------------------------------------------- */

	Calculator.prototype.renderQuote = function ( quote, authoritative ) {
		this.renderMeta( quote );
		this.renderLines( quote.line_items || [] );

		if ( this.totalWrap ) {
			this.totalWrap.hidden = false;
		}

		if ( this.totalEl ) {
			this.totalEl.textContent = quote.formatted.total;
		}

		this.summary.setAttribute( 'data-authoritative', authoritative ? '1' : '0' );
		this.setCtaEnabled( authoritative );
	};

	Calculator.prototype.renderMeta = function ( quote ) {
		if ( ! this.metaEl ) {
			return;
		}

		this.metaEl.hidden = false;

		var set = function ( selector, value ) {
			var el = this.metaEl.querySelector( selector );

			if ( el ) {
				el.textContent = value;
			}
		}.bind( this );

		set( '[data-ddrc-meta-type]', quote.delivery_type_label );
		set( '[data-ddrc-meta-origin]', this.places.origin.formatted || '—' );
		set( '[data-ddrc-meta-destination]', this.places.destination.formatted || '—' );
		set( '[data-ddrc-meta-distance]', quote.distance.miles_display + ' ' + I18N.milesSuffix );

		var premiumRow = this.metaEl.querySelector( '[data-ddrc-meta-premium-row]' );
		var premiumEl = this.metaEl.querySelector( '[data-ddrc-meta-premium]' );

		if ( premiumRow && premiumEl ) {
			if ( quote.flags.premium_mileage ) {
				var label = [];

				if ( quote.flags.is_weekend ) {
					label.push( 'Weekend' );
				}

				if ( quote.flags.is_holiday ) {
					label.push( quote.flags.holiday_name || 'Holiday' );
				}

				premiumEl.textContent = label.join( ' + ' ) + ' rate';
				premiumRow.hidden = false;
			} else {
				premiumRow.hidden = true;
			}
		}
	};

	Calculator.prototype.renderLines = function ( items ) {
		if ( ! this.linesEl ) {
			return;
		}

		this.linesEl.textContent = '';

		items.forEach( function ( item ) {
			var row = document.createElement( 'div' );
			row.className = 'ddrc__line';

			var label = document.createElement( 'span' );
			label.className = 'ddrc__line-label';
			label.textContent = item.label;

			if ( item.note ) {
				var note = document.createElement( 'span' );
				note.className = 'ddrc__line-note';
				note.textContent = item.note;
				label.appendChild( note );
			}

			var value = document.createElement( 'span' );
			value.className = 'ddrc__line-value';
			value.textContent = item.formatted;

			row.appendChild( label );
			row.appendChild( value );
			this.linesEl.appendChild( row );
		}, this );
	};

	Calculator.prototype.clearQuote = function () {
		this.quote = null;

		if ( this.linesEl ) {
			this.linesEl.textContent = '';
		}

		if ( this.totalWrap ) {
			this.totalWrap.hidden = true;
		}

		if ( this.metaEl ) {
			this.metaEl.hidden = true;
		}

		this.setCtaEnabled( false );
	};

	Calculator.prototype.setState = function ( state, message ) {
		if ( this.stateEl ) {
			this.stateEl.setAttribute( 'data-state', state );
		}

		if ( this.stateText ) {
			this.stateText.textContent = message;
		}
	};

	Calculator.prototype.setRouteStatus = function ( state, message ) {
		if ( ! this.routeStatus ) {
			return;
		}

		this.routeStatus.textContent = message;

		if ( state ) {
			this.routeStatus.setAttribute( 'data-state', state );
		} else {
			this.routeStatus.removeAttribute( 'data-state' );
		}
	};

	Calculator.prototype.showAlert = function ( message ) {
		if ( ! this.alertEl ) {
			return;
		}

		if ( message ) {
			this.alertEl.textContent = message;
			this.alertEl.hidden = false;
		} else {
			this.alertEl.textContent = '';
			this.alertEl.hidden = true;
		}
	};

	Calculator.prototype.setCtaEnabled = function ( enabled ) {
		if ( ! this.cta ) {
			return;
		}

		this.cta.disabled = ! enabled;
		this.cta.setAttribute( 'aria-disabled', enabled ? 'false' : 'true' );
	};

	/* ---------------------------------------------------------------- *
	 * Modal
	 * ---------------------------------------------------------------- */

	Calculator.prototype.bindModal = function () {
		var self = this;

		if ( ! this.modal || ! this.cta ) {
			return;
		}

		this.requestForm = this.modal.querySelector( '[data-ddrc-request-form]' );
		this.requestAlert = this.modal.querySelector( '[data-ddrc-request-alert]' );
		this.requestSuccess = this.modal.querySelector( '[data-ddrc-request-success]' );

		this.cta.addEventListener( 'click', function () {
			self.openModal();
		} );

		Array.prototype.forEach.call( this.modal.querySelectorAll( '[data-ddrc-modal-close]' ), function ( button ) {
			button.addEventListener( 'click', function () {
				self.closeModal();
			} );
		} );

		this.modal.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				event.preventDefault();
				self.closeModal();
				return;
			}

			if ( 'Tab' === event.key ) {
				self.trapFocus( event );
			}
		} );

		// Keep the modal's wait-time field and the calculator in sync.
		var modalWait = this.modal.querySelector( '[data-ddrc-request-wait]' );
		var mainWait = this.form.querySelector( '[data-ddrc-input="wait_minutes"]' );

		if ( modalWait && mainWait ) {
			modalWait.addEventListener( 'input', function () {
				mainWait.value = modalWait.value;
				self.refreshQuote();
				self.renderModalQuote();
			} );
		}

		if ( this.requestForm ) {
			this.requestForm.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				self.submitRequest();
			} );
		}
	};

	Calculator.prototype.openModal = function () {
		if ( ! this.modal || ! this.quote ) {
			return;
		}

		this.lastTrigger = document.activeElement;

		// Prefill from the calculator.
		var mainWait = this.form.querySelector( '[data-ddrc-input="wait_minutes"]' );
		var modalWait = this.modal.querySelector( '[data-ddrc-request-wait]' );

		if ( mainWait && modalWait ) {
			modalWait.value = mainWait.value;
		}

		var pickup = this.modal.querySelector( '[name="pickup_address"]' );
		var dropoff = this.modal.querySelector( '[name="delivery_address"]' );
		var pickupDate = this.modal.querySelector( '[name="pickup_date"]' );
		var pickupTime = this.modal.querySelector( '[name="pickup_time"]' );
		var dateEl = this.form.querySelector( '[data-ddrc-input="date"]' );
		var timeEl = this.form.querySelector( '[data-ddrc-input="time"]' );

		if ( pickup && ! pickup.value ) {
			pickup.value = this.places.origin.formatted;
		}

		if ( dropoff && ! dropoff.value ) {
			dropoff.value = this.places.destination.formatted;
		}

		if ( pickupDate && ! pickupDate.value && dateEl ) {
			pickupDate.value = dateEl.value;
		}

		if ( pickupTime && ! pickupTime.value && timeEl ) {
			pickupTime.value = timeEl.value;
		}

		this.renderModalQuote();

		this.modal.hidden = false;
		lockPageScroll();

		var first = this.modal.querySelector( 'input:not([type="hidden"]):not([tabindex="-1"]), select, textarea, button' );

		if ( first ) {
			first.focus();
		}
	};

	Calculator.prototype.closeModal = function () {
		if ( ! this.modal ) {
			return;
		}

		this.modal.hidden = true;
		unlockPageScroll();

		if ( this.lastTrigger && 'function' === typeof this.lastTrigger.focus ) {
			this.lastTrigger.focus();
		}
	};

	Calculator.prototype.trapFocus = function ( event ) {
		var dialog = this.modal.querySelector( '[data-ddrc-modal-dialog]' );

		if ( ! dialog ) {
			return;
		}

		// `:not([tabindex="-1"])` everywhere keeps the honeypot out of the
		// tab order without display:none, which would stop bots filling it.
		var focusable = dialog.querySelectorAll(
			'a[href]:not([tabindex="-1"]), button:not([disabled]):not([tabindex="-1"]), ' +
			'input:not([type="hidden"]):not([disabled]):not([tabindex="-1"]), ' +
			'select:not([disabled]):not([tabindex="-1"]), textarea:not([disabled]):not([tabindex="-1"])'
		);

		var visible = Array.prototype.filter.call( focusable, function ( el ) {
			return null !== el.offsetParent;
		} );

		if ( ! visible.length ) {
			return;
		}

		var first = visible[ 0 ];
		var last = visible[ visible.length - 1 ];

		if ( event.shiftKey && document.activeElement === first ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && document.activeElement === last ) {
			event.preventDefault();
			first.focus();
		}
	};

	Calculator.prototype.renderModalQuote = function () {
		var holder = this.modal ? this.modal.querySelector( '[data-ddrc-modal-quote]' ) : null;

		if ( ! holder || ! this.quote ) {
			return;
		}

		holder.textContent = '';

		var heading = document.createElement( 'div' );
		heading.textContent = this.quote.delivery_type_label + ' — ' + this.quote.distance.miles_display + ' ' + I18N.milesSuffix;
		holder.appendChild( heading );

		var total = document.createElement( 'div' );
		total.className = 'ddrc-modal__quote-total';

		var label = document.createElement( 'span' );
		label.textContent = I18N.estimateLabel;

		var value = document.createElement( 'span' );
		value.textContent = this.quote.formatted.total;

		total.appendChild( label );
		total.appendChild( value );
		holder.appendChild( total );

		var note = document.createElement( 'p' );
		note.className = 'ddrc__help';
		note.textContent = CONFIG.disclaimer || '';
		holder.appendChild( note );
	};

	/* ---------------------------------------------------------------- *
	 * Request submission
	 * ---------------------------------------------------------------- */

	Calculator.prototype.submitRequest = function () {
		var self = this;

		if ( this.submitting || ! this.requestForm ) {
			return;
		}

		var button = this.requestForm.querySelector( '[data-ddrc-request-submit]' );
		var input = this.readInput();

		var payload = {
			origin_place_id: this.places.origin.id,
			destination_place_id: this.places.destination.id,
			delivery_type: input.delivery_type,
			weight_lbs: input.weight_lbs,
			date: input.date,
			time: input.time,
			urgent: input.urgent,
			wait_minutes: input.wait_minutes
		};

		var fields = this.requestForm.querySelectorAll( '[name]' );

		Array.prototype.forEach.call( fields, function ( field ) {
			if ( 'checkbox' === field.type ) {
				payload[ field.name ] = field.checked ? 1 : 0;
			} else {
				payload[ field.name ] = field.value;
			}
		} );

		// The modal's own wait field is authoritative for the submission.
		payload.wait_minutes = input.wait_minutes;

		this.submitting = true;

		if ( button ) {
			button.setAttribute( 'data-busy', '1' );
			button.disabled = true;
		}

		this.showRequestAlert( I18N.submitting, false );

		restPost( '/request', payload ).then( function ( data ) {
			self.showRequestAlert( '', false );

			if ( self.requestForm ) {
				self.requestForm.hidden = true;
			}

			if ( self.requestSuccess ) {
				var message = self.requestSuccess.querySelector( '[data-ddrc-request-success-message]' );

				if ( message ) {
					message.textContent = data.reference
						? data.message + ' (' + data.reference + ')'
						: data.message;
				}

				self.requestSuccess.hidden = false;
			}
		} ).catch( function ( error ) {
			self.submitting = false;

			if ( button ) {
				button.removeAttribute( 'data-busy' );
				button.disabled = false;
			}

			self.showRequestErrors( error.fieldErrors || {} );
			self.showRequestAlert( error.message || I18N.genericError, true );
		} );
	};

	Calculator.prototype.showRequestAlert = function ( message, isError ) {
		if ( ! this.requestAlert ) {
			return;
		}

		if ( message ) {
			this.requestAlert.textContent = message;
			this.requestAlert.hidden = false;
			this.requestAlert.setAttribute( 'data-error', isError ? '1' : '0' );
		} else {
			this.requestAlert.textContent = '';
			this.requestAlert.hidden = true;
		}
	};

	Calculator.prototype.showRequestErrors = function ( errors ) {
		if ( ! this.requestForm ) {
			return;
		}

		var holders = this.requestForm.querySelectorAll( '[data-ddrc-request-error]' );
		var firstInvalid = null;

		Array.prototype.forEach.call( holders, function ( holder ) {
			var field = holder.getAttribute( 'data-ddrc-request-error' );
			var input = this.requestForm.querySelector( '[name="' + field + '"]' );
			var message = errors[ field ];

			if ( message ) {
				holder.textContent = message;
				holder.hidden = false;

				if ( input ) {
					input.setAttribute( 'aria-invalid', 'true' );

					if ( ! firstInvalid ) {
						firstInvalid = input;
					}
				}
			} else {
				holder.textContent = '';
				holder.hidden = true;

				if ( input ) {
					input.removeAttribute( 'aria-invalid' );
				}
			}
		}, this );

		if ( firstInvalid ) {
			firstInvalid.focus();
		}
	};

	/* =====================================================================
	 * Test seam
	 *
	 * Exposes the pure pricing mirror so tests/test-js-parity.js can assert
	 * it against the authoritative PHP engine. Nothing in the UI reads this.
	 * ================================================================== */

	window.DDRC_INTERNALS = {
		localQuote: localQuote,
		isOffHours: isOffHours,
		roundCents: roundCents,
		formatCents: formatCents
	};

	/* =====================================================================
	 * Boot
	 * ================================================================== */

	function init() {
		var roots = document.querySelectorAll( '[data-ddrc-root][data-configured="1"]' );

		Array.prototype.forEach.call( roots, function ( root ) {
			if ( root.getAttribute( 'data-ddrc-ready' ) ) {
				return;
			}

			root.setAttribute( 'data-ddrc-ready', '1' );

			try {
				new Calculator( root );
			} catch ( e ) {
				if ( window.console && window.console.error ) {
					window.console.error( 'Danport calculator failed to start.', e );
				}
			}
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );

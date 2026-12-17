/**
 * JavaScript <-> PHP pricing parity test.
 *
 *     node tests/test-js-parity.js
 *
 * The browser shows an instant preview computed in JavaScript, but the PHP
 * pricing engine is the only authority. This test proves the two agree, so a
 * customer never sees a preview figure that the server then contradicts.
 *
 * Requires PHP on PATH. Node is a DEV dependency only -- the plugin itself
 * never needs Node at runtime.
 */
'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const { execFileSync } = require( 'child_process' );

const PLUGIN_DIR = path.resolve( __dirname, '..' );

/* -------------------------------------------------------------------------
 * The same defaults the PHP Settings class seeds.
 * ---------------------------------------------------------------------- */

const TYPES = [
	{ key: 'auto_parts', label: 'Auto Parts', baseCents: 2000, perMileCents: 175, includedMiles: 5 },
	{ key: 'packages', label: 'Packages', baseCents: 2500, perMileCents: 225, includedMiles: 0 },
	{ key: 'floral', label: 'Floral', baseCents: 2500, perMileCents: 200, includedMiles: 0 },
	{ key: 'deadlines', label: 'Deadlines & Arrangements', baseCents: 3000, perMileCents: 250, includedMiles: 0 },
	{ key: 'medical', label: 'Medical', baseCents: 3500, perMileCents: 250, includedMiles: 0 },
	{ key: 'specimen', label: 'Specimen', baseCents: 4500, perMileCents: 300, includedMiles: 0 }
];

const WEIGHT_RULES = [
	{ label: '0-50 lbs', minLbs: 0, maxLbs: 50, chargeCents: 0, types: [] },
	{ label: '51-100 lbs', minLbs: 50.01, maxLbs: 100, chargeCents: 500, types: [] },
	{ label: '100+ lbs', minLbs: 100.01, maxLbs: null, chargeCents: 1500, types: [ 'medical', 'specimen' ] }
];

const HOLIDAYS = [
	{ name: 'Christmas Day', date: '2026-12-25', annual: true },
	{ name: 'Company Day', date: '2026-09-19', annual: false }
];

const PRICING = {
	types: TYPES,
	weightRules: WEIGHT_RULES,
	holidays: HOLIDAYS,
	activeStart: '08:00',
	activeEnd: '17:00',
	weekendHolidayPerMileCents: 350,
	weekendRespectsIncluded: false,
	offHoursPercent: 40,
	offHoursFixedCents: 2000,
	urgencyPercent: 25,
	waitGraceMinutes: 10,
	waitRateCentsPerMinute: 100
};

/* PHP-side equivalents of the JS config above. */
const PHP_SETTINGS = {
	weight_rules: WEIGHT_RULES.map( ( r ) => ( {
		label: r.label,
		min_lbs: r.minLbs,
		max_lbs: null === r.maxLbs ? '' : r.maxLbs,
		charge_cents: r.chargeCents,
		types: r.types,
		enabled: true
	} ) ),
	holidays: HOLIDAYS
};

/* -------------------------------------------------------------------------
 * Load the plugin's front-end module in a minimal fake DOM.
 * ---------------------------------------------------------------------- */

function loadCalculator() {
	const noop = () => {};

	global.window = { DDRC_CONFIG: { currencySymbol: '$', pricing: PRICING, i18n: {} } };
	global.document = {
		readyState: 'complete',
		querySelectorAll: () => [],
		querySelector: () => null,
		addEventListener: noop,
		createElement: () => ( { style: {}, setAttribute: noop, appendChild: noop, classList: { add: noop } } ),
		head: { append: noop },
		documentElement: { style: {} }
	};
	global.fetch = () => Promise.reject( new Error( 'network disabled in tests' ) );
	global.AbortController = function () { this.abort = noop; this.signal = null; };

	const source = fs.readFileSync( path.join( PLUGIN_DIR, 'assets/js/calculator.js' ), 'utf8' );

	// eslint-disable-next-line no-new-func
	new Function( 'window', 'document', 'fetch', 'AbortController', source )(
		global.window, global.document, global.fetch, global.AbortController
	);

	if ( ! global.window.DDRC_INTERNALS ) {
		throw new Error( 'calculator.js did not expose its pricing mirror.' );
	}

	return global.window.DDRC_INTERNALS;
}

/* -------------------------------------------------------------------------
 * Scenarios: every branch of the calculation order.
 * ---------------------------------------------------------------------- */

const SCENARIOS = [];

const dates = {
	weekday: '2026-09-16',        // Wednesday
	saturday: '2026-09-19',       // Saturday AND a configured holiday
	sunday: '2026-09-20',         // Sunday
	weekdayHoliday: '2026-12-25', // Friday, annual holiday
	plainWeekday: '2026-09-17'    // Thursday
};

const times = [ '08:00', '10:30', '16:59', '17:00', '19:00', '23:45', '03:15' ];
const weights = [ 1, 25, 50, 50.01, 75, 100, 100.01, 250, 4200 ];
const waits = [ 0, 5, 10, 11, 25, 180 ];
const distances = [ 0.4, 3, 5, 5.1, 8, 10, 18.435, 47.62, 133.7 ];

let i = 0;

for ( const type of TYPES ) {
	for ( const dateKey of Object.keys( dates ) ) {
		for ( const urgent of [ false, true ] ) {
			SCENARIOS.push( {
				delivery_type: type.key,
				miles: distances[ i % distances.length ],
				weight_lbs: weights[ i % weights.length ],
				date: dates[ dateKey ],
				time: times[ i % times.length ],
				urgent: urgent,
				wait_minutes: waits[ i % waits.length ]
			} );
			i++;
		}
	}
}

// Plus every documented worked example, verbatim.
SCENARIOS.push(
	{ delivery_type: 'auto_parts', miles: 3, weight_lbs: 10, date: dates.plainWeekday, time: '10:00', urgent: false, wait_minutes: 0 },
	{ delivery_type: 'auto_parts', miles: 8, weight_lbs: 10, date: dates.plainWeekday, time: '10:00', urgent: false, wait_minutes: 0 },
	{ delivery_type: 'packages', miles: 10, weight_lbs: 10, date: dates.plainWeekday, time: '10:00', urgent: false, wait_minutes: 0 },
	{ delivery_type: 'packages', miles: 10, weight_lbs: 10, date: dates.sunday, time: '10:00', urgent: false, wait_minutes: 0 },
	{ delivery_type: 'packages', miles: 10, weight_lbs: 10, date: dates.saturday, time: '19:00', urgent: true, wait_minutes: 25 },
	{ delivery_type: 'medical', miles: 18.5, weight_lbs: 75, date: dates.plainWeekday, time: '19:00', urgent: true, wait_minutes: 18 }
);

/* -------------------------------------------------------------------------
 * Run both engines and compare.
 * ---------------------------------------------------------------------- */

function runPhp( scenarios ) {
	const job = JSON.stringify( { settings: PHP_SETTINGS, scenarios: scenarios } );

	const stdout = execFileSync( 'php', [ path.join( PLUGIN_DIR, 'tests/php-engine-cli.php' ) ], {
		input: job,
		encoding: 'utf8',
		maxBuffer: 32 * 1024 * 1024
	} );

	return JSON.parse( stdout );
}

function main() {
	const internals = loadCalculator();
	const php = runPhp( SCENARIOS );

	let passed = 0;
	const failures = [];

	SCENARIOS.forEach( ( scenario, index ) => {
		const expected = php[ index ];
		const actual = internals.localQuote( scenario );
		const label = `${ scenario.delivery_type } ${ scenario.miles }mi ${ scenario.weight_lbs }lb ${ scenario.date } ${ scenario.time }` +
			`${ scenario.urgent ? ' urgent' : '' } wait=${ scenario.wait_minutes }`;

		if ( ! actual ) {
			failures.push( `${ label }: the JS mirror produced no quote` );
			return;
		}

		if ( actual.cents.total !== expected.cents.total ) {
			failures.push( `${ label }: total JS=${ actual.cents.total } PHP=${ expected.cents.total }` );
			return;
		}

		const jsKeys = actual.line_items.map( ( item ) => item.key ).join( ',' );
		const phpKeys = expected.line_items.map( ( item ) => item.key ).join( ',' );

		if ( jsKeys !== phpKeys ) {
			failures.push( `${ label }: line items JS=[${ jsKeys }] PHP=[${ phpKeys }]` );
			return;
		}

		for ( let n = 0; n < actual.line_items.length; n++ ) {
			if ( actual.line_items[ n ].cents !== expected.line_items[ n ].cents ) {
				failures.push(
					`${ label }: line "${ actual.line_items[ n ].key }" JS=${ actual.line_items[ n ].cents } PHP=${ expected.line_items[ n ].cents }`
				);
				return;
			}

			if ( actual.line_items[ n ].formatted !== expected.line_items[ n ].formatted ) {
				failures.push(
					`${ label }: format "${ actual.line_items[ n ].key }" JS=${ actual.line_items[ n ].formatted } PHP=${ expected.line_items[ n ].formatted }`
				);
				return;
			}
		}

		const flagKeys = [ 'is_weekend', 'is_holiday', 'premium_mileage', 'is_off_hours', 'is_urgent' ];

		for ( const key of flagKeys ) {
			if ( actual.flags[ key ] !== expected.flags[ key ] ) {
				failures.push( `${ label }: flag ${ key } JS=${ actual.flags[ key ] } PHP=${ expected.flags[ key ] }` );
				return;
			}
		}

		passed++;
	} );

	console.log( `\nJS <-> PHP pricing parity\n-------------------------` );
	console.log( `Scenarios compared: ${ SCENARIOS.length }` );
	console.log( `Matching:           ${ passed }` );

	if ( failures.length ) {
		console.log( `\nMISMATCHES (${ failures.length }):` );
		failures.slice( 0, 25 ).forEach( ( f ) => console.log( '  - ' + f ) );

		if ( failures.length > 25 ) {
			console.log( `  ... and ${ failures.length - 25 } more` );
		}

		process.exit( 1 );
	}

	console.log( '\nALL SCENARIOS MATCH' );
	process.exit( 0 );
}

main();

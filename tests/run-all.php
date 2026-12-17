<?php
/**
 * Run every test suite.
 *
 *     php tests/run-all.php
 *
 * The two PHP suites always run. The JavaScript parity suite runs only when
 * Node is available -- Node is a development convenience, never a runtime
 * requirement for the plugin.
 *
 * @package Danport\DeliveryCalculator
 */

declare( strict_types = 1 );

$dir  = __DIR__;
$php  = PHP_BINARY;
$fail = 0;

$suites = array(
	'Pricing engine (unit)' => array( $php, $dir . '/test-pricing-engine.php' ),
	'WordPress integration' => array( $php, $dir . '/test-integration.php' ),
);

foreach ( $suites as $name => $command ) {
	echo "\n" . str_repeat( '#', 70 ) . "\n# " . $name . "\n" . str_repeat( '#', 70 ) . "\n";

	$escaped = array_map( 'escapeshellarg', $command );

	passthru( implode( ' ', $escaped ), $status );

	if ( 0 !== $status ) {
		$fail = 1;
	}
}

echo "\n" . str_repeat( '#', 70 ) . "\n# JavaScript <-> PHP pricing parity\n" . str_repeat( '#', 70 ) . "\n";

$node_check = 0;
exec( 'node --version 2>&1', $node_out, $node_check );

if ( 0 !== $node_check ) {
	echo "SKIPPED: Node is not installed. This suite is optional.\n";
} else {
	passthru( 'node ' . escapeshellarg( $dir . '/test-js-parity.js' ), $status );

	if ( 0 !== $status ) {
		$fail = 1;
	}
}

echo "\n" . str_repeat( '=', 70 ) . "\n";
echo 0 === $fail ? "ALL SUITES PASSED\n" : "ONE OR MORE SUITES FAILED\n";

exit( $fail );

<?php
/**
 * WP SMTP security smoke tests.
 *
 * Run inside a bootstrapped WordPress installation with:
 * wp eval-file tests/security-smoke.php
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WP_SMTP' ) ) {
	fwrite( STDERR, "WordPress and WP SMTP must be loaded before running these tests.\n" );
	exit( 1 );
}

$plugin = new WP_SMTP();
$class  = new ReflectionClass( $plugin );

$invoke = static function ( $method, $arguments = array() ) use ( $class, $plugin ) {
	$reflection = $class->getMethod( $method );
	$reflection->setAccessible( true );
	return $reflection->invokeArgs( $plugin, $arguments );
};

$assert = static function ( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: " . $message . "\n" );
		exit( 1 );
	}
	echo "PASS: " . $message . "\n";
};

$secret = 'wp-smtp-security-test-' . wp_generate_password( 24, false, false );
$cipher = $invoke( 'encrypt_password', array( $secret ) );

$assert( is_string( $cipher ) && 0 === strpos( $cipher, 'enc:v2:' ), 'new credentials use the versioned GCM format' );
$assert( $secret !== $cipher && false === strpos( $cipher, $secret ), 'stored ciphertext does not contain the plaintext password' );
$assert( $secret === $invoke( 'decrypt_password', array( $cipher ) ), 'GCM ciphertext decrypts to the original password' );

$payload = base64_decode( substr( $cipher, strlen( 'enc:v2:' ) ), true );
$payload[ strlen( $payload ) - 1 ] = chr( ord( $payload[ strlen( $payload ) - 1 ] ) ^ 1 );
$tampered = 'enc:v2:' . base64_encode( $payload );
$assert( false === $invoke( 'decrypt_password', array( $tampered ) ), 'tampered GCM ciphertext is rejected' );

$legacy_iv = random_bytes( 16 );
$legacy_key = hash( 'sha256', wp_salt( 'auth' ), true );
$legacy_data = openssl_encrypt( $secret, 'aes-256-cbc', $legacy_key, OPENSSL_RAW_DATA, $legacy_iv );
$legacy_value = 'enc:' . base64_encode( $legacy_iv . $legacy_data );
$assert( $secret === $invoke( 'decrypt_password', array( $legacy_value ) ), 'legacy CBC credentials remain readable for migration' );
$assert( $secret === $invoke( 'decrypt_password', array( $secret ) ), 'legacy plaintext credentials remain readable for migration' );

$option_name = 'wp_smtp_settings';
$original = get_option( $option_name, false );

update_option( $option_name, array( 'password' => $legacy_value ), false );
$migrated_legacy = $invoke( 'get_smtp_password', array( $legacy_value ) );
$migrated_options = get_option( $option_name, array() );
$assert( $secret === $migrated_legacy, 'legacy CBC password remains usable during migration' );
$assert( isset( $migrated_options['password'] ) && 0 === strpos( $migrated_options['password'], 'enc:v2:' ), 'legacy CBC ciphertext is replaced with GCM ciphertext' );

update_option( $option_name, array( 'password' => $secret ), false );
$migrated_plaintext = $invoke( 'get_smtp_password', array( $secret ) );
$migrated_options = get_option( $option_name, array() );
$assert( $secret === $migrated_plaintext, 'legacy plaintext password remains usable during migration' );
$assert( isset( $migrated_options['password'] ) && 0 === strpos( $migrated_options['password'], 'enc:v2:' ), 'legacy plaintext is replaced in the options table with GCM ciphertext' );

if ( false === $original ) {
	delete_option( $option_name );
} else {
	update_option( $option_name, $original, false );
}

echo "All WP SMTP security smoke tests passed.\n";

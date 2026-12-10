<?php
/**
 * Plugin Name: WP SMTP
 * Description: Configure WordPress email delivery through your own SMTP server.
 * Version: 1.1.3
 * Author: Mariusz Jarota
 * Author URI: https://www.mariuszjarota.pl
 * Requires at least: 7.1.5
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: wp-smtp
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_SMTP {
	const OPTION_NAME = 'wp_smtp_settings';
	const PAGE_SLUG   = 'wp-smtp';
	const ENCRYPTION_PREFIX = 'enc:v2:';
	const LEGACY_ENCRYPTION_PREFIX = 'enc:';

	/** @var array<string,mixed> */
	private $settings = array();

	public function __construct() {
		$this->settings = wp_parse_args( get_option( self::OPTION_NAME, array() ), $this->defaults() );

		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'phpmailer_init', array( $this, 'configure_phpmailer' ), 10, 1 );
		add_action( 'admin_post_wp_smtp_send_test', array( $this, 'send_test_email' ) );
		add_action( 'admin_notices', array( $this, 'render_test_notice' ) );
		add_action( 'admin_notices', array( $this, 'render_security_notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'plugin_action_links' ) );
	}

	private function defaults() {
		return array(
			'host'       => '',
			'port'       => 587,
			'encryption' => 'tls',
			'auth'       => 1,
			'username'   => '',
			'password'   => '',
			'from_email' => get_option( 'admin_email' ),
			'from_name'  => get_bloginfo( 'name' ),
			'force_from' => 1,
		);
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'wp-smtp', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}

	public function register_menu() {
		add_options_page(
			__( 'WP SMTP', 'wp-smtp' ),
			__( 'WP SMTP', 'wp-smtp' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'wp_smtp_settings_group',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => $this->defaults(),
			)
		);
	}

	public function sanitize_settings( $input ) {
		$input      = is_array( $input ) ? $input : array();
		$previous   = wp_parse_args( get_option( self::OPTION_NAME, array() ), $this->defaults() );
		$host       = isset( $input['host'] ) ? sanitize_text_field( wp_unslash( $input['host'] ) ) : '';
		$port       = isset( $input['port'] ) ? absint( $input['port'] ) : 587;
		$from       = isset( $input['from_email'] ) ? sanitize_email( wp_unslash( $input['from_email'] ) ) : '';
		$encryption = isset( $input['encryption'] ) ? sanitize_key( $input['encryption'] ) : 'tls';

		if ( ! in_array( $encryption, array( 'none', 'ssl', 'tls' ), true ) ) {
			$encryption = 'tls';
		}

		$password = isset( $input['password'] ) ? (string) wp_unslash( $input['password'] ) : '';
		if ( '' === $password ) {
			$password = $previous['password'];
		} else {
			$encrypted_password = $this->encrypt_password( $password );
			if ( false === $encrypted_password ) {
				add_settings_error(
					self::OPTION_NAME,
					'wp_smtp_encryption_unavailable',
					__( 'The SMTP password was not saved because secure encryption is unavailable. Enable the PHP OpenSSL extension and try again.', 'wp-smtp' ),
					'error'
				);
				$password = $previous['password'];
			} else {
				$password = $encrypted_password;
			}
		}

		return array(
			'host'       => $host,
			'port'       => ( $port >= 1 && $port <= 65535 ) ? $port : 587,
			'encryption' => $encryption,
			'auth'       => ! empty( $input['auth'] ) ? 1 : 0,
			'username'   => isset( $input['username'] ) ? sanitize_text_field( wp_unslash( $input['username'] ) ) : '',
			'password'   => $password,
			'from_email' => $from,
			'from_name'  => isset( $input['from_name'] ) ? sanitize_text_field( wp_unslash( $input['from_name'] ) ) : '',
			'force_from' => ! empty( $input['force_from'] ) ? 1 : 0,
		);
	}

	/**
	 * Derive a fixed-length key from a site-specific secret.
	 *
	 * Define WP_SMTP_ENCRYPTION_KEY in wp-config.php to keep credentials
	 * decryptable when WordPress authentication salts are rotated.
	 *
	 * @return string|false
	 */
	private function encryption_key() {
		$secret = '';

		if ( defined( 'WP_SMTP_ENCRYPTION_KEY' ) && is_string( WP_SMTP_ENCRYPTION_KEY ) ) {
			$secret = WP_SMTP_ENCRYPTION_KEY;
		} else {
			$secret = wp_salt( 'auth' );
		}

		if ( ! is_string( $secret ) || strlen( $secret ) < 32 || ! function_exists( 'hash_hkdf' ) ) {
			return false;
		}

		return hash_hkdf( 'sha256', $secret, 32, 'wp-smtp-password-encryption-v2', 'wp-smtp' );
	}

	/**
	 * Encrypt a password using authenticated AES-256-GCM.
	 *
	 * @param string $password Plaintext password.
	 * @return string|false Versioned, base64-encoded payload or false on failure.
	 */
	private function encrypt_password( $password ) {
		if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'random_bytes' ) ) {
			return false;
		}

		$key = $this->encryption_key();
		if ( false === $key ) {
			return false;
		}

		try {
			$iv = random_bytes( 12 );
		} catch ( Exception $exception ) {
			return false;
		}

		$tag       = '';
		$ciphertext = openssl_encrypt( $password, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
		if ( false === $ciphertext || 16 !== strlen( $tag ) ) {
			return false;
		}

		return self::ENCRYPTION_PREFIX . base64_encode( $iv . $tag . $ciphertext );
	}

	/**
	 * Decrypt current or legacy credentials.
	 *
	 * Legacy CBC and plaintext values are accepted only to migrate existing
	 * installations. New credentials are never stored without encryption.
	 *
	 * @param string $stored Stored password.
	 * @return string|false Plaintext password or false when decryption fails.
	 */
	private function decrypt_password( $stored ) {
		$stored = (string) $stored;

		if ( 0 === strpos( $stored, self::ENCRYPTION_PREFIX ) ) {
			if ( ! function_exists( 'openssl_decrypt' ) ) {
				return false;
			}

			$payload = base64_decode( substr( $stored, strlen( self::ENCRYPTION_PREFIX ) ), true );
			if ( false === $payload || strlen( $payload ) < 29 ) {
				return false;
			}

			$key = $this->encryption_key();
			if ( false === $key ) {
				return false;
			}

			$iv         = substr( $payload, 0, 12 );
			$tag        = substr( $payload, 12, 16 );
			$ciphertext = substr( $payload, 28 );

			$plaintext = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return false === $plaintext ? false : $plaintext;
		}

		if ( 0 === strpos( $stored, self::LEGACY_ENCRYPTION_PREFIX ) ) {
			if ( ! function_exists( 'openssl_decrypt' ) ) {
				return false;
			}

			$payload = base64_decode( substr( $stored, strlen( self::LEGACY_ENCRYPTION_PREFIX ) ), true );
			if ( false === $payload || strlen( $payload ) <= 16 ) {
				return false;
			}

			$iv   = substr( $payload, 0, 16 );
			$data = substr( $payload, 16 );
			$key  = hash( 'sha256', wp_salt( 'auth' ), true );

			$plaintext = openssl_decrypt( $data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
			return false === $plaintext ? false : $plaintext;
		}

		// Backward compatibility for installations that stored plaintext before encryption.
		return $stored;
	}

	/**
	 * Read a stored password and transparently migrate legacy values to GCM.
	 *
	 * @param string $stored Stored password.
	 * @return string Plaintext password, or an empty string if it cannot be read.
	 */
	private function get_smtp_password( $stored ) {
		$stored = (string) $stored;
		if ( '' === $stored ) {
			return '';
		}

		$plaintext = $this->decrypt_password( $stored );
		if ( false === $plaintext ) {
			return '';
		}

		if ( 0 !== strpos( $stored, self::ENCRYPTION_PREFIX ) ) {
			$encrypted = $this->encrypt_password( $plaintext );
			if ( false !== $encrypted ) {
				$options = get_option( self::OPTION_NAME, array() );
				if ( ! is_array( $options ) ) {
					$options = array();
				}
				$options['password'] = $encrypted;
				update_option( self::OPTION_NAME, $options, false );
			}
		}

		return $plaintext;
	}

	public function configure_phpmailer( $phpmailer ) {
		$settings = wp_parse_args( get_option( self::OPTION_NAME, array() ), $this->defaults() );

		if ( empty( $settings['host'] ) ) {
			return;
		}

		$phpmailer->isSMTP();
		$phpmailer->Host        = $settings['host'];
		$phpmailer->Port        = (int) $settings['port'];
		$phpmailer->SMTPAuth    = ! empty( $settings['auth'] );
		$phpmailer->Username    = $settings['username'];
		$phpmailer->Password    = $this->get_smtp_password( $settings['password'] );
		$phpmailer->SMTPSecure  = 'none' === $settings['encryption'] ? '' : $settings['encryption'];
		$phpmailer->SMTPAutoTLS = 'none' !== $settings['encryption'];

		if ( ! empty( $settings['from_email'] ) && is_email( $settings['from_email'] ) ) {
			$from_name    = ! empty( $settings['from_name'] ) ? $settings['from_name'] : get_bloginfo( 'name' );
			$site_host    = wp_parse_url( home_url(), PHP_URL_HOST );
			$default_from = $site_host ? 'wordpress@' . $site_host : '';

			// Respect a sender set by another plugin unless forcing is enabled.
			if ( ! empty( $settings['force_from'] ) || empty( $phpmailer->From ) || ( $default_from && strtolower( $default_from ) === strtolower( $phpmailer->From ) ) ) {
				$phpmailer->setFrom( $settings['from_email'], $from_name );
			}
		}
	}

	public function plugin_action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'wp-smtp' ) . '</a>' );
		return $links;
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = wp_parse_args( get_option( self::OPTION_NAME, array() ), $this->defaults() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WP SMTP', 'wp-smtp' ); ?></h1>
			<p><?php esc_html_e( 'Configure the SMTP server used by WordPress to send email.', 'wp-smtp' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'wp_smtp_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wp-smtp-host"><?php esc_html_e( 'SMTP host', 'wp-smtp' ); ?></label></th>
						<td><input id="wp-smtp-host" class="regular-text" type="text" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[host]" value="<?php echo esc_attr( $settings['host'] ); ?>" placeholder="smtp.example.com" autocomplete="off" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="wp-smtp-port"><?php esc_html_e( 'SMTP port', 'wp-smtp' ); ?></label></th>
						<td><input id="wp-smtp-port" class="small-text" type="number" min="1" max="65535" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[port]" value="<?php echo esc_attr( $settings['port'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="wp-smtp-encryption"><?php esc_html_e( 'Encryption', 'wp-smtp' ); ?></label></th>
						<td>
							<select id="wp-smtp-encryption" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[encryption]">
								<option value="tls" <?php selected( $settings['encryption'], 'tls' ); ?>>STARTTLS (TLS)</option>
								<option value="ssl" <?php selected( $settings['encryption'], 'ssl' ); ?>>SSL</option>
								<option value="none" <?php selected( $settings['encryption'], 'none' ); ?>><?php esc_html_e( 'None', 'wp-smtp' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Typical ports: 587 for STARTTLS and 465 for SSL.', 'wp-smtp' ); ?></p>
							<?php if ( ! empty( $settings['auth'] ) && 'none' === $settings['encryption'] ) : ?>
								<p class="description" style="color:#b32d2e"><?php esc_html_e( 'Warning: SMTP authentication is enabled without transport encryption. Credentials may be exposed in transit. Use TLS or SSL whenever your provider supports it.', 'wp-smtp' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Authentication', 'wp-smtp' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[auth]" value="1" <?php checked( $settings['auth'] ); ?> /> <?php esc_html_e( 'Use SMTP authentication', 'wp-smtp' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="wp-smtp-username"><?php esc_html_e( 'Username', 'wp-smtp' ); ?></label></th>
						<td><input id="wp-smtp-username" class="regular-text" type="text" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[username]" value="<?php echo esc_attr( $settings['username'] ); ?>" autocomplete="username" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="wp-smtp-password"><?php esc_html_e( 'Password', 'wp-smtp' ); ?></label></th>
						<td><input id="wp-smtp-password" class="regular-text" type="password" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[password]" value="" autocomplete="new-password" />
							<p class="description"><?php echo esc_html( $settings['password'] ? __( 'A password is saved. Leave this field empty to keep the current password.', 'wp-smtp' ) : __( 'Enter the password for the SMTP account.', 'wp-smtp' ) ); ?></p>
						</td>
					</tr>
					<tr><th scope="row"><label for="wp-smtp-from-email"><?php esc_html_e( 'From email', 'wp-smtp' ); ?></label></th>
						<td><input id="wp-smtp-from-email" class="regular-text" type="email" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[from_email]" value="<?php echo esc_attr( $settings['from_email'] ); ?>" /></td>
					</tr>
					<tr><th scope="row"><label for="wp-smtp-from-name"><?php esc_html_e( 'From name', 'wp-smtp' ); ?></label></th>
						<td><input id="wp-smtp-from-name" class="regular-text" type="text" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[from_name]" value="<?php echo esc_attr( $settings['from_name'] ); ?>" /></td>
					</tr>
					<tr><th scope="row"><?php esc_html_e( 'Sender identity', 'wp-smtp' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[force_from]" value="1" <?php checked( $settings['force_from'] ); ?> /> <?php esc_html_e( 'Force the From email and name for all WordPress messages', 'wp-smtp' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'wp-smtp' ) ); ?>
			</form>

			<hr />
			<h2><?php esc_html_e( 'Send test email', 'wp-smtp' ); ?></h2>
			<p><?php esc_html_e( 'Save your settings first, then send a test message to verify the SMTP connection.', 'wp-smtp' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wp_smtp_send_test" />
				<?php wp_nonce_field( 'wp_smtp_send_test' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="wp-smtp-test-recipient"><?php esc_html_e( 'Recipient email', 'wp-smtp' ); ?></label></th>
						<td><input id="wp-smtp-test-recipient" class="regular-text" type="email" name="recipient" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" required /></td>
					</tr>
				</table>
				<?php submit_button( __( 'Send test email', 'wp-smtp' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	public function render_security_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_decrypt' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'WP SMTP requires the PHP OpenSSL extension to securely store SMTP passwords. New passwords cannot be saved until OpenSSL is enabled.', 'wp-smtp' ) . '</p></div>';
		}

		$settings = wp_parse_args( get_option( self::OPTION_NAME, array() ), $this->defaults() );
		if ( ! empty( $settings['auth'] ) && 'none' === $settings['encryption'] && ! empty( $settings['host'] ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'WP SMTP is configured to authenticate without TLS/SSL. SMTP credentials may be exposed while in transit.', 'wp-smtp' ) . '</p></div>';
		}

		if ( ! empty( $settings['password'] ) && 0 !== strpos( (string) $settings['password'], self::ENCRYPTION_PREFIX ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'WP SMTP found a legacy SMTP password. It will be migrated to authenticated encryption when the next email is sent. Keep your WordPress authentication salts unchanged until migration completes, or define WP_SMTP_ENCRYPTION_KEY as documented in the README.', 'wp-smtp' ) . '</p></div>';
		} elseif ( ! empty( $settings['password'] ) && false === $this->decrypt_password( $settings['password'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'WP SMTP cannot decrypt the saved SMTP password. Restore the original WP_SMTP_ENCRYPTION_KEY/WordPress salts or enter the SMTP password again.', 'wp-smtp' ) . '</p></div>';
		}
	}

	public function send_test_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'wp-smtp' ) );
		}
		check_admin_referer( 'wp_smtp_send_test' );

		$recipient = isset( $_POST['recipient'] ) ? sanitize_email( wp_unslash( $_POST['recipient'] ) ) : '';
		if ( ! is_email( $recipient ) ) {
			$this->redirect_with_result( 'invalid' );
		}

		$subject = sprintf( __( 'WP SMTP test message — %s', 'wp-smtp' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$message = __( 'This is a test message sent by WP SMTP. If you received it, WordPress SMTP delivery is working.', 'wp-smtp' );
		$sent    = wp_mail( $recipient, $subject, $message );

		$this->redirect_with_result( $sent ? 'success' : 'failed' );
	}

	private function redirect_with_result( $result ) {
		wp_safe_redirect( add_query_arg( 'wp-smtp-test', rawurlencode( $result ), admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ) );
		exit;
	}

	public function render_test_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only query parameter selects a fixed notice and does not change site state.
		$result = isset( $_GET['wp-smtp-test'] ) ? sanitize_key( wp_unslash( $_GET['wp-smtp-test'] ) ) : '';

		if ( ! current_user_can( 'manage_options' ) || '' === $result ) {
			return;
		}
		$messages = array(
			'success' => array( 'success', __( 'Test email sent successfully. Check the recipient inbox and spam folder.', 'wp-smtp' ) ),
			'failed'  => array( 'error', __( 'WordPress could not send the test email. Check the SMTP host, port, encryption, credentials and server mail logs.', 'wp-smtp' ) ),
			'invalid' => array( 'error', __( 'Enter a valid recipient email address.', 'wp-smtp' ) ),
		);

		if ( ! isset( $messages[ $result ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $messages[ $result ][0] ),
			esc_html( $messages[ $result ][1] )
		);
	}
}

new WP_SMTP();

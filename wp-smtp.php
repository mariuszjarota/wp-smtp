<?php
/**
 * Plugin Name: WP SMTP
 * Description: Configure WordPress email delivery through your own SMTP server.
 * Version: 1.1.0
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
		$input    = is_array( $input ) ? $input : array();
		$previous = wp_parse_args( get_option( self::OPTION_NAME, array() ), $this->defaults() );
		$host     = isset( $input['host'] ) ? sanitize_text_field( wp_unslash( $input['host'] ) ) : '';
		$port     = isset( $input['port'] ) ? absint( $input['port'] ) : 587;
		$from     = isset( $input['from_email'] ) ? sanitize_email( wp_unslash( $input['from_email'] ) ) : '';
		$encryption = isset( $input['encryption'] ) ? sanitize_key( $input['encryption'] ) : 'tls';

		if ( ! in_array( $encryption, array( 'none', 'ssl', 'tls' ), true ) ) {
			$encryption = 'tls';
		}

		$password = isset( $input['password'] ) ? (string) wp_unslash( $input['password'] ) : '';
		if ( '' === $password ) {
			$password = $previous['password'];
		} else {
			$password = $this->encrypt_password( $password );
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
	 * Encrypt SMTP credentials before storing them in the WordPress options table.
	 * The encryption key is derived from the site's WordPress authentication salt.
	 */
	private function encrypt_password( $password ) {
		if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_random_pseudo_bytes' ) ) {
			return $password;
		}

		$iv = openssl_random_pseudo_bytes( 16 );
		if ( false === $iv ) {
			return $password;
		}

		$key = hash( 'sha256', wp_salt( 'auth' ), true );
		$encrypted = openssl_encrypt( $password, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );

		return false === $encrypted ? $password : 'enc:' . base64_encode( $iv . $encrypted );
	}

	/**
	 * Decrypt a stored SMTP password. Plaintext values remain supported for older installs.
	 */
	private function decrypt_password( $password ) {
		if ( 0 !== strpos( (string) $password, 'enc:' ) ) {
			return (string) $password;
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$payload = base64_decode( substr( $password, 4 ), true );
		if ( false === $payload || strlen( $payload ) <= 16 ) {
			return '';
		}

		$iv = substr( $payload, 0, 16 );
		$data = substr( $payload, 16 );
		$key = hash( 'sha256', wp_salt( 'auth' ), true );
		$decrypted = openssl_decrypt( $data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );

		return false === $decrypted ? '' : $decrypted;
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
		$phpmailer->Password    = $this->decrypt_password( $settings['password'] );
		$phpmailer->SMTPSecure  = 'none' === $settings['encryption'] ? '' : $settings['encryption'];
		$phpmailer->SMTPAutoTLS = 'none' !== $settings['encryption'];

		if ( ! empty( $settings['from_email'] ) && is_email( $settings['from_email'] ) ) {
			$from_name   = ! empty( $settings['from_name'] ) ? $settings['from_name'] : get_bloginfo( 'name' );
			$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );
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
		if ( ! current_user_can( 'manage_options' ) || empty( $_GET['wp-smtp-test'] ) ) {
			return;
		}

		$result = sanitize_key( wp_unslash( $_GET['wp-smtp-test'] ) );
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

=== WP SMTP ===
Contributors: mariuszjarota
Tags: smtp, email, mail, phpmailer
Requires at least: 7.1.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Configure WordPress email delivery through your own SMTP server.

== Description ==

WP SMTP allows administrators to configure an SMTP server for all WordPress emails without relying on an external SMTP plugin.

Features:
* SMTP host, port and encryption (STARTTLS, SSL or none).
* Optional SMTP authentication.
* SMTP passwords encrypted at rest using authenticated AES-256-GCM.
* Automatic migration of credentials stored by older WP SMTP versions.
* Configurable username and password.
* Custom sender email and sender name.
* Option to force the sender identity.
* Test email form.
* Uses the PHPMailer instance provided by WordPress.

== Installation ==

1. Upload the wp-smtp folder to /wp-content/plugins/.
2. Activate WP SMTP.
3. Open Settings > WP SMTP.
4. Enter your SMTP connection details and save.
5. Send a test email.

== Security ==

Only administrators with the manage_options capability can change settings or send test messages. Settings forms use WordPress nonces and passwords are never rendered back into the password field.

New passwords are encrypted with authenticated AES-256-GCM. The plugin automatically derives its encryption key from the WordPress AUTH salt; no manual setup is required. The PHP OpenSSL extension is required, and the plugin refuses to save a password if secure encryption is unavailable. An optional WP_SMTP_ENCRYPTION_KEY constant can be configured in wp-config.php when a dedicated key independent of WordPress salts is required. Changing the key or WordPress salts can make saved passwords unreadable. See README.md for details.

Use TLS or SSL when SMTP authentication is enabled. The None encryption mode may expose credentials in transit.

== Changelog ==

= 1.1.2 =
* Harden SMTP credential encryption and migrate legacy stored passwords.

= 1.0.0 =
* Initial release.

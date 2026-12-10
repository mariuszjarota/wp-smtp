=== WP SMTP ===
Contributors: mariuszjarota
Tags: smtp, email, mail, phpmailer, email delivery
Requires at least: 7.1.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Configure WordPress email delivery through your own SMTP server, with encrypted credentials and a built-in test email.

== Description ==

WP SMTP routes WordPress email through an SMTP server you control. Configure the SMTP host, port, encryption, authentication and sender identity from the WordPress dashboard. The plugin uses WordPress' native PHPMailer integration and does not require external runtime libraries.

Features:
* Route WordPress email through a configurable SMTP server.
* Choose STARTTLS, SSL or no transport encryption.
* Enable or disable SMTP authentication.
* Store SMTP passwords using authenticated AES-256-GCM encryption.
* Automatically derive the encryption key from the WordPress AUTH salt.
* Migrate legacy encrypted and historical plaintext credentials when mail is next sent.
* Configure the From email address and sender name.
* Optionally force the configured sender identity.
* Send a test email from the settings page.
* Integrate with WP-Store through standard GitHub Releases and a validated wp-store.json package manifest.

== Installation ==

1. Download the latest wp-smtp.zip package from https://github.com/mariuszjarota/wp-smtp/releases.
2. In WordPress, go to Plugins > Add New > Upload Plugin.
3. Upload the ZIP, install and activate WP SMTP.
4. Open Settings > WP SMTP.
5. Enter your SMTP host, port, encryption mode and credentials, then save.
6. Send a test email to verify the configuration.

== Frequently Asked Questions ==

= Does WP SMTP require a separate mail service? =

Yes. WP SMTP configures WordPress to use an SMTP server. You must have access to a working SMTP service and valid account details when authentication is required.

= Does WP SMTP send email without SMTP credentials? =

It can use an SMTP server that does not require authentication. Leave SMTP authentication disabled when your provider explicitly supports unauthenticated relay. Do not disable authentication simply to bypass a login problem.

= Which SMTP ports should I use? =

Use the values recommended by your provider. Port 587 commonly uses STARTTLS and port 465 commonly uses implicit SSL/TLS.

= How are SMTP passwords protected? =

New passwords are encrypted at rest using authenticated AES-256-GCM. The encryption key is derived automatically from the WordPress AUTH salt. OpenSSL is required. See README.md for optional dedicated-key configuration, backup guidance and migration details.

= Do I need to configure an encryption key manually? =

No. WP SMTP automatically derives a key from the WordPress AUTH salt. A dedicated WP_SMTP_ENCRYPTION_KEY constant is optional and intended for administrators who need a key independent of WordPress salts.

= Does WP SMTP work with WP-Store? =

Yes. WP SMTP is published in the mariuszjarota/wp-smtp GitHub repository with a standard release ZIP and wp-store.json manifest. Add the public mariuszjarota owner under WP-Store > Sources. No separate updater or public-repository token is required.

= Does WP SMTP replace WordPress wp_mail()? =

No. The plugin integrates with the PHPMailer instance used by WordPress, so plugins and themes that send mail through wp_mail() use the configured SMTP transport.

= What should I do if saved SMTP credentials cannot be decrypted? =

Restore the original WP_SMTP_ENCRYPTION_KEY or WordPress AUTH salts. If the original secret is unavailable, enter and save the SMTP password again.

== Changelog ==

= 1.1.3 =
* Harden SMTP credential encryption with authenticated AES-256-GCM.
* Add automatic encryption-key derivation and legacy credential migration.
* Strengthen CI, security scanning and clean ZIP release validation.

= 1.1.2 =
* Harden SMTP credential encryption and migrate legacy stored passwords.

= 1.0.0 =
* Initial release.

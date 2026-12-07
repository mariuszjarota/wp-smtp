=== WP SMTP ===
Contributors: mariuszjarota
Tags: smtp, email, mail, phpmailer
Requires at least: 6.2
Tested up to: 7.1.5
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Configure WordPress email delivery through your own SMTP server.

== Description ==

WP SMTP allows administrators to configure an SMTP server for all WordPress emails without relying on an external SMTP plugin.

Features:
* SMTP host, port and encryption (STARTTLS, SSL or none).
* Optional SMTP authentication.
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

== Changelog ==

= 1.0.0 =
* Initial release.

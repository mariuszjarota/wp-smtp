# WP SMTP

A standalone WordPress plugin for sending WordPress email through a configurable SMTP server.

## Features

- SMTP host, port and encryption: STARTTLS, SSL or none.
- Optional SMTP authentication.
- Username and password storage using authenticated AES-256-GCM encryption.
- Automatic migration of credentials stored by older WP SMTP versions.
- Custom From email and name, with an option to force them.
- Administrator-only test email action protected by a WordPress nonce.
- Native WordPress PHPMailer integration; no external PHP runtime dependencies.

## Configuration

Activate the plugin and open **Settings → WP SMTP**. Enter the SMTP host, port, encryption mode and credentials, save the settings, then send a test email.

Common settings are port 587 with STARTTLS or port 465 with SSL. Your email provider's documentation is authoritative for the correct values. Avoid the **None** encryption option when SMTP authentication is enabled: credentials may be exposed in transit.

## Credential encryption and key management

New SMTP passwords are encrypted with authenticated AES-256-GCM before being stored in the WordPress options table. The authentication tag is verified during decryption, so modified or corrupted ciphertext is rejected. If OpenSSL or secure random generation is unavailable, the plugin refuses to save a new password instead of silently storing it in plaintext.

**No manual key setup is required.** The plugin automatically derives its encryption key from the site's WordPress AUTH salt (through `wp_salt( 'auth' )`) and uses it for AES-256-GCM. On a normally configured WordPress site, the authentication salts are kept in `wp-config.php`. If WordPress is using its fallback salt storage, the effective secret may instead be stored in the database.

For sites that need the SMTP credentials to remain decryptable after WordPress authentication salts are rotated, an administrator can optionally define a dedicated stable secret in wp-config.php:

```php
define( 'WP_SMTP_ENCRYPTION_KEY', 'a-unique-random-secret-at-least-32-characters-long' );
```

If you choose this optional override, generate a unique value (for example, with `openssl rand -hex 32`), keep it outside version control, back it up securely, and use the same value when restoring the site. Do not publish it, put it in a support ticket, or reuse it on other sites. Do not add or change this constant after credentials have already been encrypted unless you are prepared to restore the previous key or re-enter the SMTP password. Changing the WordPress AUTH salts when using the default automatic key can also make previously stored credentials impossible to decrypt.

Older enc: AES-CBC values and historical plaintext values remain readable for migration. When WordPress next sends mail through the plugin, the credential is re-encrypted and the stored option is updated to the enc:v2: AES-GCM format. If the original WordPress salt has already changed, legacy CBC credentials cannot be recovered by the plugin; enter the SMTP password again.

The database encryption is defense-in-depth, not a substitute for securing the WordPress database, backups, server, wp-config.php, and administrator accounts. A server administrator or attacker with arbitrary PHP execution can generally access credentials while the site is sending mail.

## Security model and limitations

- Only users with the manage_options capability can change settings or send test messages.
- Settings and test-email forms use WordPress nonces.
- Passwords are never rendered back into the password field.
- SMTP host and port are administrator-controlled. Only configure servers you trust; a compromised administrator account or malicious plugin can change mail routing.
- Use TLS/SSL whenever the SMTP provider supports it.
- Do not commit wp-config.php, database dumps, SMTP credentials, or production secrets to this repository.

## WP Updater compatibility

This repository is named wp-smtp, matching the installed plugin directory. The main plugin header uses the exact author value Mariusz Jarota. The GitHub Actions release workflow builds an installable wp-smtp.zip asset and publishes it as a GitHub Release. Do not add a per-plugin updater: the central mariuszjarota/wp-updater discovers and updates this plugin.

## Development checks

The GitHub Actions workflow runs PHP syntax checks, WordPress compatibility/activation tests, credential encryption and migration smoke tests, Plugin Check, targeted WordPress security coding-standard checks, and a full-history secret scan. Release ZIP files are built only after the test jobs pass and are installed on clean WordPress instances before publication. Documentation-only changes do not create a release.

## Requirements

- WordPress 7.1.5+ (tested up to 7.2)
- PHP 7.4+
- PHP OpenSSL extension for secure SMTP password storage

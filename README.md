# WP SMTP

<div align="center">

**Reliable WordPress email delivery through your own SMTP server.**

[![Build and tests](https://github.com/mariuszjarota/wp-smtp/actions/workflows/release.yml/badge.svg)](https://github.com/mariuszjarota/wp-smtp/actions/workflows/release.yml)
[![Releases](https://img.shields.io/github/v/release/mariuszjarota/wp-smtp?display_name=tag)](https://github.com/mariuszjarota/wp-smtp/releases)
[![WordPress](https://img.shields.io/badge/WordPress-7.1.5%2B-21759B?logo=wordpress&logoColor=white)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](LICENSE)

[Releases](https://github.com/mariuszjarota/wp-smtp/releases) · [Report a bug](https://github.com/mariuszjarota/wp-smtp/issues)

</div>

---

## Key Features

- Route all WordPress email through a configurable SMTP server.
- Choose STARTTLS, implicit SSL/TLS or an unencrypted connection.
- Enable or disable SMTP authentication.
- Store SMTP passwords using authenticated AES-256-GCM encryption.
- Automatically derive the encryption key from the WordPress AUTH salt; no manual key setup is needed.
- Migrate credentials saved by older WP SMTP versions when mail is next sent.
- Configure a custom From email address and sender name.
- Optionally force the configured sender identity or respect another plugin's sender.
- Send a test message directly from the settings page.
- Integrate with WordPress through its native PHPMailer hooks without external runtime libraries.

## Installation

1. Download the latest `wp-smtp.zip` package from [GitHub Releases](https://github.com/mariuszjarota/wp-smtp/releases).
2. In your WordPress dashboard, go to **Plugins → Add New → Upload Plugin**.
3. Choose the ZIP file, click **Install Now**, then activate **WP SMTP**.
4. Open **Settings → WP SMTP**.
5. Enter your SMTP connection details, save the settings and send a test email.

WP SMTP is also compatible with **[WP-Store](https://github.com/mariuszjarota/wp-store)**. Add the `mariuszjarota` GitHub owner under **WP-Store → Sources**. WP-Store discovers this repository and installs/updates the `wp-smtp` package from its GitHub Releases. No separate updater or GitHub token is required for this public repository.

## Configuration

Open **Settings → WP SMTP** after activation.

| Setting | Description |
|---|---|
| SMTP host | Hostname of your SMTP service, for example `smtp.example.com`. |
| SMTP port | Port provided by your mail provider. Common values are 587 and 465. |
| Encryption | STARTTLS (TLS), implicit SSL or None. |
| SMTP authentication | Enable authentication when required by the provider. |
| Username | SMTP account username. |
| Password | SMTP account password. Stored encrypted; never displayed back in the settings form. |
| From email | Sender address used by WordPress. |
| From name | Sender display name. |
| Force sender | Apply the configured sender even when another plugin has set one. |

Use the exact hostname, port and encryption mode recommended by your email provider. Typical combinations are port **587 with STARTTLS** and port **465 with SSL**.

After saving, use the test email form and check both the recipient inbox and spam folder. A successful test confirms that WordPress handed the message to the configured mail transport; it does not guarantee inbox placement.

## Security & Credential Encryption

New SMTP passwords are stored using authenticated **AES-256-GCM** encryption. The authentication tag is verified when a password is read, so modified or corrupted ciphertext is rejected. If OpenSSL or secure random generation is unavailable, WP SMTP refuses to save a new password instead of falling back to plaintext storage.

### Automatic encryption key

**No manual key setup is required.** By default, WP SMTP derives its encryption key from the WordPress AUTH salt using `wp_salt( 'auth' )`. On a normally configured WordPress site, authentication salts are defined in `wp-config.php`.

An optional dedicated key can be configured in `wp-config.php` when you need SMTP credentials to remain decryptable independently of WordPress authentication salt rotation:

```php
define( 'WP_SMTP_ENCRYPTION_KEY', 'replace-with-a-unique-random-secret-of-at-least-32-characters' );
```

Generate a unique secret (for example, with `openssl rand -hex 32`), keep it outside version control and back it up securely. Do not change or remove the key after passwords have been encrypted unless you are prepared to restore the previous key or enter the SMTP password again. The same applies to rotating WordPress AUTH salts when using the automatic default key.

### Legacy credential migration

Older CBC-encrypted and historical plaintext credentials are supported only for backward-compatible migration. When WordPress next sends email through WP SMTP, the plugin attempts to read the old value and re-encrypt it using AES-256-GCM. Keep the original WordPress authentication salts unchanged until migration has completed. If the original key or salts have already changed, enter the SMTP password again.

### Transport security

Use STARTTLS or SSL whenever the provider supports it. The **None** mode with SMTP authentication may expose credentials in transit. Database encryption is an additional protection layer, not a substitute for securing the database, backups, server, `wp-config.php`, and administrator accounts. A server administrator or code executing inside WordPress can generally access credentials while the site is sending mail.

## WP-Store Compatibility

WP SMTP is distributed as a standard GitHub-hosted WordPress plugin and follows the WP-Store package contract.

- **Repository:** [mariuszjarota/wp-smtp](https://github.com/mariuszjarota/wp-smtp)
- **Plugin slug and package directory:** `wp-smtp`
- **Main plugin file:** `wp-smtp/wp-smtp.php`
- **Release asset:** `wp-smtp.zip`, containing one top-level `wp-smtp/` directory.
- **Versioning:** semantic version tags in the form `vX.Y.Z`.
- **Package manifest:** root-level `wp-store.json`, identifying this package as a plugin with the `wp-smtp` slug.

### Install through WP-Store

1. Install and activate [WP-Store](https://github.com/mariuszjarota/wp-store).
2. Open **WP-Store → Sources** and make sure the public GitHub owner `mariuszjarota` is enabled.
3. Find **WP SMTP** in the plugin catalog and choose Install.
4. Future versions are delivered through WP-Store's source-aware update flow using GitHub Releases.

No WP-Store-specific updater is bundled in WP SMTP. WP-Store owns source tracking and update delivery; this plugin only provides its standard WordPress package and release metadata. For a public repository, no GitHub token is needed.

## Requirements

| Requirement | Minimum |
|---|---|
| WordPress | 7.1.5 |
| PHP | 7.4 |
| PHP extension | OpenSSL |
| Mail transport | Reachable SMTP server and valid account, when authentication is enabled |

The plugin uses the PHPMailer instance bundled with WordPress and does not require Composer packages or a separate PHP runtime.

## Troubleshooting

**Test email fails**

Check the SMTP hostname, port, encryption mode, username and password. Confirm that the hosting provider allows outbound connections to the selected SMTP port. Review the mail provider's logs and the PHP/WordPress error log for connection or authentication errors.

**The saved password cannot be decrypted**

Restore the original `WP_SMTP_ENCRYPTION_KEY` or WordPress AUTH salts used when the password was saved. If they are unavailable, enter the SMTP password again and save the settings.

**OpenSSL warning is displayed**

Enable the PHP OpenSSL extension in the PHP configuration used by the website, restart the relevant PHP service if required, and save the SMTP password again.

**Email is sent but arrives in spam**

SMTP delivery does not guarantee inbox placement. Check SPF, DKIM and DMARC configuration for the sender domain, and review the recipient provider's spam and authentication reports.

## Development & Quality Checks

GitHub Actions validate PHP syntax, WordPress activation and PHPMailer integration, password encryption and legacy migration, targeted WordPress security coding standards, secret scanning and the official WordPress Plugin Check. The workflow builds a clean installable ZIP and tests that exact package on clean WordPress installations before publishing a release.

Run the security smoke tests inside a bootstrapped WordPress installation:

```bash
wp eval-file tests/security-smoke.php
```

Automated checks do not replace a real-site SMTP test with the mail provider you intend to use.

## License

WP SMTP is licensed under the **GNU General Public License v2.0 or later (GPL-2.0-or-later)**. See [LICENSE](LICENSE).

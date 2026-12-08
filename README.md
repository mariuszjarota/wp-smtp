# WP SMTP

A standalone WordPress plugin for sending all WordPress email through a configurable SMTP server.

## Features

- SMTP host, port and encryption: STARTTLS, SSL or none.
- Optional SMTP authentication.
- Username and password.
- Custom From email and name, with an option to force them.
- Test email action.
- Native WordPress PHPMailer integration; no external PHP dependencies.

## Configuration

Activate the plugin and open **Settings → WP SMTP**. Enter the SMTP host, port, encryption mode and credentials, save the settings, then send a test email.

Common settings are port 587 with STARTTLS or port 465 with SSL. Your email provider's documentation is authoritative for the correct values.

## WP Updater compatibility

This repository is named `wp-smtp`, matching the installed plugin directory. The main plugin header uses the exact author value `Mariusz Jarota`. The GitHub Actions release workflow builds an installable `wp-smtp.zip` asset and publishes it as a GitHub Release. Do not add a per-plugin updater: the central `mariuszjarota/wp-updater` discovers and updates this plugin.

## Requirements

- WordPress 7.1.5+ (tested up to 7.2)
- PHP 7.4+

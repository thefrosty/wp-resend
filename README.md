# WP Resend

[![PHP from Packagist](https://img.shields.io/packagist/php-v/thefrosty/wp-resend.svg)]()
[![Latest Stable Version](https://img.shields.io/packagist/v/thefrosty/wp-resend.svg)](https://packagist.org/packages/thefrosty/wp-resend)
[![Total Downloads](https://img.shields.io/packagist/dt/thefrosty/wp-resend.svg)](https://packagist.org/packages/thefrosty/wp-resend)
[![License](https://img.shields.io/packagist/l/thefrosty/wp-resend.svg)](https://packagist.org/packages/thefrosty/wp-resend)
![Build Status](https://github.com/thefrosty/wp-resend/actions/workflows/main.yml/badge.svg)

Sends all WordPress email through [Resend](https://resend.com/), using
[resend/resend-php](https://github.com/resend/resend-php).

![The Resend settings page](.github/settings.png?raw=true "Settings → Resend")

## Requirements

- PHP 8.4+
- WordPress 6.8+
- A Resend account with a [verified domain](https://resend.com/domains)

## Installation

```shell
composer require thefrosty/wp-resend
```

Or upload `wp-resend.zip` from the [latest release](https://github.com/thefrosty/wp-resend/releases/latest).

Then activate it, and add an API key and a sender address in **Settings → Resend**. WordPress sends email as usual until
both are saved.

### Switching from "Send Emails with Resend"

It uses the same option as CloudCatch's plugin, so your API key and sender are kept. Deactivate that plugin first.

### Other plugins

- **Resend's own "Resend" plugin** can't be active at the same time: it and the SDK both declare a global `Resend` class.
- The dependencies aren't prefixed. If another plugin bundles a different version of `resend/resend-php` or Guzzle, the
  one that loads first is used for both. Installing everything with one Composer project avoids that.

## The sender

Every email is sent from the address in the settings. Use WordPress' own filters to change it:

```php
add_filter('wp_mail_from', static fn(): string => 'shop@example.com');
add_filter('wp_mail_from_name', static fn(): string => 'Example Shop');
```

A `From:` header is ignored, because contact forms often set it to the visitor's address, and Resend only sends from
domains you've verified. `Reply-To:` works.

## When an email isn't sent

`wp_mail()` returns `false`, and `wp_mail_failed` has Resend's reason:

```php
add_action('wp_mail_failed', static function (WP_Error $error): void {
    error_log($error->get_error_message());
});
```

## WP-CLI

```shell
wp resend test delivered@resend.dev
```

## Credits

Based on [CloudCatch/resend](https://github.com/CloudCatch/resend) by CloudCatch LLC. Licensed under GPL-2.0-or-later.

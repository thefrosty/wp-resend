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
- WordPress 7.0+
- A Resend account with a [verified domain](https://resend.com/domains)

## Installation

It's only installed with [Composer](https://getcomposer.org/), on a site that loads Composer's autoloader:

```shell
composer require thefrosty/wp-resend
```

Then activate it, and add an API key and a sender address in **Settings → Resend**. WordPress sends email as usual until
both are saved.

### Other plugins

- **Remove Resend's own "Resend" plugin first.** It and the SDK both declare a global `Resend` class, so having both on a
  site is a fatal error, even before this plugin is activated.
- **Deactivate any other plugin that sends email**, such as CloudCatch's "Send Emails with Resend". Its settings aren't
  imported.

## The sender

Every email is sent from the address in the settings. Use WordPress' own filters to change it:

```php
add_filter('wp_mail_from', static fn(): string => 'shop@example.com');
add_filter('wp_mail_from_name', static fn(): string => 'Example Shop');
```

A `From:` header is ignored, because contact forms often set it to the visitor's address, and Resend only sends from
domains you've verified. `Reply-To:` works.

## When an email isn't sent

`wp_mail()` returns `false`, and `wp_mail_failed` has Resend's reason. `phpmailer_exception_code` in the error's data is the
API's HTTP status, or `0` when it couldn't be reached:

```php
add_action('wp_mail_failed', static function (WP_Error $error): void {
    $status = $error->get_error_data()['phpmailer_exception_code'] ?? 0;
    error_log(sprintf('%s (%d)', $error->get_error_message(), $status));
});
```

## Resend's responses

`wp_resend_response` fires after every answer from Resend, with the
[PSR-7 response](https://www.php-fig.org/psr/psr-7/). Its headers have the account's
[quota use](https://resend.com/docs/api-reference/rate-limit), for example:

```php
add_action('wp_resend_response', static function (Psr\Http\Message\ResponseInterface $response): void {
    // The daily count is only sent on Resend's free plan.
    update_option('emails_sent_today', (int)$response->getHeaderLine('x-resend-daily-quota'), false);
});
```

## WP-CLI

```shell
wp resend test delivered@resend.dev
```

## Credits

Based on [CloudCatch/resend](https://github.com/CloudCatch/resend) by CloudCatch LLC. Licensed under GPL-2.0-or-later.

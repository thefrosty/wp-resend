# AGENTS.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Package Overview

WP Resend is a WordPress plugin that sends all `wp_mail()` email through [Resend](https://resend.com/), using
`resend/resend-php`. It's based on [CloudCatch/resend](https://github.com/CloudCatch/resend), so it's
GPL-2.0-or-later, not MIT.

It's only installed with Composer: there's no bundled `vendor/`, release ZIP or update checker, and its dependencies
aren't prefixed (no Strauss).

Resend's own "Resend" plugin can't be on the same site. It and the SDK both declare a global `Resend` class, and the
site's Composer loads the SDK first.

## Development Commands

```bash
# Run all tests (PHP_CodeSniffer + PHPUnit)
composer tests

# Run PHP_CodeSniffer only
composer phpcs

# Run PHP Code Beautifier and Fixer only
composer phpcs:fix

# Run PHPUnit only
composer phpunit

# Run PHPUnit with HTML coverage report (90% of lines required)
composer phpunit:coverage
```

PHPUnit needs a MySQL or MariaDB database. `tests/wp-tests-config.php` reads `WORDPRESS_DB_NAME`, `WORDPRESS_DB_USER`,
`WORDPRESS_DB_PASS` and `WORDPRESS_DB_HOST`.

## Architecture Overview

- `wp-resend.php` - Main plugin file, bootstraps the plugin using `PluginFactory`.

| Component             | Path                          | Purpose                                                   |
|-----------------------|-------------------------------|-----------------------------------------------------------|
| `Admin\QuotaStats`    | `src/Admin/QuotaStats.php`    | "Emails sent", on the dashboard and the settings page       |
| `Admin\TestEmailForm` | `src/Admin/TestEmailForm.php` | The "Send a test email" form on the settings page         |
| `Cli\TestCommand`     | `src/Cli/TestCommand.php`     | `wp resend test <email>`                                  |
| `Mail\ClientFactory`  | `src/Mail/ClientFactory.php`  | Creates the API client, with timeouts                     |
| `Mail\HttpClient`     | `src/Mail/HttpClient.php`     | Fires `wp_resend_response` with each API response         |
| `Mail\Mailer`         | `src/Mail/Mailer.php`         | The PHPMailer that sends through the Resend API           |
| `Mail\TestEmail`      | `src/Mail/TestEmail.php`      | Sends a test email and returns the reason when it fails   |
| `Mail\WpMail`         | `src/Mail/WpMail.php`         | Swaps core's PHPMailer for `Mailer` on `phpmailer_init`   |
| `Quota\Period`        | `src/Quota/Period.php`        | A day and a month: the free plan's limits and the headers |
| `Quota\Quota`         | `src/Quota/Quota.php`         | How many emails are sent and left, from Resend's headers  |
| `Settings\Settings`   | `src/Settings/Settings.php`   | The settings page, the settings' names and the "not set up" notice |
| `Webhook\Endpoint`    | `src/Webhook/Endpoint.php`    | Receives Resend's webhooks, and fires `wp_resend_event`   |

### Sending

- `Mailer` copies the whole PHPMailer object, so core's `wp_mail()` still does all the parsing.
- It throws on failure. That's how `wp_mail()` returns false and fires `wp_mail_failed`; without exceptions it would
  fire `wp_mail_succeeded`.
- Exceptions are in `src/Exceptions/`, and extend PHPMailer's `Exception`: the only one `wp_mail()` catches. It passes their
  message and code to `wp_mail_failed`; `ApiException`'s code is the API's HTTP status.
- A `From:` header is ignored on purpose. The sender is the setting, through `wp_mail_from` and `wp_mail_from_name`.
- With incomplete settings, the plugin does nothing and WordPress sends as usual.
- Tests use the real SDK with a mocked Guzzle handler, so they check the JSON that would be sent.

### Limits

- `Quota` never counts: it saves what Resend reports with each response, in the option `Quota::OPTION`.
- A response with a daily count means the free plan, whose limits are in `Period`. Without one, the monthly limit comes
  from the settings.

### Settings Storage

One option, `Settings::SECTION`. Read it with `dwnload/wp-settings-api` directly: `Options::getSecret()` for the API key
and the webhook's signing secret, `Options::getOption()` for the rest.

## Coding Standards

- PHP 8.4+ with strict types
- Rules come from the shared `TheFrostyCodingStandard` ([thefrosty/coding-standard](https://github.com/thefrosty/coding-standard))
- No magic strings or numbers where a class constant exists; constants are in alphabetical order
- Don't require a package that `thefrosty/wp-utilities` already brings

## Release Process

1. Set the new version in `wp-resend.php` (the header and `Settings::factory()`), and add it to `CHANGELOG.md`.
2. Push the version's tag, such as `1.2.3`, for a version that's on `main`. Or make the change in a branch named
   `release/1.2.3`: merging it makes the tag too.

`.github/workflows/publish.yml` then publishes the GitHub release with GitHub's notes, and updates the download on the
store (with the `EDD_STORE_USER` and `EDD_STORE_APPLICATION_PASSWORD` secrets). It fails when the tag isn't the version in
the plugin's header, or `CHANGELOG.md` doesn't have its changes: the store shows those, not GitHub's notes. A version with
letters, such as `1.2.3-RC1`, is a pre-release, which the store doesn't get. Packagist
picks up the tag; there's no ZIP.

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

| Component           | Path                        | Purpose                                                  |
|---------------------|-----------------------------|----------------------------------------------------------|
| `Settings\Settings` | `src/Settings/Settings.php` | The settings' names, and whether they're complete        |

### Settings Storage

One option, `Settings::SECTION`. Read it with `dwnload/wp-settings-api` directly: `Options::getSecret()` for the API key,
`Options::getOption()` for the rest.

## Coding Standards

- PHP 8.4+ with strict types
- Rules come from the shared `TheFrostyCodingStandard` ([thefrosty/coding-standard](https://github.com/thefrosty/coding-standard))
- No magic strings or numbers where a class constant exists; constants are in alphabetical order
- Don't require a package that `thefrosty/wp-utilities` already brings

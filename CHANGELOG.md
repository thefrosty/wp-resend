# Changelog

## 1.2.2

- Rename `Endpoint::NAMESPACE` to `Endpoint::ROUTE_NAMESPACE`, because PHP 8.6 deprecates class constants with the old
  name.

## 1.2.1

- Fix the Resend settings showing on the settings pages of other plugins that use `dwnload/wp-settings-api`.

## 1.2.0

- Show how much of Resend's daily and monthly limits is used, on the dashboard and the settings page.
- Add `Quota`, for code that wants to know how many emails are left, and the `wp_resend_quota_threshold` action.
- Add the "Monthly Limit" setting, for paid plans.
- Receive Resend's webhooks, and pass them on with the `wp_resend_event` action.

## 1.1.0

- Add the `wp_resend_response` action, which passes each of Resend's responses to other code.

## 1.0.0

- Initial release, based on [CloudCatch/resend](https://github.com/CloudCatch/resend) 1.3.1.

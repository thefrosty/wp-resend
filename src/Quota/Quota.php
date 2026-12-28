<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Quota;

use DateTimeImmutable;
use DateTimeZone;
use Dwnload\WpSettingsApi\Api\Options;
use Psr\Http\Message\ResponseInterface;
use TheFrosty\WpResend\Mail\HttpClient;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WP_Http;
use function array_filter;
use function ctype_digit;
use function do_action;
use function floor;
use function get_option;
use function is_array;
use function is_int;
use function is_string;
use function max;
use function min;
use function str_starts_with;
use function substr;
use function update_option;

/**
 * Class Quota
 * How many emails Resend has sent for the account, and how many are left. Past a limit, Resend's free plan refuses
 * every email, so code with emails that can wait should ask first: `new Quota()->getRemaining()`.
 *
 * Resend reports its own count in the headers of each response, so this counts nothing itself. It covers everything
 * sent from the account, also by other sites, and is as fresh as this site's last email. Only the free plan has a daily
 * limit and reports a daily count, which is how the plan is told apart.
 * @package TheFrosty\WpResend\Quota
 */
final class Quota extends AbstractHookProvider
{

    public const string ACTION_THRESHOLD = 'wp_resend_quota_threshold';
    public const string OPTION = 'wp_resend_quota';
    public const int PERCENT = 100;

    /** The percentages of a limit that fire ACTION_THRESHOLD, highest first. */
    public const array THRESHOLDS = [self::PERCENT, self::WARNING_PERCENT];

    public const int WARNING_PERCENT = 80;

    private const string DAY_FORMAT = 'Y-m-d';
    private const string KEY_DATE = 'date';
    private const string KEY_REPORTED = 'reported';

    /** How much of a DAY_FORMAT date is its month. */
    private const int MONTH_LENGTH = 7;

    private const string TIMEZONE = 'UTC';

    /**
     * Get when the daily count starts again: the next midnight in Resend's time zone.
     * @param DateTimeImmutable|null $now
     * @return DateTimeImmutable
     */
    public static function getNextDay(?DateTimeImmutable $now = null): DateTimeImmutable
    {
        return ($now ?? new DateTimeImmutable())
            ->setTimezone(new DateTimeZone(self::TIMEZONE))
            ->modify('tomorrow midnight');
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction(HttpClient::ACTION_RESPONSE, [$this, 'readResponse']);
    }

    /**
     * Get when Resend last reported its counts.
     * @return DateTimeImmutable|null Null before the first email.
     */
    public function getReported(): ?DateTimeImmutable
    {
        $reported = self::read()[self::KEY_REPORTED] ?? null;

        return is_int($reported) ? new DateTimeImmutable('@' . $reported) : null;
    }

    /**
     * Get the emails sent in a period.
     * @param Period $period
     * @param DateTimeImmutable|null $now
     * @return int|null Null when Resend hasn't reported one: before the first email, or a paid plan's daily count.
     */
    public function getUsed(Period $period, ?DateTimeImmutable $now = null): ?int
    {
        $state = self::read();
        $used = $state[$period->value] ?? null;
        if (!is_int($used)) {
            return null;
        }

        // The daily count starts again at midnight UTC, before any email reports it.
        return $period === Period::Day && ($state[self::KEY_DATE] ?? '') !== self::getDate($now) ? 0 : $used;
    }

    /**
     * Get the plan's limit for a period.
     * @param Period $period
     * @return int|null Null when there's none, or it isn't known: a paid plan's month, until it's in the settings.
     */
    public function getLimit(Period $period): ?int
    {
        if (is_int(self::read()[Period::Day->value] ?? null)) {
            return $period->getFreeLimit();
        }
        if ($period === Period::Day) {
            return null;
        }

        $limit = (int)Options::getOption(Settings::SETTING_MONTHLY_LIMIT, Settings::SECTION, 0);

        return $limit > 0 ? $limit : null;
    }

    /**
     * Get how much of a period's limit is used.
     * @param Period $period
     * @param DateTimeImmutable|null $now
     * @return int|null A percentage, rounded down, or null without a count or a limit.
     */
    public function getPercent(Period $period, ?DateTimeImmutable $now = null): ?int
    {
        $limit = $this->getLimit($period);
        $used = $this->getUsed($period, $now);

        return $limit === null || $used === null ? null : (int)floor($used / $limit * self::PERCENT);
    }

    /**
     * Get how many emails can still be sent now: the lowest of what's left of each limit. A count from an earlier month
     * doesn't say how much of this one is used, so then the whole month is left, until the next email reports.
     * @param DateTimeImmutable|null $now
     * @return int|null Null when no limit is known: before the first email, or a paid plan without one in the settings.
     */
    public function getRemaining(?DateTimeImmutable $now = null): ?int
    {
        $remaining = [];
        foreach (Period::cases() as $period) {
            $limit = $this->getLimit($period);
            $used = $this->getUsed($period, $now);
            if ($limit !== null && $used !== null) {
                $used = $period === Period::Month && !self::isThisMonth($now) ? 0 : $used;
                $remaining[] = max(0, $limit - $used);
            }
        }

        return $remaining === [] ? null : min($remaining);
    }

    /**
     * Whether any limit is close, so emails that can wait should.
     * @param DateTimeImmutable|null $now
     * @return bool
     */
    public function isNearLimit(?DateTimeImmutable $now = null): bool
    {
        return max(
            $this->getPercent(Period::Day, $now) ?? 0,
            self::isThisMonth($now) ? $this->getPercent(Period::Month, $now) ?? 0 : 0
        ) >= self::WARNING_PERCENT;
    }

    /**
     * Remember the counts from one of Resend's responses, and say so when one passes a threshold.
     * @param int|null $daily
     * @param int|null $monthly
     * @param DateTimeImmutable|null $now
     */
    public function record(?int $daily, ?int $monthly, ?DateTimeImmutable $now = null): void
    {
        $now ??= new DateTimeImmutable();
        $before = [];
        foreach (Period::cases() as $period) {
            $before[$period->value] = $this->getUsed($period, $now) ?? 0;
        }

        // Saved before the action, whose callback may send an email itself.
        update_option(self::OPTION, array_filter([
            self::KEY_DATE => self::getDate($now),
            self::KEY_REPORTED => $now->getTimestamp(),
            Period::Day->value => $daily,
            Period::Month->value => $monthly,
        ], static fn(int|string|null $value): bool => $value !== null), false);

        foreach (Period::cases() as $period) {
            $this->checkThreshold($period, $before[$period->value], $now);
        }
    }

    /**
     * Read the counts from Resend's response to an email. One that failed may leave the daily count out, so without
     * it, only a success means the plan has no daily limit.
     * @param ResponseInterface $response
     */
    protected function readResponse(ResponseInterface $response): void
    {
        $counts = [];
        foreach (Period::cases() as $period) {
            $count = $response->getHeaderLine($period->getHeader());
            $counts[$period->value] = ctype_digit($count) ? (int)$count : null;
        }

        $is_sent = $response->getStatusCode() === WP_Http::OK;
        if ($counts[Period::Day->value] !== null || ($is_sent && $counts[Period::Month->value] !== null)) {
            $this->record($counts[Period::Day->value], $counts[Period::Month->value]);
        }
    }

    /**
     * Get the day Resend counts an email on.
     * @param DateTimeImmutable|null $now
     * @return string
     */
    private static function getDate(?DateTimeImmutable $now): string
    {
        return ($now ?? new DateTimeImmutable())
            ->setTimezone(new DateTimeZone(self::TIMEZONE))
            ->format(self::DAY_FORMAT);
    }

    /**
     * Whether the saved counts are this month's.
     * @param DateTimeImmutable|null $now
     * @return bool
     */
    private static function isThisMonth(?DateTimeImmutable $now): bool
    {
        $date = self::read()[self::KEY_DATE] ?? '';

        return is_string($date) && $date !== '' &&
            str_starts_with(self::getDate($now), substr($date, 0, self::MONTH_LENGTH));
    }

    /**
     * Get the saved counts.
     * @return array<string, mixed>
     */
    private static function read(): array
    {
        $state = get_option(self::OPTION, []);

        return is_array($state) ? $state : [];
    }

    /**
     * Fire the action for the highest threshold a count just passed.
     * @param Period $period
     * @param int $before The count before this response.
     * @param DateTimeImmutable $now
     */
    private function checkThreshold(Period $period, int $before, DateTimeImmutable $now): void
    {
        $limit = $this->getLimit($period);
        $used = $this->getUsed($period, $now);
        if ($limit === null || $used === null) {
            return;
        }

        // A lower count than before is a new month's.
        $before = $used < $before ? 0 : $before;
        foreach (self::THRESHOLDS as $threshold) {
            $mark = $limit * $threshold / self::PERCENT;
            if ($used < $mark) {
                continue;
            }
            if ($before < $mark) {
                /**
                 * Fires once when the emails sent reach a percentage of the plan's limit (THRESHOLDS).
                 * @param Period $period
                 * @param int $used
                 * @param int $limit
                 * @param int $threshold
                 */
                do_action(self::ACTION_THRESHOLD, $period, $used, $limit, $threshold);
            }

            return;
        }
    }
}

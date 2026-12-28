<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Quota;

/**
 * Enum Period
 * What Resend counts emails over: a day (UTC, and only on its free plan) and a month.
 * @package TheFrosty\WpResend\Quota
 */
enum Period: string
{

    case Day = 'day';
    case Month = 'month';

    /**
     * Get the free plan's limit.
     * @link https://resend.com/docs/knowledge-base/account-quotas-and-limits
     * @return int
     */
    public function getFreeLimit(): int
    {
        // An enum case is an object, so $this is fine here; PHPCompatibility doesn't know enums.
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext
        return match ($this) {
            self::Day => 100,
            self::Month => 3000,
        };
    }

    /**
     * Get the response header that has the period's count.
     * @link https://resend.com/docs/api-reference/rate-limit
     * @return string
     */
    public function getHeader(): string
    {
        // An enum case is an object, so $this is fine here; PHPCompatibility doesn't know enums.
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext
        return match ($this) {
            self::Day => 'x-resend-daily-quota',
            self::Month => 'x-resend-monthly-quota',
        };
    }
}

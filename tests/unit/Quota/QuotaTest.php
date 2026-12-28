<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend\Quota;

use DateTimeImmutable;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpResend\TestCase;
use TheFrosty\WpResend\Mail\HttpClient;
use TheFrosty\WpResend\Quota\Period;
use TheFrosty\WpResend\Quota\Quota;
use TheFrosty\WpResend\Settings\Settings;
use WP_Http;
use function add_action;
use function do_action;
use function remove_all_actions;

/**
 * Class QuotaTest
 * @package TheFrosty\Tests\WpResend\Quota
 */
#[CoversClass(Period::class)]
#[CoversClass(Quota::class)]
#[UsesClass(Settings::class)]
final class QuotaTest extends TestCase
{

    private const string DATE = '2026-12-23 23:00:00 UTC';

    /** @var array<int, array{string, int, int, int}> $passed The thresholds passed: period, used, limit, percentage. */
    private array $passed = [];

    private Quota $quota;

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->quota = new Quota();
        remove_all_actions(HttpClient::ACTION_RESPONSE);
        $this->quota->addHooks();
        add_action(
            Quota::ACTION_THRESHOLD,
            function (Period $period, int $used, int $limit, int $threshold): void {
                $this->passed[] = [$period->value, $used, $limit, $threshold];
            },
            10,
            4
        );
    }

    /**
     * The counts come from Resend's responses.
     */
    public function testReadResponse(): void
    {
        $day = Period::Day->getHeader();
        $month = Period::Month->getHeader();
        $this->assertNull($this->quota->getUsed(Period::Day));
        $this->assertNull($this->quota->getReported());

        do_action(HttpClient::ACTION_RESPONSE, new Response(WP_Http::OK, [$day => '7', $month => '120']));
        $this->assertSame(7, $this->quota->getUsed(Period::Day));
        $this->assertSame(120, $this->quota->getUsed(Period::Month));
        $this->assertInstanceOf(DateTimeImmutable::class, $this->quota->getReported());

        // A failed email doesn't mean a paid plan.
        do_action(HttpClient::ACTION_RESPONSE, new Response(WP_Http::TOO_MANY_REQUESTS, [$month => '121']));
        $this->assertSame(7, $this->quota->getUsed(Period::Day));

        // A response without counts changes nothing.
        do_action(HttpClient::ACTION_RESPONSE, new Response(WP_Http::OK, [$day => 'many']));
        $this->assertSame(7, $this->quota->getUsed(Period::Day));

        // A paid plan has no daily count.
        do_action(HttpClient::ACTION_RESPONSE, new Response(WP_Http::OK, [$month => '40000']));
        $this->assertNull($this->quota->getUsed(Period::Day));
        $this->assertSame(40000, $this->quota->getUsed(Period::Month));
    }

    /**
     * The free plan's limits are known, and its daily count starts again at midnight UTC.
     */
    public function testFreePlan(): void
    {
        $now = new DateTimeImmutable(self::DATE);
        $this->quota->record(79, 300, $now);

        $this->assertSame(100, $this->quota->getLimit(Period::Day));
        $this->assertSame(3000, $this->quota->getLimit(Period::Month));
        $this->assertSame(79, $this->quota->getPercent(Period::Day, $now));
        $this->assertSame(10, $this->quota->getPercent(Period::Month, $now));
        $this->assertFalse($this->quota->isNearLimit($now));

        $this->quota->record(80, 301, $now);
        $this->assertTrue($this->quota->isNearLimit($now));

        $tomorrow = Quota::getNextDay($now);
        $this->assertSame('2026-12-24T00:00:00+00:00', $tomorrow->format('c'));
        $this->assertSame(0, $this->quota->getUsed(Period::Day, $tomorrow));
        $this->assertSame(301, $this->quota->getUsed(Period::Month, $tomorrow));
        $this->assertFalse($this->quota->isNearLimit($tomorrow));

        $this->quota->record(1, 2400, $now);
        $this->assertTrue($this->quota->isNearLimit($now));
        // Last month's count.
        $this->assertFalse($this->quota->isNearLimit($now->modify('+9 days')));
    }

    /**
     * What's left is the lowest of both limits.
     */
    public function testGetRemaining(): void
    {
        $now = new DateTimeImmutable(self::DATE);
        $this->assertNull($this->quota->getRemaining($now));

        $this->quota->record(30, 300, $now);
        $this->assertSame(70, $this->quota->getRemaining($now));
        $this->assertSame(100, $this->quota->getRemaining($now->modify('+1 day')));

        $this->quota->record(30, 2980, $now);
        $this->assertSame(20, $this->quota->getRemaining($now));
        $this->assertSame(20, $this->quota->getRemaining($now->modify('+1 day')));
        // A new month.
        $this->assertSame(100, $this->quota->getRemaining($now->modify('+9 days')));

        $this->quota->record(120, 2980, $now);
        $this->assertSame(0, $this->quota->getRemaining($now));
    }

    /**
     * A paid plan has no daily limit, and a monthly one when it's in the settings.
     */
    public function testPaidPlan(): void
    {
        $now = new DateTimeImmutable(self::DATE);
        $this->quota->record(null, 40000, $now);
        $this->assertNull($this->quota->getUsed(Period::Day, $now));
        $this->assertNull($this->quota->getLimit(Period::Day));
        $this->assertNull($this->quota->getLimit(Period::Month));
        $this->assertNull($this->quota->getPercent(Period::Month, $now));
        $this->assertNull($this->quota->getRemaining($now));
        $this->assertFalse($this->quota->isNearLimit($now));
        $this->assertSame([], $this->passed);

        $this->saveSettings([Settings::SETTING_MONTHLY_LIMIT => '50000']);
        $this->assertSame(80, $this->quota->getPercent(Period::Month, $now));
        $this->assertSame(10000, $this->quota->getRemaining($now));
    }

    /**
     * Each threshold fires once a period, and only the highest one passed.
     */
    public function testThresholds(): void
    {
        $now = new DateTimeImmutable(self::DATE);
        foreach ([79, 80, 81, 99, 100, 101] as $daily) {
            $this->quota->record($daily, $daily, $now);
        }
        $this->assertSame([['day', 80, 100, 80], ['day', 100, 100, 100]], $this->passed);

        $this->passed = [];
        $this->quota->record(100, 2400, $now->modify('+1 day'));
        $this->assertSame([['day', 100, 100, 100], ['month', 2400, 3000, 80]], $this->passed);

        // A new month's count is lower than the last one's.
        $this->passed = [];
        $this->quota->record(1, 2999, $now->modify('+2 days'));
        $this->quota->record(2, 2500, $now->modify('+3 days'));
        $this->assertSame([['month', 2500, 3000, 80]], $this->passed);
    }
}

<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Cli;

use TheFrosty\WpResend\Mail\TestEmail;
use WP_CLI;
use function is_wp_error;
use function sprintf;

/**
 * Class TestCommand
 * A thin WP-CLI wrapper around TestEmail (which is tested); WP-CLI isn't bootstrapped in PHPUnit.
 * @codeCoverageIgnore
 * @package TheFrosty\WpResend\Cli
 */
final class TestCommand
{

    public const string COMMAND = 'resend test';

    /**
     * Send a test email through Resend.
     *
     * ## OPTIONS
     *
     * <email>
     * : The address to send it to. Resend's own test inbox is delivered@resend.dev.
     *
     * ## EXAMPLES
     *
     *     $ wp resend test delivered@resend.dev
     *     Success: Test email sent to delivered@resend.dev.
     *
     * @param array<int, string> $args
     */
    public function __invoke(array $args): void
    {
        $email = $args[0] ?? '';
        $result = TestEmail::send($email);
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }

        WP_CLI::success(sprintf('Test email sent to %s.', $email));
    }
}

<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Exceptions;

use PHPMailer\PHPMailer\Exception;
use Resend\Exceptions\ErrorException;
use Throwable;
use TypeError;

/**
 * Class ApiException
 * Resend rejected the email, or couldn't be reached. The code is the API's HTTP status, or 0 without one.
 * Like every exception here it extends PHPMailer's, the only one wp_mail() catches. It gives the message and code to
 * `wp_mail_failed`.
 * @package TheFrosty\WpResend\Exceptions
 */
final class ApiException extends Exception
{

    /**
     * ApiException constructor.
     * @param Throwable $previous What the SDK threw.
     */
    public function __construct(Throwable $previous)
    {
        parent::__construct($previous->getMessage(), self::getStatus($previous), $previous);
    }

    /**
     * Get the API's HTTP status.
     * @param Throwable $throwable
     * @return int
     */
    private static function getStatus(Throwable $throwable): int
    {
        if (!$throwable instanceof ErrorException) {
            return 0;
        }

        try {
            return $throwable->getErrorCode();
        } catch (TypeError) {
            // The SDK returns the response's own code, which might not be a number.
            return 0;
        }
    }
}

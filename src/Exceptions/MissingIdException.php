<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Exceptions;

use PHPMailer\PHPMailer\Exception;

/**
 * Class MissingIdException
 * Resend's response has no email ID, so there's no proof that it accepted the email.
 * @package TheFrosty\WpResend\Exceptions
 */
final class MissingIdException extends Exception
{

    /**
     * MissingIdException constructor.
     */
    public function __construct()
    {
        parent::__construct('Resend did not return an email ID.');
    }
}

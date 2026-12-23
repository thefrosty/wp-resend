<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Mail;

use PHPMailer\PHPMailer\PHPMailer;
use Resend\Client;
use TheFrosty\WpResend\Exceptions\ApiException;
use TheFrosty\WpResend\Exceptions\MissingIdException;
use Throwable;
use function apply_filters;
use function array_column;
use function base64_encode;
use function get_object_vars;
use function in_array;
use function property_exists;
use function sprintf;
use function str_replace;
use function strtolower;

/**
 * Class Mailer
 * A PHPMailer that sends through the Resend API.
 * @package TheFrosty\WpResend\Mail
 */
final class Mailer extends PHPMailer
{

    /**
     * PHPMailer calls `{$Mailer}Send()`, which is resendSend().
     */
    public const string MAILER = 'resend';

    /**
     * The type PHPMailer uses when it can't tell from a file's path.
     */
    private const string DEFAULT_CONTENT_TYPE = 'application/octet-stream';

    /**
     * Headers that describe how the message is encoded, in lower case. Resend sets these itself.
     */
    private const array ENCODING_HEADERS = ['content-transfer-encoding', 'content-type', 'mime-version'];

    /**
     * Mailer constructor.
     * @param PHPMailer $phpmailer The message to send. Everything set on it is copied.
     * @param Client $client
     * @param string $from_email
     * @param string $from_name
     */
    public function __construct(
        PHPMailer $phpmailer,
        private readonly Client $client,
        private readonly string $from_email,
        private readonly string $from_name
    ) {
        // Exceptions are how wp_mail() knows that sending failed.
        parent::__construct(true);

        foreach (get_object_vars($phpmailer) as $name => $value) {
            if (property_exists(PHPMailer::class, $name)) {
                $this->{$name} = $value;
            }
        }

        $this->exceptions = true;
        $this->Mailer = self::MAILER;
    }

    /**
     * Send the message. Called by PHPMailer, which passes exceptions on to wp_mail().
     * @return bool
     * @throws ApiException When Resend rejects it, or can't be reached.
     * @throws MissingIdException When the response has no email ID.
     */
    protected function resendSend(): bool
    {
        $parameters = $this->getParameters();

        try {
            $id = $this->client->emails->send($parameters)->toArray()['id'] ?? null;
        } catch (Throwable $throwable) {
            throw new ApiException($throwable);
        }

        if (empty($id)) {
            throw new MissingIdException();
        }

        return true;
    }

    /**
     * Get the parameters for the "send email" endpoint.
     * @link https://resend.com/docs/api-reference/emails/send-email
     * @return array<string, mixed>
     */
    private function getParameters(): array
    {
        $parameters = [
            'from' => $this->getSender(),
            'to' => array_column($this->getToAddresses(), 0),
            'subject' => $this->Subject,
        ];

        // Left out when they're empty: the API expects `headers` to be an object, and PHP encodes [] as a list.
        $optional = [
            'cc' => array_column($this->getCcAddresses(), 0),
            'bcc' => array_column($this->getBccAddresses(), 0),
            'reply_to' => array_column($this->getReplyToAddresses(), 0),
            'headers' => $this->getHeaders(),
            'attachments' => $this->getAttachmentParameters(),
        ];
        foreach ($optional as $name => $value) {
            if ($value !== []) {
                $parameters[$name] = $value;
            }
        }

        if ($this->ContentType === self::CONTENT_TYPE_PLAINTEXT) {
            $parameters['text'] = $this->Body;

            return $parameters;
        }

        // Without `text`, Resend creates it from the HTML.
        $parameters['html'] = $this->Body;
        if ($this->AltBody !== '') {
            $parameters['text'] = $this->AltBody;
        }

        return $parameters;
    }

    /**
     * Get the sender: the settings, which WordPress' own filters can change.
     * A "From" header isn't used, because contact forms often set it to the visitor's address, which isn't on a domain
     * that's verified in Resend.
     * @return string
     */
    private function getSender(): string
    {
        $email = (string)apply_filters('wp_mail_from', $this->from_email);
        $name = (string)apply_filters('wp_mail_from_name', $this->from_name);

        return $name === '' ? $email : sprintf('%s <%s>', $name, $email);
    }

    /**
     * Get the custom headers.
     * @return array<string, string>
     */
    private function getHeaders(): array
    {
        $headers = [];
        foreach ($this->getCustomHeaders() as [$name, $value]) {
            if (!in_array(strtolower($name), self::ENCODING_HEADERS, true)) {
                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    /**
     * Get the attachments.
     * @return array<int, array<string, string>>
     */
    private function getAttachmentParameters(): array
    {
        $attachments = [];
        foreach ($this->getAttachments() as $attachment) {
            [$source, , $name, , $type, $is_string, $disposition, $cid] = $attachment;

            $parameters = [
                // encodeFile() throws when the file can't be read, and adds line breaks.
                'content' => $is_string ?
                    base64_encode($source) :
                    str_replace(self::$LE, '', $this->encodeFile($source)),
                'filename' => $name,
            ];
            // Without a type, Resend gets it from the file name, which can say more than a temporary file's path.
            if ($type !== self::DEFAULT_CONTENT_TYPE) {
                $parameters['content_type'] = $type;
            }
            // For images the HTML shows with `cid:`.
            if ($disposition === 'inline') {
                $parameters['content_id'] = (string)$cid;
            }

            $attachments[] = $parameters;
        }

        return $attachments;
    }
}

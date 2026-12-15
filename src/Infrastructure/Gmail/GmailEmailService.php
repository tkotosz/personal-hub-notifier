<?php

declare(strict_types=1);

namespace App\Infrastructure\Gmail;

use App\Domain\EmailAddress;
use App\Domain\EmailResult;
use App\Domain\EmailService;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * Email through the owner's Gmail (`users.messages.send`), with the token of the connection granted
 * to the notifier (personal-hub's connections service, provider `gmail`, scope `gmail.send` only:
 * it cannot read the mailbox, not even the account's address, so the address is a setting). No
 * connection, a failing one or a missing scope: unavailable. Gmail or connections not answering:
 * failed, tried again. Never throws.
 */
final readonly class GmailEmailService implements EmailService
{
    public const string PROVIDER = 'gmail';
    private const string SEND = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    public function __construct(private HttpClientInterface $http, private Connections $connections)
    {
    }

    public function send(EmailAddress $to, string $subject, string $body): EmailResult
    {
        $token = $this->token();
        if ($token instanceof EmailResult) {
            return $token;
        }
        try {
            $email = new Email()->from($to->asString())->to($to->asString())->subject($subject)->text($body);
            $raw = rtrim(strtr(base64_encode($email->toString()), '+/', '-_'), '=');
        } catch (Throwable $invalid) {
            return EmailResult::failed('The email could not be made: ' . $invalid->getMessage());
        }
        try {
            $response = $this->http->request('POST', self::SEND, [
                'headers' => ['Authorization' => "Bearer $token"],
                'json' => ['raw' => $raw],
                'timeout' => 10,
            ]);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface) {
            return EmailResult::failed('Gmail did not answer');
        }

        return match (true) {
            $status === 200 => EmailResult::sent(),
            $status === 401 => $this->refused(),
            $status === 403 && str_contains($content, 'insufficientPermissions')
                => EmailResult::unavailable('missing_scope'),
            default => EmailResult::failed("Gmail answered $status"),
        };
    }

    public function problem(): ?string
    {
        $token = $this->token();
        if (!$token instanceof EmailResult) {
            return null;
        }

        // connections' reason when there is no connection; `unavailable` when connections did not answer
        return $token->unavailable ? $token->error : 'unavailable';
    }

    /** The access token, or why there is none (unavailable: no connection; failed: connections down). */
    private function token(): string|EmailResult
    {
        try {
            $token = $this->connections->credential(self::PROVIDER)->accessToken;
        } catch (NoCredential $missing) {
            return EmailResult::unavailable($missing->reason);
        } catch (ConnectionsUnavailable) {
            return EmailResult::failed('connections did not answer');
        }

        return $token ?? EmailResult::unavailable('not_connected');
    }

    /** Gmail refused the token: connections is asked anew next time. */
    private function refused(): EmailResult
    {
        $this->connections->forget(self::PROVIDER);

        return EmailResult::failed('Gmail refused the access token');
    }
}

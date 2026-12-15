<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\EmailAddress;
use App\Domain\EmailResult;
use App\Domain\EmailService;

/**
 * Email in place of Gmail: not connected until a test connects it (as a fresh platform is), then
 * every email is kept; it can refuse for a while, or be unavailable.
 */
final class FakeEmail implements EmailService
{
    /** why email is unavailable; null: connected */
    public ?string $unavailable = 'not_granted';
    /** the error Gmail answers with; null: it sends */
    public ?string $refusing = null;
    /** @var list<array{to: string, subject: string, body: string}> */
    public array $sent = [];
    public int $tries = 0;

    public function send(EmailAddress $to, string $subject, string $body): EmailResult
    {
        ++$this->tries;
        if ($this->unavailable !== null) {
            return EmailResult::unavailable($this->unavailable);
        }
        if ($this->refusing !== null) {
            return EmailResult::failed($this->refusing);
        }
        $this->sent[] = ['to' => $to->asString(), 'subject' => $subject, 'body' => $body];

        return EmailResult::sent();
    }

    public function problem(): ?string
    {
        return $this->unavailable;
    }
}

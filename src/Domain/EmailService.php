<?php

declare(strict_types=1);

namespace App\Domain;


/**
 * Email to the owner, from the owner's Gmail through the connection granted to the notifier
 * (provider `gmail`, scope `gmail.send`). Never throws: a failure is the result.
 */
interface EmailService
{
    /** A plain-text email from the address to itself. */
    public function send(EmailAddress $to, string $subject, string $body): EmailResult;

    /** Why email cannot be sent now (`not_granted`, `failing`, …); null when it can. */
    public function problem(): ?string;
}

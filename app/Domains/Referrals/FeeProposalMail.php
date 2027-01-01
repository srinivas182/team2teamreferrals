<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A referral fee was proposed (or countered), or the two teams agreed one: the other team's email. */
final class FeeProposalMail extends Mailable
{
    use Queueable;

    /** @param array<string, mixed> $d */
    public function __construct(public readonly array $d) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->d['kind'] === 'agreed'
            ? "Referral fee agreed at {$this->d['to']} for {$this->d['client']} ({$this->d['city']})"
            : "{$this->d['byName']} proposed {$this->d['to']} for {$this->d['client']} ({$this->d['city']})");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.fee-proposal', with: ['d' => $this->d]);
    }
}

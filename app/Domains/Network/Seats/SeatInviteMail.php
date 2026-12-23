<?php

declare(strict_types=1);

namespace App\Domains\Network\Seats;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The branded email a network owner's invitation sends: who invited you, the city, what it costs, one button to claim. */
final class SeatInviteMail extends Mailable
{
    use Queueable;

    /**
     * @param  array{first: ?string, inviter: string, network: string, industry: string, industrySlug?: string, city: string, url: string, expires: string, fee: int, freeDays: int, feeOn: bool, company: string, support: string}  $d
     */
    public function __construct(public readonly array $d) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->realEstate()
            ? "{$this->d['inviter']} invited you to be the {$this->d['network']} agent for {$this->d['city']}"
            : "{$this->d['inviter']} invited you to claim {$this->d['city']} in {$this->d['network']}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.seat-invite', with: ['d' => $this->d, 're' => $this->realEstate()]);
    }

    /** Residential real estate gets its own wording: agents, buyers and sellers, broker-to-broker referral fees. */
    private function realEstate(): bool
    {
        return ($this->d['industrySlug'] ?? '') === 'real-estate';
    }
}

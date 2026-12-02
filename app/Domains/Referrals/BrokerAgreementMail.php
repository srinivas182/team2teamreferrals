<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Asks a broker to countersign a referral agreement their agent signed (and reminds them on days 3 and 6). */
final class BrokerAgreementMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param array{client: string, city: string, sender: string, receiver: string, network: string, ref: string} $summary */
    public function __construct(public readonly array $summary, public readonly string $role, public readonly string $brokerName, public readonly string $link, public readonly bool $reminder) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->reminder ? 'Reminder: ' : '').'Please countersign a referral agreement ('.$this->summary['client'].', '.$this->summary['city'].')');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.broker-agreement', with: ['s' => $this->summary, 'receiving' => $this->role === 'receiving_broker', 'name' => $this->brokerName, 'link' => $this->link, 'reminder' => $this->reminder]);
    }
}

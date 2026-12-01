<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells a broker that a team they approved has given a different brokerage. */
final class BrokerMovedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $team, public readonly string $broker, public readonly string $oldBrokerage, public readonly string $newBrokerage) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->team} has changed brokerage on Team to Team Referrals");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.broker-moved', with: ['team' => $this->team, 'broker' => $this->broker, 'oldBrokerage' => $this->oldBrokerage, 'newBrokerage' => $this->newBrokerage]);
    }
}

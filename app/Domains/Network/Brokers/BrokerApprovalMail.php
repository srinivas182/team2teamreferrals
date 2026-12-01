<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Asks a broker to approve a team of their agents (and reminds them on days 3 and 6). */
final class BrokerApprovalMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{team: string, leader: string, leaderEmail: string, members: int, seats: list<string>}  $team
     * @param  array<string, mixed>  $row
     */
    public function __construct(public readonly array $team, public readonly array $row, public readonly string $link, public readonly bool $reminder) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->reminder ? 'Reminder: ' : '')."Please approve {$this->team['team']} on Team to Team Referrals");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.broker-approval', with: ['team' => $this->team, 'row' => $this->row, 'link' => $this->link, 'reminder' => $this->reminder,
            'network' => NetworkBrokerage::get(), 'days' => Brokers::LINK_DAYS]);
    }
}

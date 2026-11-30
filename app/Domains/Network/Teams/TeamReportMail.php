<?php

declare(strict_types=1);

namespace App\Domains\Network\Teams;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The 7am team report: referrals out and in, where each stands and who has it, what changed since yesterday, and
 * what needs a look. Clients appear by short name only ("Jane D."); contact details are never included.
 */
final class TeamReportMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param array{out: array<string, mixed>, in: array<string, mixed>, changes: list<array<string, mixed>>, attention: int} $report */
    public function __construct(public readonly string $team, public readonly string $firstName, public readonly array $report) {}

    public function envelope(): Envelope
    {
        $out = (int) $this->report['out']['tiles']['open'];
        $in = (int) $this->report['in']['tiles']['open'];
        $look = $this->report['attention'] > 0 ? " · {$this->report['attention']} need a look" : '';

        return new Envelope(subject: "Team report for {$this->team}: {$out} out, {$in} in{$look}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.team-report', with: ['team' => $this->team, 'firstName' => $this->firstName, 'report' => $this->report,
            'url' => url('/app/team/report'), 'settings' => route('settings.notifications').'#team-daily_report', 'limit' => 25]);
    }
}

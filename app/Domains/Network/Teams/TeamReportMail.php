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

    /** @param array{kpis: array<string, int>, networks: list<array<string, mixed>>, attention: list<array<string, string>>, changes: list<array<string, string>>} $report */
    public function __construct(public readonly string $team, public readonly string $date, public readonly array $report) {}

    public function envelope(): Envelope
    {
        $k = $this->report['kpis'];
        $look = $k['attention'] > 0 ? " · {$k['attention']} need attention" : '';
        [$out, $in] = [$k['out'], $k['in']];

        return new Envelope(subject: "Team report for {$this->team}: {$out} out, {$in} in{$look}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.team-report', with: ['team' => $this->team, 'date' => $this->date, 'report' => $this->report,
            'url' => url('/app/team/report'), 'settings' => route('settings.notifications').'#team-daily_report', 'limit' => 10]);
    }
}

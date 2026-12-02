<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The fully signed referral agreement and its referral form, to both agents and both brokers. */
final class AgreementSignedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{client: string, city: string, sender: string, receiver: string, network: string, ref: string}  $summary
     * @param  list<array{path: string, name: string}>  $files
     */
    public function __construct(public readonly array $summary, public readonly string $name, public readonly array $files) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Signed: referral agreement for '.$this->summary['client'].' ('.$this->summary['city'].')');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.agreement-signed', with: ['s' => $this->summary, 'name' => $this->name]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(fn ($f) => Attachment::fromStorageDisk('private', $f['path'])->as($f['name'])->withMime('application/pdf'), $this->files);
    }
}

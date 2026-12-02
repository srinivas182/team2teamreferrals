<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A referral fee statement, sent when a Won close is confirmed, to both team owners and (real estate) both brokers. */
final class FeeStatementMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $side  payer, payee or broker
     * @param  array{payer: string, payerBroker: string, payerEmail: string, payee: string, payeeBroker: string, payeeEmail: string}|null  $brokers
     */
    public function __construct(public readonly string $name, public readonly string $side, public readonly string $sender, public readonly string $receiver, public readonly string $client,
        public readonly int $amountCents, public readonly string $dueOn, public readonly string $path, public readonly ?array $brokers, public readonly string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Referral fee statement: $'.number_format($this->amountCents / 100, 2).' for '.$this->client);
    }

    public function content(): Content
    {
        $payer = $this->brokers['payer'] ?? $this->receiver;
        $payee = $this->brokers['payee'] ?? $this->sender;

        return new Content(view: 'mail.fee-statement', with: ['name' => $this->name, 'side' => $this->side, 'payer' => $payer, 'payee' => $payee, 'client' => $this->client,
            'amount' => '$'.number_format($this->amountCents / 100, 2), 'due' => \Carbon\CarbonImmutable::parse($this->dueOn)->toFormattedDateString(), 'link' => $this->link,
            'brokerage' => $this->brokers !== null]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromStorageDisk('private', $this->path)->as('referral-fee-statement.pdf')->withMime('application/pdf')];
    }
}

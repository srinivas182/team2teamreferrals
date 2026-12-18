<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A short email to a broker: a greeting, a few paragraphs and one button (welcome, form needed, form uploaded). */
final class BrokerNoticeMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $lines */
    public function __construct(public readonly string $heading, public readonly string $broker, public readonly array $lines, public readonly string $button, public readonly string $link) {}

    public static function welcome(string $broker, string $brokerage, string $team, string $link, bool $newAccount, bool $needsForm): self
    {
        $lines = ["{$team} has joined Team to Team Referrals and named you as its broker at {$brokerage}. We’ve made you a broker account, where you approve your teams, see their referrals, countersign referral agreements and keep the signed copies."];
        if ($needsForm) {
            $lines[] = 'Please upload your brokerage’s referral form when you first sign in. Referrals sent to your teams are signed on it, so teams can’t send them referrals until it’s in place.';
        }
        $lines[] = 'Referral fees are paid only brokerage to brokerage. We take no part of them.';

        return new self("Your broker account for {$brokerage}", $broker, $lines, $newAccount ? 'Set your password' : 'Open your broker office', $link);
    }

    public static function formNeeded(string $broker, string $brokerage, string $teams, ?string $sender, int $waiting, string $link): self
    {
        $lines = [$sender !== null ? "{$sender} wants to send a referral to {$teams}, a team at {$brokerage}." : "Your teams on Team to Team Referrals ({$teams}) chose to use {$brokerage}’s own referral form."];
        $lines[] = 'Please upload it (a PDF); you can replace it at any time. Until then, referrals to your teams are signed on the Team to Team standard broker-to-broker agreement, which you countersign as usual.';
        if ($waiting > 0) {
            $lines[] = $waiting.' '.($waiting === 1 ? 'team is' : 'teams are').' waiting to send referrals. We’ll tell them as soon as it’s uploaded.';
        }

        return new self("Upload {$brokerage}’s referral form", $broker, $lines, 'Upload your referral form', $link);
    }

    public static function formUploaded(string $broker, string $brokerage, string $by, string $link): self
    {
        return new self("A referral form was uploaded for {$brokerage}", $broker, ["{$by}, a team owner at {$brokerage}, uploaded the brokerage’s referral form. Referral agreements into your teams will be signed on it, and you still countersign each one.",
            'If it isn’t the right form, you can replace it in your broker office.'], 'Check the form', $link);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.broker-notice', with: ['heading' => $this->heading, 'broker' => $this->broker, 'lines' => $this->lines, 'button' => $this->button, 'link' => $this->link]);
    }
}

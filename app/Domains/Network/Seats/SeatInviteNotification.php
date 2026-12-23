<?php

declare(strict_types=1);

namespace App\Domains\Network\Seats;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class SeatInviteNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, mixed>  $details  what the branded email shows (first name, fee, expiry…); empty for the plain email */
    public function __construct(public readonly string $group, public readonly string $territory, public readonly string $url, public readonly string $inviter, public readonly array $details = []) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage|SeatInviteMail
    {
        if ($this->details !== []) {
            /** @var array{first: ?string, inviter: string, network: string, industry: string, industrySlug?: string, city: string, url: string, expires: string, fee: int, freeDays: int, feeOn: bool, company: string, support: string} $d */
            $d = [...$this->details, 'inviter' => $this->inviter, 'network' => $this->group, 'city' => $this->territory, 'url' => $this->url];

            // Invitations go to an email address (on-demand); a user would be reached at their own email.
            $to = $notifiable instanceof \Illuminate\Notifications\AnonymousNotifiable ? (string) ($notifiable->routes['mail'] ?? '') : (string) data_get($notifiable, 'email');

            return (new SeatInviteMail($d))->to($to);
        }

        return (new MailMessage)
            ->subject("{$this->inviter} invited you to hold {$this->territory} in {$this->group}")
            ->line("You’re invited to take the {$this->territory} seat in {$this->group} on Team to Team Referrals: one verified pro per territory, exchanging tracked referrals across the country.")
            ->action('Accept the invitation', $this->url)
            ->line('The invitation is valid for 14 days. If you don’t have an account yet, you’ll create one first.');
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Network\Groups\Helpers;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Invitation to help run a network, as a co-owner or network assistant. */
final class NetworkHelperInviteMail extends Mailable
{
    use Queueable;

    /** @param  array{first: string, inviter: string, network: string, role: string, url: string, expires: string, company: string}  $d */
    public function __construct(public readonly array $d) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->d['inviter']} invited you to help run {$this->d['network']}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.network-helper-invite', with: ['d' => $this->d, 'roleName' => NetworkHelpers::ROLES[$this->d['role']] ?? 'Network assistant']);
    }
}

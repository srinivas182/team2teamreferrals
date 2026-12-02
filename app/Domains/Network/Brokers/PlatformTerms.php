<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Content\Tokens;
use App\Domains\Platform\Settings\Settings;

/**
 * The Platform Terms each participating broker accepts once, when approving a team of their agents. The platform is
 * a software provider only: it holds no real estate licence, takes no part in any transaction and receives no share
 * of any commission or referral fee. Referral fees pass only brokerage to brokerage, under each referral's own
 * agreement. Teams pay only the flat Platform Usage Fee for the software (UsageFee).
 *
 * The wording is a draft until a super admin records the attorney's approval of this version; until then every
 * screen that shows it says "Draft, awaiting attorney approval".
 */
final class PlatformTerms
{
    public const VERSION = '2026-12-draft-2';

    /** @return array{company: string, state: string, approved: bool, approved_by: ?string, approved_at: ?string} */
    public static function get(): array
    {
        $s = app(Settings::class);
        $company = Tokens::company();
        $state = trim((string) $s->get('general.governing_state')) ?: 'Utah';

        return ['company' => $company['company_legal_name'], 'state' => $state,
            'approved' => $s->get('network.agreement.approved_version') === self::VERSION,
            'approved_by' => $s->get('network.agreement.approved_by'), 'approved_at' => $s->get('network.agreement.approved_at')];
    }

    /** Record that an attorney approved this version of the terms. */
    public static function approve(string $attorney, ?int $userId): void
    {
        $s = app(Settings::class);
        $s->set('network.agreement.approved_version', self::VERSION, userId: $userId);
        $s->set('network.agreement.approved_by', $attorney, userId: $userId);
        $s->set('network.agreement.approved_at', now()->toDateString(), userId: $userId);
    }

    /**
     * The Platform Terms, filled in for one participating brokerage.
     *
     * @return list<array{title: string, text: string}>
     */
    public static function terms(?string $brokerage = null): array
    {
        $p = self::get();
        $party = $brokerage ?? 'the participating brokerage';

        return [
            ['title' => 'Parties', 'text' => "These Platform Terms are between {$p['company']} (“Team to Team”), which provides the Team to Team Referrals software, and {$party} (the “Brokerage”), through the broker who accepts them."],
            ['title' => 'Purpose', 'text' => 'The Brokerage lets its agents use Team to Team Referrals to give client referrals to, and receive them from, agents of other participating brokerages. The broker has reviewed the team named on this approval and agrees that its agents may take part.'],
            ['title' => 'A software provider only', 'text' => 'Team to Team is not a real estate brokerage, holds no real estate licence and takes no part in any transaction. It does not receive, hold or share any commission or referral fee, and it is paid nothing that depends on a referral being made, accepted or closed. Teams pay Team to Team only a flat monthly Platform Usage Fee for using the software.'],
            ['title' => 'Referral fees', 'text' => 'Any referral fee is agreed for each referral in its own referral agreement, signed by both agents and countersigned by both brokers, and is paid only from one brokerage to the other, never to or from an agent directly. Team to Team is not a party to those agreements.'],
            ['title' => 'Licences and supervision', 'text' => 'The Brokerage keeps its licences active, supervises its agents as its state requires, and tells Team to Team promptly if an agent’s or the Brokerage’s licence lapses or is restricted.'],
            ['title' => 'Compliance', 'text' => 'The Brokerage follows the federal Real Estate Settlement Procedures Act, its state’s licence law and rules, and any duty to tell clients about referral fees in writing.'],
            ['title' => 'Records', 'text' => 'The Brokerage keeps its own records of referrals, closings and fees for at least the period its state requires. Team to Team keeps the referral history and signed agreements available to the Brokerage while it takes part.'],
            ['title' => 'Ending', 'text' => 'Either party may end these terms with written notice. The Brokerage may also withdraw its approval of a team at any time; the team then stops sending and receiving new referrals. Referrals already agreed carry on under their own agreements.'],
            ['title' => 'Governing law and signatures', 'text' => "These terms are governed by the laws of the State of {$p['state']}. The parties agree to sign electronically; a typed name, with the time, IP address and device recorded, is the broker’s signature."],
        ];
    }

    /** A fingerprint of the exact wording a broker accepts, kept with the signature. */
    public static function hash(?string $brokerage): string
    {
        return hash('sha256', self::VERSION.'|'.json_encode(self::terms($brokerage)));
    }
}

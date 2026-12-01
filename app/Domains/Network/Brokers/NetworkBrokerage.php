<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Platform\Settings\Settings;

/**
 * The network brokerage (Red Rock Realty, Utah) that runs Team to Team for real estate, the fees it sets, and the
 * master Network Broker Agreement each participating broker signs once when approving a team.
 *
 * The three-way model: on each referral that closes, the receiving brokerage pays the referring brokerage the
 * referral fee (default 25%) and the network brokerage the network fee (default 5%), both as a share of the gross
 * commission the receiving brokerage earns on that transaction, always brokerage to brokerage.
 *
 * The agreement wording below is a draft until a super admin records the attorney's approval of this version; until
 * then every screen that shows it says "Draft, awaiting attorney approval".
 */
final class NetworkBrokerage
{
    public const AGREEMENT_VERSION = '2026-12-draft-1';

    public const DEFAULTS = ['name' => 'Red Rock Realty', 'state' => 'UT', 'broker_name' => '', 'broker_email' => '', 'license' => '', 'network_fee' => '5', 'referral_fee' => '25'];

    /** @return array{name: string, state: string, broker_name: string, broker_email: string, license: string, network_fee: int, referral_fee: int, approved: bool, approved_by: ?string, approved_at: ?string} */
    public static function get(): array
    {
        $s = app(Settings::class);
        $v = [];
        foreach (self::DEFAULTS as $k => $d) {
            $v[$k] = (string) $s->get("network.brokerage.{$k}", $d);
        }

        return ['name' => $v['name'], 'state' => $v['state'], 'broker_name' => $v['broker_name'], 'broker_email' => $v['broker_email'], 'license' => $v['license'],
            'network_fee' => (int) $v['network_fee'], 'referral_fee' => (int) $v['referral_fee'],
            'approved' => $s->get('network.agreement.approved_version') === self::AGREEMENT_VERSION,
            'approved_by' => $s->get('network.agreement.approved_by'), 'approved_at' => $s->get('network.agreement.approved_at')];
    }

    /** @param array<string, string|int> $values */
    public static function save(array $values, ?int $userId): void
    {
        $s = app(Settings::class);
        foreach (array_keys(self::DEFAULTS) as $k) {
            if (array_key_exists($k, $values)) {
                $s->set("network.brokerage.{$k}", (string) $values[$k], userId: $userId);
            }
        }
    }

    /** Record that an attorney approved this version of the master agreement. */
    public static function approveAgreement(string $attorney, ?int $userId): void
    {
        $s = app(Settings::class);
        $s->set('network.agreement.approved_version', self::AGREEMENT_VERSION, userId: $userId);
        $s->set('network.agreement.approved_by', $attorney, userId: $userId);
        $s->set('network.agreement.approved_at', now()->toDateString(), userId: $userId);
    }

    /**
     * The master Network Broker Agreement, filled in for one participating brokerage.
     *
     * @return list<array{title: string, text: string}>
     */
    public static function agreement(?string $brokerage = null): array
    {
        $n = self::get();
        $party = $brokerage ?? 'the participating brokerage';

        return [
            ['title' => 'Parties', 'text' => "This Network Broker Agreement is between {$n['name']}, a real estate brokerage licensed in {$n['state']} (the “Network Brokerage”), and {$party} (the “Participating Brokerage”), through the broker who signs it."],
            ['title' => 'Purpose', 'text' => 'The Participating Brokerage lets its agents use Team to Team Referrals to give client referrals to, and receive them from, agents of other participating brokerages. The broker has reviewed the team named on this approval and agrees that its agents may take part under this agreement.'],
            ['title' => 'Fees on each referral', 'text' => "When a client referred through Team to Team closes with an agent of a receiving brokerage, the receiving brokerage pays (a) the referring brokerage the referral fee set in that referral’s agreement (by default {$n['referral_fee']}%), and (b) the Network Brokerage a network fee of {$n['network_fee']}%, each as a share of the gross commission the receiving brokerage earns on that transaction. The receiving brokerage keeps the rest."],
            ['title' => 'Paid brokerage to brokerage', 'text' => 'All fees are paid only between licensed brokerages, never to or from an agent directly, within 30 days after the receiving brokerage receives its commission. Team to Team Referrals does not collect or hold any fee.'],
            ['title' => 'Each referral’s agreement', 'text' => 'Each referral has its own referral agreement, signed by both agents and countersigned by both brokers, naming the client, the property or need, and the percentages. This master agreement applies wherever a referral’s agreement is silent; if they conflict, the referral’s agreement governs that referral.'],
            ['title' => 'Licences and supervision', 'text' => 'Each brokerage keeps its licences active, supervises its agents as its state requires, and tells the Network Brokerage promptly if an agent’s or the brokerage’s licence lapses or is restricted.'],
            ['title' => 'Compliance', 'text' => 'Each party follows the federal Real Estate Settlement Procedures Act, its state’s licence law and rules, and any duty to tell clients about referral fees in writing. No fee is paid for any referral of a settlement service other than real estate brokerage.'],
            ['title' => 'Records and disputes', 'text' => 'Each party keeps records of referrals, closings and fees for at least the period its state requires, and shares them with the other on request. Disputes are first discussed in good faith, then taken to mediation in Utah before any other action.'],
            ['title' => 'Term', 'text' => 'Either party may end this agreement with 30 days’ written notice. Fees on referrals made before it ends are still owed when those clients close.'],
            ['title' => 'Governing law and signatures', 'text' => 'This agreement is governed by the laws of the State of Utah. The parties agree to sign it electronically; a typed name, with the time, IP address and device recorded, is the broker’s signature.'],
        ];
    }

    /** A fingerprint of the exact wording a broker signs, kept with the signature. */
    public static function agreementHash(?string $brokerage): string
    {
        return hash('sha256', self::AGREEMENT_VERSION.'|'.json_encode(self::agreement($brokerage)));
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Identity\Actions\PasswordSetupToken;
use App\Domains\Identity\Models\User;
use App\Domains\Network\Seats\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use stdClass;

/**
 * Brokerage accounts. A brokerage is created the first time a team names its broker (one per broker email), with a
 * login for the broker; every later team naming the same broker joins it. The broker is welcomed by email (a "set
 * your password" link the first time) and, on first sign-in, asked for their referral form. Their back office shows
 * their teams, referrals, agreements to countersign, signed agreements, fees and the form.
 */
final class Brokerages
{
    /**
     * Find or create the brokerage for a broker email, and its login.
     *
     * @param  array{brokerage_name: string, broker_name: string, broker_email: string, broker_license: string, license_state: string}  $data
     * @return array{0: stdClass, 1: bool} the brokerage, and whether its account was just created
     */
    public static function ensure(array $data): array
    {
        $email = strtolower(trim($data['broker_email']));
        $row = DB::table('brokerages')->where('broker_email', $email)->first();
        if ($row === null) {
            $id = DB::table('brokerages')->insertGetId(['name' => $data['brokerage_name'], 'broker_name' => $data['broker_name'], 'broker_email' => $email,
                'broker_license' => $data['broker_license'], 'license_state' => strtoupper($data['license_state']), 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('brokerages')->where('id', $id)->first();
        }
        assert($row !== null);
        $created = false;
        if ($row->user_id === null) {
            $user = User::query()->where('email', $email)->first();
            if ($user === null) {
                [$first, $last] = array_pad(explode(' ', trim($data['broker_name']), 2), 2, '');
                $user = User::query()->create(['first_name' => $first ?: 'Broker', 'last_name' => $last, 'email' => $email, 'password' => Str::password(48)]);
                $user->forceFill(['email_verified_at' => now()])->save();
                $created = true;
            }
            DB::table('brokerages')->where('id', $row->id)->update(['user_id' => $user->id, 'updated_at' => now()]);
            $row->user_id = $user->id;
        }

        return [$row, $created];
    }

    /** Welcome the broker for a team that named them (with a set-password link if their login is new). */
    public static function welcome(stdClass $brokerage, Team $team, bool $newAccount): void
    {
        if (str_ends_with((string) $brokerage->broker_email, '.invalid')) {
            return; // demo brokers never get email
        }
        $user = User::query()->find((int) $brokerage->user_id);
        $link = $newAccount && $user !== null ? url('/reset-password/'.PasswordSetupToken::for($user).'?email='.urlencode((string) $user->email)) : url('/broker/office');
        Mail::to((string) $brokerage->broker_email)->queue(BrokerNoticeMail::welcome((string) $brokerage->broker_name, (string) $brokerage->name, $team->name, $link, $newAccount,
            BrokerageForms::current((int) $brokerage->id) === null));
    }

    /** The brokerage a person is the broker of, if any. */
    public static function forUser(User $user): ?stdClass
    {
        return DB::table('brokerages')->where('user_id', $user->id)->first();
    }

    /** The brokerage of the team's current broker (approved or not yet). */
    public static function forTeam(Team $team): ?stdClass
    {
        $row = Brokers::current($team);
        if ($row === null || $row->brokerage_id === null || in_array($row->status, ['declined', 'replaced'], true)) {
            return null;
        }

        return DB::table('brokerages')->where('id', $row->brokerage_id)->first();
    }

    /**
     * The team rows that are this brokerage's now (one per team: its current brokerage).
     *
     * @return \Illuminate\Support\Collection<int, stdClass>
     */
    public static function teamRows(int $brokerageId): \Illuminate\Support\Collection
    {
        return DB::table('team_brokerages as b')->join('teams as t', 't.id', '=', 'b.team_id')->where('b.brokerage_id', $brokerageId)
            ->whereIn('b.id', DB::table('team_brokerages')->selectRaw('max(id)')->groupBy('team_id'))->orderBy('t.name')
            ->get(['b.*', 't.name as team_name', 't.leader_id']);
    }
}

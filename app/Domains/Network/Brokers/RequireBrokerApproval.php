<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Referrals\Referral;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a team waiting for its broker on the Brokerage page. Still open: the Brokerage page itself, account and
 * notification settings, and the clients the team had already accepted (a team changing brokerage keeps working them).
 */
final class RequireBrokerApproval
{
    private const OPEN = ['app/brokerage', 'app/brokerage/*', 'app/settings', 'app/settings/*', 'app/notifications', 'app/notifications/*', 'app/pipeline'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || $user->isStaff() || ! $request->is('app', 'app/*') || $request->is(...self::OPEN)) {
            return $next($request);
        }
        $team = Team::of($user);
        if ($team === null || ! Brokers::gated($team) || $this->acceptedClient($request, $team)) {
            return $next($request);
        }

        return $request->expectsJson() ? response()->json(['message' => 'Your broker hasn’t approved your team yet.'], 403) : redirect()->to('/app/brokerage');
    }

    /** A referral the team had already accepted: it can keep working it. */
    private function acceptedClient(Request $request, Team $team): bool
    {
        if (! preg_match('#^app/referrals/([0-9A-Za-z]{26})(/|$)#', $request->path(), $m)) {
            return false;
        }
        $ref = Referral::query()->where('ulid', $m[1])->first(['id', 'status', 'receiver_team_id']);

        return $ref !== null && $ref->status === 'accepted' && $ref->receiver_team_id === $team->id;
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Network\Groups\Models;

use App\Domains\Network\Industries\Models\Industry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A network of pros in one industry: one seat per territory. Rules and pricing are set per group.
 *
 * @property ?\Illuminate\Support\Carbon $training_retake_at
 * @property int $id
 * @property int $industry_id
 * @property-read Industry $industry every group belongs to an industry (required foreign key)
 * @property string $slug
 * @property string $name
 * @property ?string $description
 * @property string $status
 * @property string $visibility
 * @property ?string $photo_path
 * @property bool $is_launch
 * @property bool $is_private
 * @property bool $is_sandbox
 * @property ?string $region
 * @property ?int $parent_group_id
 * @property array{accept_hours: int, first_contact_hours: int, update_days: int, challenge_days: int, challenge_threshold: int, company_cap_pct: int, waitlist: string} $rules
 * @property array{free_join?: bool, seat_price?: int, founding_price?: int, free_days?: int, trial_months?: int, window_days?: int, min_referrals?: int, reminder_days?: int, small_group_teams?: int, sharing_reward?: bool, annual_months_free?: int, discounts?: array<int|string, int>} $pricing (older groups may lack the newer keys)
 */
final class Group extends Model
{
    protected $fillable = ['industry_id', 'slug', 'name', 'description', 'photo_path', 'visibility', 'status', 'is_launch', 'is_private', 'region', 'parent_group_id', 'company_id', 'rules', 'pricing'];

    protected $attributes = ['status' => 'draft', 'visibility' => 'open', 'is_launch' => false, 'is_private' => false, 'region' => null, 'parent_group_id' => null, 'company_id' => null, 'description' => null, 'photo_path' => null];

    protected function casts(): array
    {
        return ['training_retake_at' => 'datetime', 'rules' => 'array', 'pricing' => 'array', 'is_launch' => 'boolean', 'is_private' => 'boolean', 'is_sandbox' => 'boolean'];
    }

    /**
     * Groups members can find and apply to. Private company networks are never listed.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Group>  $query
     */
    public function scopeListed(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where('is_private', false)->where('status', 'live');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Domains\Identity\Models\User, $this> */
    public function owners(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Domains\Identity\Models\User::class, 'group_owners')->withTimestamps();
    }

    public function isOwnedBy(?\App\Domains\Identity\Models\User $user): bool
    {
        return $user !== null && $this->owners()->whereKey($user->getKey())->exists();
    }

    /** A rule with its default, so groups created before a rule existed still behave correctly. */
    public function rule(string $key): int|string|bool|null
    {
        /** @var int|string|bool|null */
        return [...self::defaultRules(), ...$this->rules][$key];
    }

    /** @return BelongsTo<Industry, $this> */
    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class);
    }

    /** @return array{accept_hours: int, first_contact_hours: int, update_days: int, challenge_days: int, challenge_threshold: int, company_cap_pct: int, waitlist: string, grace_days: int, release_days: int, offer_hours: int, auto_approve: bool, training_required: bool, training_grace_days: int, training_since: ?string} */
    public static function defaultRules(): array
    {
        return ['accept_hours' => 24, 'first_contact_hours' => 24, 'update_days' => 7, 'challenge_days' => 60, 'challenge_threshold' => 70, 'company_cap_pct' => 25, 'waitlist' => 'trust', 'grace_days' => 7, 'release_days' => 30, 'offer_hours' => 72, 'auto_approve' => false, 'training_required' => true, 'training_grace_days' => 14, 'training_since' => null,
            'credit_sent' => 1, 'credit_closed' => 2, 'credit_received' => -1, 'min_balance_enabled' => false, 'min_balance' => -5];
    }

    protected static function booted(): void
    {
        // Website figures ("from $10 a month") follow pricing changes at once.
        self::saved(function (self $g): void {
            if ($g->wasChanged('pricing')) {
                \App\Domains\Content\Tokens::forget();
            }
        });
    }

    /** @return array{free_join: bool, seat_price: int, founding_price: int, free_days: int, window_days: int, min_referrals: int, reminder_days: int, small_group_teams: int, sharing_reward: bool, annual_months_free: int, discounts: array<int|string, int>} */
    public static function defaultPricing(Industry $industry): array
    {
        // Founders pay the same, locked while they hold the seat. Multi-city discounts off by default.
        // A $49 monthly platform fee per city per group after 60 free days, waived while the team sends at least one
        // qualified referral in any 60 days (Tier A only, where it's allowed), and for everyone while the group has under 5 teams.
        return ['free_join' => true, 'seat_price' => 49, 'founding_price' => 49, 'free_days' => 60, 'window_days' => 60, 'min_referrals' => 1, 'reminder_days' => 20, 'small_group_teams' => 5, 'sharing_reward' => $industry->tier->allowsSharingReward(), 'annual_months_free' => 2, 'discounts' => ['2' => 0, '5' => 0, '20' => 0]];
    }
}

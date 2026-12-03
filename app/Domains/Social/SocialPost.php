<?php

declare(strict_types=1);

namespace App\Domains\Social;

use App\Domains\Network\Groups\Models\Group;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A celebration post for the platform's social pages. Drafted from a network's results, approved by the network's
 * owner, then published (see Publisher). Platform staff can pause or pull any post.
 *
 * @property int $id
 * @property string $ulid
 * @property int $group_id
 * @property string $kind
 * @property string $period_key
 * @property string $headline
 * @property array<string, mixed> $data
 * @property string $caption
 * @property string $status
 * @property ?string $media_key
 * @property bool $has_video
 * @property ?int $approved_by
 * @property ?\Illuminate\Support\Carbon $approved_at
 * @property ?int $decided_by
 * @property ?string $note
 * @property ?\Illuminate\Support\Carbon $published_at
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read Group $group
 */
final class SocialPost extends Model
{
    use HasUlids;

    public const KINDS = ['top_senders' => 'Top referral senders', 'top_closers' => 'Top closers', 'milestone' => 'Milestone'];

    public const STATUSES = ['draft' => 'Waiting for approval', 'approved' => 'Approved, in the queue', 'paused' => 'Paused by the platform', 'published' => 'Published',
        'failed' => 'Couldn’t publish', 'rejected' => 'Rejected', 'pulled' => 'Pulled by the platform', 'expired' => 'Expired (not approved in time)'];

    /** Files rendered for each post: the Facebook image, the Instagram image, the story still and the reel. */
    public const FILES = ['square' => 'square.jpg', 'portrait' => 'portrait.jpg', 'story' => 'story.png', 'reel' => 'reel.mp4'];

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'has_video' => 'boolean', 'approved_at' => 'datetime', 'published_at' => 'datetime'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return HasMany<SocialPostTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(SocialPostTarget::class);
    }

    public function path(string $file): string
    {
        return 'social/'.$this->media_key.'-'.self::FILES[$file];
    }

    /** Public address of a rendered file (the platforms fetch images from it). */
    public function url(string $file): ?string
    {
        if ($this->media_key === null || ($file === 'reel' && ! $this->has_video)) {
            return null;
        }

        return Storage::disk('public')->url($this->path($file));
    }

    /** @return array<string, ?string> */
    public function urls(): array
    {
        return array_map(fn ($f) => $this->url($f), array_combine(array_keys(self::FILES), array_keys(self::FILES)));
    }
}

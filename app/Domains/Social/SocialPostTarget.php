<?php

declare(strict_types=1);

namespace App\Domains\Social;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One post on one platform: pending until published (or failed after 3 tries, or skipped).
 *
 * @property int $id
 * @property int $social_post_id
 * @property string $platform
 * @property string $status
 * @property ?string $external_id
 * @property ?string $url
 * @property ?string $error
 * @property int $attempts
 * @property ?\Illuminate\Support\Carbon $published_at
 * @property-read SocialPost $post
 */
final class SocialPostTarget extends Model
{
    public const PLATFORMS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube Shorts'];

    public const MAX_ATTEMPTS = 3;

    protected $guarded = ['id'];

    protected $casts = ['published_at' => 'datetime', 'attempts' => 'integer'];

    /** @return BelongsTo<SocialPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class, 'social_post_id');
    }
}

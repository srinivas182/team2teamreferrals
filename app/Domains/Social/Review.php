<?php

declare(strict_types=1);

namespace App\Domains\Social;

use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * What can happen to a post after it's drafted. The network's owner approves (no platform approval needed),
 * rejects or edits the caption; platform staff can pause, resume, pull (taking it down where the platform allows)
 * or retry a failed post.
 */
final class Review
{
    public function __construct(private readonly Channels $channels, private readonly Publisher $publisher) {}

    public function caption(SocialPost $post, string $caption): void
    {
        $this->must($post, ['draft']);
        $post->forceFill(['caption' => $caption])->save();
    }

    public function approve(SocialPost $post, User $by, ?string $caption = null): void
    {
        $this->must($post, ['draft']);
        if ($post->media_key === null) {
            throw ValidationException::withMessages(['post' => 'The images are still being made. Try again in a minute.']);
        }
        DB::transaction(function () use ($post, $by, $caption) {
            $post->forceFill(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now(), 'caption' => $caption ?? $post->caption])->save();
            foreach (array_keys(SocialPostTarget::PLATFORMS) as $p) {
                // YouTube takes video only.
                if ($p === 'youtube' && ! $post->has_video) {
                    continue;
                }
                $post->targets()->firstOrCreate(['platform' => $p], ['status' => 'pending']);
            }
        });
    }

    public function reject(SocialPost $post, User $by, ?string $reason): void
    {
        $this->must($post, ['draft']);
        $post->forceFill(['status' => 'rejected', 'decided_by' => $by->id, 'note' => $reason])->save();
    }

    public function pause(SocialPost $post, User $by): void
    {
        $this->must($post, ['approved', 'draft']);
        $post->forceFill(['status' => 'paused', 'decided_by' => $by->id, 'note' => 'Paused by the platform'.($post->status === 'draft' ? ' (before approval)' : '')])->save();
    }

    public function resume(SocialPost $post, User $by): void
    {
        $this->must($post, ['paused']);
        $back = $post->approved_at !== null ? 'approved' : 'draft';
        $post->forceFill(['status' => $back, 'decided_by' => $by->id, 'note' => null])->save();
        if ($back === 'approved') {
            $this->publisher->settle($post);
        }
    }

    /**
     * Stop a post anywhere, and take down what was already published where the platform allows it.
     *
     * @return list<string> platforms where it must be removed by hand
     */
    public function pull(SocialPost $post, User $by, ?string $reason): array
    {
        $this->must($post, ['draft', 'approved', 'paused', 'published', 'failed']);
        $manual = [];
        foreach ($post->targets()->get() as $t) {
            if ($t->status === 'published') {
                try {
                    if (! $this->channels->remove($t)) {
                        $manual[] = SocialPostTarget::PLATFORMS[$t->platform];

                        continue;
                    }
                } catch (Throwable $e) {
                    $manual[] = SocialPostTarget::PLATFORMS[$t->platform];
                    $t->forceFill(['error' => 'Couldn’t remove: '.mb_substr($e->getMessage(), 0, 400)])->save();

                    continue;
                }
                $t->forceFill(['status' => 'skipped', 'error' => 'Removed by the platform'])->save();
            } elseif ($t->status === 'pending') {
                $t->forceFill(['status' => 'skipped'])->save();
            }
        }
        $post->forceFill(['status' => 'pulled', 'decided_by' => $by->id, 'note' => $reason ?: 'Pulled by the platform'])->save();

        return $manual;
    }

    public function retry(SocialPost $post, User $by): void
    {
        $this->must($post, ['failed']);
        $post->targets()->where('status', 'failed')->update(['status' => 'pending', 'attempts' => 0, 'error' => null]);
        $post->forceFill(['status' => 'approved', 'decided_by' => $by->id])->save();
    }

    /** @param list<string> $allowed */
    private function must(SocialPost $post, array $allowed): void
    {
        if (! in_array($post->status, $allowed, true)) {
            throw ValidationException::withMessages(['post' => 'This post is '.mb_strtolower(SocialPost::STATUSES[$post->status] ?? $post->status).', so that can’t be done now.']);
        }
    }
}

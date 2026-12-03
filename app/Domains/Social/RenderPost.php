<?php

declare(strict_types=1);

namespace App\Domains\Social;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Draws a post's images and reel (a reel takes about 20 seconds), then tells the network's owners it's ready. */
final class RenderPost implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(public readonly int $postId) {}

    public function handle(): void
    {
        $post = SocialPost::query()->find($this->postId);
        if ($post !== null) {
            Drafts::render($post);
        }
    }
}

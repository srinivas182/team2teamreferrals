<?php

declare(strict_types=1);

namespace App\Domains\Social\Http;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Seo\SeoData;
use App\Domains\Social\Accounts;
use App\Domains\Social\Review;
use App\Domains\Social\SocialPost;
use App\Domains\Social\SocialPostTarget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A network owner's celebration posts: preview the images and reel, edit the caption, approve or reject. */
final class OwnerSocialController
{
    public function __construct(private readonly Review $review) {}

    public function index(Request $request, Group $group): Response
    {
        $this->authorise($request, $group);

        return Inertia::render('app/group/Social', [
            'group' => ['slug' => $group->slug, 'name' => $group->name, 'eligible' => $group->industry->tier === \App\Domains\Network\Industries\Tier::Open],
            'posts' => SocialPost::query()->with('targets')->where('group_id', $group->id)->orderByDesc('id')->limit(60)->get()->map(fn (SocialPost $p) => self::present($p))->values(),
            'statuses' => SocialPost::STATUSES,
            'accounts' => app(Accounts::class)->status(),
            'seo' => SeoData::private($group->name.': social posts')->toArray(),
        ]);
    }

    public function update(Request $request, Group $group, SocialPost $post): RedirectResponse
    {
        $this->authorise($request, $group, $post);
        $this->review->caption($post, $this->captionFrom($request));

        return back()->with('status', 'social-saved');
    }

    public function approve(Request $request, Group $group, SocialPost $post): RedirectResponse
    {
        $this->authorise($request, $group, $post);
        $this->review->approve($post, $this->user($request), $request->has('caption') ? $this->captionFrom($request) : null);

        return back()->with('status', 'social-approved');
    }

    public function reject(Request $request, Group $group, SocialPost $post): RedirectResponse
    {
        $this->authorise($request, $group, $post);
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $this->review->reject($post, $this->user($request), $d['reason'] ?? null);

        return back()->with('status', 'social-rejected');
    }

    /** @return array<string, mixed> */
    public static function present(SocialPost $p): array
    {
        return [
            'id' => $p->ulid, 'kind' => $p->kind, 'kindLabel' => SocialPost::KINDS[$p->kind], 'period' => $p->kind === 'milestone' ? $p->period_key.' referrals closed' : (string) ($p->data['label'] ?? $p->period_key),
            'headline' => $p->headline, 'caption' => $p->caption, 'status' => $p->status, 'note' => $p->note,
            'ready' => $p->media_key !== null, 'media' => $p->urls(),
            'teams' => array_values(array_map(fn ($i) => ['name' => (string) $i['name'], 'place' => (string) $i['place'], 'value' => (int) $i['value'], 'unit' => (string) $i['unit']], (array) ($p->data['items'] ?? []))),
            'created' => $p->created_at->toDateString(), 'approvedAt' => $p->approved_at?->toDateString(), 'publishedAt' => $p->published_at?->toDateString(),
            'targets' => $p->targets->map(fn (SocialPostTarget $t) => ['platform' => $t->platform, 'label' => SocialPostTarget::PLATFORMS[$t->platform], 'status' => $t->status, 'url' => $t->url, 'error' => $t->error, 'attempts' => $t->attempts])->values(),
        ];
    }

    private function captionFrom(Request $request): string
    {
        return trim((string) $request->validate(['caption' => ['required', 'string', 'min:20', 'max:2000']])['caption']);
    }

    private function authorise(Request $request, Group $group, ?SocialPost $post = null): void
    {
        $u = $this->user($request);
        abort_unless($group->isOwnedBy($u) || $u->isStaff(), 403);
        abort_if($post !== null && $post->group_id !== $group->id, 404);
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}

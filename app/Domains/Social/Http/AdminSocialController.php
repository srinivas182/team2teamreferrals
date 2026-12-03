<?php

declare(strict_types=1);

namespace App\Domains\Social\Http;

use App\Domains\Identity\Models\User;
use App\Domains\Platform\Settings\Settings;
use App\Domains\Seo\SeoData;
use App\Domains\Social\Accounts;
use App\Domains\Social\Drafts;
use App\Domains\Social\Publisher;
use App\Domains\Social\Review;
use App\Domains\Social\SocialPost;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Admin → Social media: connect the platform's Facebook Page, Instagram and YouTube channel, set the pace, and
 * pause, pull or retry any post.
 */
final class AdminSocialController
{
    public function __construct(private readonly Settings $s, private readonly Accounts $accounts, private readonly Review $review, private readonly Publisher $publisher) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $q = SocialPost::query()->with(['targets', 'group'])->orderByDesc('id');
        if (isset(SocialPost::STATUSES[$status])) {
            $q->where('status', $status);
        }

        return Inertia::render('admin/social/Index', [
            'posts' => $q->limit(100)->get()->map(fn (SocialPost $p) => [...OwnerSocialController::present($p), 'group' => $p->group->name, 'groupSlug' => $p->group->slug])->values(),
            'counts' => SocialPost::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'statuses' => SocialPost::STATUSES,
            'filter' => $status,
            'accounts' => $this->accounts->status(),
            'settings' => [
                'paused' => $this->publisher->paused(), 'dailyCap' => $this->publisher->dailyCap(), 'gapMinutes' => $this->publisher->gapMinutes(),
                'metaAppId' => $this->s->get('social.meta.app_id'), 'metaSecret' => $this->s->masked('social.meta.app_secret'), 'pageWanted' => $this->s->get('social.meta.page_wanted'),
                'googleClientId' => $this->s->get('social.youtube.client_id'), 'googleSecret' => $this->s->masked('social.youtube.client_secret'),
                'googleFromCalendar' => ! $this->s->has('social.youtube.client_id') && $this->s->has('integrations.google.client_id'),
                'metaReady' => $this->accounts->metaApp() !== null, 'googleReady' => $this->accounts->googleClient() !== null,
            ],
            'redirects' => ['meta' => Accounts::redirectUri('meta'), 'youtube' => Accounts::redirectUri('youtube')],
            'status' => session('status'),
            'seo' => SeoData::private('Social media')->toArray(),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'paused' => ['required', 'boolean'], 'daily_cap' => ['required', 'integer', 'min:1', 'max:20'], 'gap_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'meta_app_id' => ['nullable', 'string', 'max:40', 'regex:/^\d*$/'], 'meta_app_secret' => ['nullable', 'string', 'max:100'], 'page_wanted' => ['nullable', 'string', 'max:40', 'regex:/^\d*$/'],
            'google_client_id' => ['nullable', 'string', 'max:200'], 'google_client_secret' => ['nullable', 'string', 'max:100'],
        ]);
        $by = $this->user($request)->id;
        $this->s->set('social.paused', $d['paused'] ? '1' : '0', false, $by);
        $this->s->set('social.daily_cap', (string) $d['daily_cap'], false, $by);
        $this->s->set('social.gap_minutes', (string) $d['gap_minutes'], false, $by);
        $this->s->set('social.meta.app_id', $d['meta_app_id'] ?? null, false, $by);
        $this->s->set('social.meta.page_wanted', $d['page_wanted'] ?? null, false, $by);
        $this->s->set('social.youtube.client_id', $d['google_client_id'] ?? null, false, $by);
        // A blank secret keeps the saved one.
        foreach (['meta_app_secret' => 'social.meta.app_secret', 'google_client_secret' => 'social.youtube.client_secret'] as $field => $key) {
            if (! empty($d[$field])) {
                $this->s->set($key, (string) $d[$field], true, $by);
            }
        }

        return back()->with('status', 'social-settings');
    }

    public function connect(Request $request, string $provider): RedirectResponse
    {
        $state = Str::random(40);
        $request->session()->put('social_oauth_state', $state);
        try {
            return redirect()->away($this->accounts->authorizeUrl($provider, $state));
        } catch (Throwable $e) {
            return back()->withErrors(['connect' => $e->getMessage()]);
        }
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $state = (string) $request->session()->pull('social_oauth_state');
        if ($state === '' || ! hash_equals($state, (string) $request->query('state'))) {
            return redirect('/admin/social')->withErrors(['connect' => 'That sign-in link has expired. Try Connect again.']);
        }
        if ($request->query('error') || ! $request->query('code')) {
            return redirect('/admin/social')->withErrors(['connect' => 'The sign-in was cancelled.']);
        }
        try {
            $name = $provider === 'meta' ? $this->accounts->finishMeta((string) $request->query('code'), $this->user($request)->id)
                : $this->accounts->finishYoutube((string) $request->query('code'), $this->user($request)->id);
        } catch (Throwable $e) {
            report($e);

            return redirect('/admin/social')->withErrors(['connect' => 'Couldn’t connect: '.mb_substr($e->getMessage(), 0, 200)]);
        }

        return redirect('/admin/social')->with('status', 'social-connected')->with('connected', $name);
    }

    public function disconnect(Request $request, string $provider): RedirectResponse
    {
        $this->accounts->disconnect($provider, $this->user($request)->id);

        return back()->with('status', 'social-disconnected');
    }

    public function act(Request $request, SocialPost $post, string $action): RedirectResponse
    {
        $by = $this->user($request);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null;
        $manual = [];
        match ($action) {
            'pause' => $this->review->pause($post, $by),
            'resume' => $this->review->resume($post, $by),
            'retry' => $this->review->retry($post, $by),
            'pull' => $manual = $this->review->pull($post, $by, $reason),
            default => abort(404),
        };

        return back()->with('status', $manual === [] ? 'social-'.$action : 'social-pulled-manual')->with('manual', $manual);
    }

    /** Draft this month's posts now (normally drafted each morning in the first week). */
    public function draftNow(): RedirectResponse
    {
        $n = Drafts::run();

        return back()->with('status', $n > 0 ? 'social-drafted' : 'social-nothing');
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}

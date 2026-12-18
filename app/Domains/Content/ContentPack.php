<?php

declare(strict_types=1);

namespace App\Domains\Content;

use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The default content pack: the core pages with real copy from the section library, published, so a fresh install
 * shows a finished site. Pages someone has edited are never overwritten: only missing pages, and untouched drafts
 * from "Create core pages", are filled.
 */
final class ContentPack
{
    /** @return array<string, array{title: string, template: string, summary: string, sections: list<string>, blocks?: list<array<string, mixed>>}> */
    public static function corePages(): array
    {
        return [
            'how-it-works' => ['title' => 'How it works', 'template' => 'page', 'sections' => ['steps_how', 'steps_client', 'features_trust', 'faq_privacy', 'cta_reserve'],
                'summary' => '{site_name} works in three steps: claim the seat for your city, send and receive referrals with each client’s consent, and track every referral from acceptance to close.'],
            'pricing' => ['title' => 'Pricing', 'template' => 'landing', 'sections' => ['pricing_seat', 'value_city', 'pricing_addons', 'value_guarantee', 'faq_pricing', 'cta_reserve'],
                'summary' => 'Joining {site_name} is free with no card. You pay nothing for {free_days} days and nothing until your first closed referral in your city; then a flat Platform Usage Fee of {seat_price} a month per city, billed on the 1st, with {annual_months_free} months free when paid yearly. We never take a share of referral fees.'],
            'about' => ['title' => 'About {site_name}', 'template' => 'page', 'sections' => ['stats_network', 'features_why', 'cta_contact'],
                'summary' => '{site_name} is a US referral network for {industries} industries that gives one verified pro per city a seat, so trusted teams can pass clients to each other and track every referral.',
                'blocks' => [['type' => 'rich_text', 'html' => '<p>Good referrals depend on trust. We built {site_name} so that when a client moves or needs help in another city, the pro they already trust can hand them to someone just as reliable, and both can see the referral through.</p><p>Every member is verified, scored on how they serve referrals, and held to clear rules on consent, deadlines and fees.</p>']]],
            'faq' => ['title' => 'Questions and answers', 'template' => 'page', 'sections' => ['faq_general', 'faq_fees', 'faq_pricing', 'faq_privacy', 'cta_contact'],
                'summary' => 'Answers to common questions about {site_name}: who can join, what it costs, how referral fees work in each industry, and how client consent and privacy are handled.'],
            'cost-data' => ['title' => 'How we get our cost data', 'template' => 'page', 'sections' => ['cta_contact'],
                'summary' => 'Cost figures on {site_name} industry pages come from public sources we cite and date on each page; where no reliable figure exists we leave it out rather than estimate.',
                'blocks' => [['type' => 'rich_text', 'html' => '<h2>Where the figures come from</h2><p>Each industry page’s facts sheet may give a typical cost. Every figure is paraphrased from a public source named on that page, such as a government agency, a regulator or an industry data report, with the date we checked it.</p><h2>When we leave a figure out</h2><p>Some prices depend so much on the client, place and job that a single number would mislead, such as insurance premiums or moving quotes. In those cases we say so and publish no figure.</p><h2>Limits</h2><p>Figures are national or regional and can change. They are a starting point, not a quote: ask the pro for a written price.</p><h2>Our own data</h2><p>As referrals close on {site_name}, we plan to add figures from our own records, published only when there are enough to be reliable and never in a way that identifies a client or member.</p><h2>Spotted something out of date?</h2><p>Use “Suggest a correction” on any industry page, ideally with a source. Our editors check every suggestion.</p>']]],
            'editorial-standards' => ['title' => 'How we review content', 'template' => 'page', 'sections' => ['cta_contact'],
                'summary' => 'Every {site_name} industry page is checked by a named reviewer before it goes live, shows the date it was last reviewed, and cites the sources for its facts.',
                'blocks' => [['type' => 'rich_text', 'html' => '<h2>Written, then checked</h2><p>Industry pages are drafted from public sources, then checked by a reviewer with experience in that industry before they are published. A page cannot go live without a named reviewer.</p><h2>What every page shows</h2><ul><li>The reviewer’s name and the date of the last review.</li><li>The sources behind each fact, with the date they were checked.</li><li>A notice where the industry’s rules limit referrals or fees.</li></ul><h2>Rules we follow</h2><ul><li>We never invent figures; where no reliable source exists, we leave the figure out.</li><li>Referral fees are always described as a share of what the receiving pro earns, never of the sale price, and only where the industry allows them.</li><li>Pages are general information, not legal, financial or medical advice.</li></ul><h2>Corrections</h2><p>Anyone can use “Suggest a correction” on an industry page. Editors check each suggestion and update the page and its review date when a fact changes.</p>']]],
            'contact' => ['title' => 'Contact us', 'template' => 'page', 'sections' => ['faq_general'],
                'summary' => 'Contact {site_name} using the form on this page about joining a network, billing, partnerships or press; a real person answers every message within one business day.',
                'blocks' => [['type' => 'contact_form', 'heading' => 'Send us a message', 'intro' => 'Questions about joining, billing or partnerships: we answer within one business day.']]],
        ];
    }

    /** Wording from the retired fee waiver and per-referral platform fee that pages may still carry. */
    public const RETIRED_FEE_WORDING = ['while you send', 'while you share', 'fee waiver', '{min_referrals}', '{window_days}', 'platform fee', 'free trial',
        // Before the fee started after the first closed referral:
        'accept your first lead', 'until your first lead', 'once leads come in', 'nothing is charged when a referral closes'];

    /**
     * Pages and help articles still showing retired fee wording go back to the current default copy (each page change
     * is a new version, so it can be rolled back; the page's own SEO settings are kept). Core pages and industry
     * template pages only: a page someone wrote from scratch is left alone. Returns what was refreshed.
     *
     * @return list<string>
     */
    public static function refreshFeeCopy(?User $by = null): array
    {
        $done = [];
        foreach (self::corePages() as $slug => $def) {
            if (self::refreshPage($slug, $def['title'], $def['template'], $def['summary'], [...($def['blocks'] ?? []), ...Sections::blocks($def['sections'])], $by)) {
                $done[] = $slug;
            }
        }
        foreach (\App\Domains\Network\Industries\Models\Industry::query()->get() as $industry) {
            $vars = Tokens::industry($industry);
            foreach (Sections::industryTemplates($industry) as $t) {
                /** @var list<array<string, mixed>> $blocks */
                $blocks = array_values(Tokens::fillOnly(Sections::blocks($t['sections']), $vars));
                if (self::refreshPage($t['slug'], (string) Tokens::fillOnly([$t['title']], $vars)[0], 'landing', (string) Tokens::fillOnly([$t['summary']], $vars)[0], $blocks, $by)) {
                    $done[] = $t['slug'];
                }
            }
        }
        foreach (Pack\HelpArticles::all() as $a) {
            $post = DB::table('posts')->where('slug', $a['slug'])->first();
            if ($post !== null && self::stale($post->answer_summary.' '.$post->body)) {
                DB::table('posts')->where('id', $post->id)->update(['answer_summary' => $a['summary'], 'body' => Blocks::purify($a['body']), 'updated_at' => now()]);
                $done[] = 'blog/'.$a['slug'];
            }
        }
        Tokens::forget();

        return $done;
    }

    /**
     * Published pricing, join and FAQ pages get the "you're paying to own your city, not for leads" message: its
     * section after the pricing table (or after the join steps), and the "Why pay if a lead doesn't close?" answer
     * in the pricing questions. Pages that already say it are left alone; each change is a new page version, so it
     * can be rolled back from Admin → Content. Returns the pages changed.
     *
     * @return list<string>
     */
    public static function addCityValue(?User $by = null): array
    {
        $value = Sections::blocks(['value_city'])[0];
        $faq = null;
        foreach ((array) (Sections::blocks(['faq_pricing'])[0]['items'] ?? []) as $item) {
            if (is_array($item) && ($item['q'] ?? null) === 'Why pay if a lead doesn’t close?') {
                $faq = $item;
            }
        }
        $done = [];
        foreach (DB::table('cms_pages')->where('status', 'published')->get() as $page) {
            $version = DB::table('cms_page_versions')->where('id', $page->published_version_id)->first();
            if ($version === null) {
                continue;
            }
            /** @var list<array<string, mixed>> $blocks */
            $blocks = array_values((array) json_decode((string) $version->blocks, true));
            // Already says it (the section, or the FAQ answer): leave the page alone.
            $json = json_decode((string) $version->blocks, true);
            $text = json_encode($json, JSON_UNESCAPED_UNICODE) ?: '';
            if (str_contains($text, 'own your city') || str_contains($text, 'Why pay if a lead doesn’t close?')) {
                continue;
            }
            // Saved pricing plans list their features; the editor (and saving) takes them one per line.
            foreach ($blocks as $i => $b) {
                if (($b['type'] ?? null) === 'pricing') {
                    $blocks[$i]['plans'] = array_map(fn ($plan) => is_array($plan) ? [...$plan, 'features' => is_array($plan['features'] ?? null) ? implode("\n", $plan['features']) : (string) ($plan['features'] ?? '')] : $plan, (array) ($b['plans'] ?? []));
                }
            }
            $changed = false;
            $after = null;
            foreach ($blocks as $i => $b) {
                if (($b['type'] ?? null) === 'pricing' && $after === null) {
                    $after = $i;
                }
                if (($b['type'] ?? null) === 'steps' && str_ends_with((string) $page->slug, '/join') && $after === null) {
                    $after = $i;
                }
                if (($b['type'] ?? null) === 'faq' && $faq !== null && str_contains(mb_strtolower((string) ($b['heading'] ?? '')), 'pricing')) {
                    array_unshift($blocks[$i]['items'], $faq);
                    $changed = true;
                }
            }
            if ($after !== null) {
                array_splice($blocks, $after + 1, 0, [$value]);
                $changed = true;
            }
            if (! $changed) {
                continue;
            }
            $old = (array) json_decode((string) $version->seo, true);
            $seo = ['title' => (string) ($old['title'] ?? ''), 'description' => (string) ($old['description'] ?? ''), 'image' => (string) ($old['image'] ?? ''), 'noindex' => (bool) ($old['noindex'] ?? false)];
            Pages::save($page, ['title' => (string) $version->title, 'slug' => (string) $page->slug, 'template' => (string) $page->template, 'answer_summary' => (string) $version->answer_summary, 'seo' => $seo, 'blocks' => $blocks], $by);
            Pages::publish(DB::table('cms_pages')->where('id', $page->id)->firstOrFail(), null, $by);
            $done[] = (string) $page->slug;
        }

        return $done;
    }

    private static function stale(string $text): bool
    {
        return collect(self::RETIRED_FEE_WORDING)->contains(fn ($w) => str_contains(mb_strtolower($text), mb_strtolower($w)));
    }

    /**
     * The Premium plan on the pricing page lists its features (featured placement and badge, nearby-match priority,
     * more AI credits), where the page still shows the earlier default (AI credits only). Saved as a new version.
     */
    public static function refreshPremiumFeatures(?User $by = null): bool
    {
        $old = '{ai_premium} AI credits a month per seat, instead of {ai_free}';
        $new = ['Featured first in the member directory', '“Featured member” badge on your public profile', 'Shown first among nearby teams when a city has no team', $old];
        $page = DB::table('cms_pages')->where('slug', 'pricing')->first();
        $version = $page !== null ? DB::table('cms_page_versions')->where('id', $page->published_version_id ?? $page->draft_version_id)->first() : null;
        if ($page === null || $version === null) {
            return false;
        }
        $blocks = (array) json_decode((string) $version->blocks, true);
        $changed = false;
        foreach ($blocks as $i => $b) {
            if (! is_array($b) || ($b['type'] ?? null) !== 'pricing') {
                continue;
            }
            foreach ((array) ($b['plans'] ?? []) as $j => $plan) {
                $f = is_array($plan) ? ($plan['features'] ?? null) : null;
                if (($plan['name'] ?? null) === 'Premium' && ($f === $old || $f === [$old])) {
                    $blocks[$i]['plans'][$j]['features'] = $new;
                    $changed = true;
                }
            }
            // The editor takes each plan's features as lines of text.
            foreach ((array) ($blocks[$i]['plans'] ?? []) as $j => $plan) {
                if (is_array($plan) && is_array($plan['features'] ?? null)) {
                    $blocks[$i]['plans'][$j]['features'] = implode("\n", array_map('strval', $plan['features']));
                }
            }
        }
        if (! $changed) {
            return false;
        }
        $typed = [];
        foreach ($blocks as $b) {
            if (is_array($b)) {
                $typed[] = array_combine(array_map('strval', array_keys($b)), array_values($b));
            }
        }
        $seo = (array) json_decode((string) $version->seo, true);
        Pages::save($page, ['title' => (string) $version->title, 'slug' => 'pricing', 'template' => (string) $page->template, 'answer_summary' => (string) $version->answer_summary,
            'seo' => ['title' => (string) ($seo['title'] ?? ''), 'description' => (string) ($seo['description'] ?? ''), 'image' => (string) ($seo['image'] ?? ''), 'noindex' => (bool) ($seo['noindex'] ?? false)], 'blocks' => $typed], $by);
        if ($page->status === 'published') {
            Pages::publish(DB::table('cms_pages')->where('id', $page->id)->firstOrFail(), null, $by);
        }

        return true;
    }

    /**
     * Replace one exact passage in a published page (each change is a new version, so it can be rolled back) and in
     * a help article, only where the old passage is still there word for word. Returns what changed.
     *
     * @param  array<string, string>  $swaps  old => new
     * @return list<string>
     */
    public static function replacePassages(string $pageSlug, ?string $postSlug, array $swaps, ?User $by = null): array
    {
        $done = [];
        $page = DB::table('cms_pages')->where('slug', $pageSlug)->first();
        $version = $page !== null ? DB::table('cms_page_versions')->where('id', $page->published_version_id ?? $page->draft_version_id)->first() : null;
        if ($page !== null && $version !== null) {
            $blocks = (array) json_decode((string) $version->blocks, true);
            $new = [];
            foreach (self::swap($blocks, $swaps) as $b) {
                if (is_array($b)) {
                    $new[] = array_combine(array_map('strval', array_keys($b)), array_values($b));
                }
            }
            if (json_encode($new) !== json_encode(array_values($blocks))) {
                $old = (array) json_decode((string) $version->seo, true);
                $seo = ['title' => (string) ($old['title'] ?? ''), 'description' => (string) ($old['description'] ?? ''), 'image' => (string) ($old['image'] ?? ''), 'noindex' => (bool) ($old['noindex'] ?? false)];
                Pages::save($page, ['title' => (string) $version->title, 'slug' => $pageSlug, 'template' => (string) $page->template, 'answer_summary' => (string) $version->answer_summary, 'seo' => $seo, 'blocks' => $new], $by);
                if ($page->status === 'published') {
                    Pages::publish(DB::table('cms_pages')->where('id', $page->id)->firstOrFail(), null, $by);
                }
                $done[] = $pageSlug;
            }
        }
        $post = $postSlug !== null ? DB::table('posts')->where('slug', $postSlug)->first() : null;
        if ($post !== null) {
            $body = str_replace(array_keys($swaps), array_values($swaps), (string) $post->body);
            if ($body !== $post->body) {
                DB::table('posts')->where('id', $post->id)->update(['body' => Blocks::purify($body), 'updated_at' => now()]);
                $done[] = 'blog/'.$postSlug;
            }
        }

        return $done;
    }

    /**
     * @param  array<mixed>  $node
     * @param  array<string, string>  $swaps
     * @return array<mixed>
     */
    private static function swap(array $node, array $swaps): array
    {
        foreach ($node as $k => $v) {
            $node[$k] = is_array($v) ? self::swap($v, $swaps) : (is_string($v) ? str_replace(array_keys($swaps), array_values($swaps), $v) : $v);
        }

        return $node;
    }

    /**
     * Put one page back to the default copy if it still shows retired fee wording, keeping its SEO settings.
     *
     * @param  list<array<string, mixed>>  $blocks
     */
    private static function refreshPage(string $slug, string $title, string $template, string $summary, array $blocks, ?User $by): bool
    {
        $page = DB::table('cms_pages')->where('slug', $slug)->first();
        $version = $page !== null ? DB::table('cms_page_versions')->where('id', $page->published_version_id ?? $page->draft_version_id)->first() : null;
        if ($page === null || $version === null || ! self::stale($version->answer_summary.' '.$version->blocks)) {
            return false;
        }
        $old = (array) json_decode((string) $version->seo, true);
        $seo = ['title' => (string) ($old['title'] ?? ''), 'description' => (string) ($old['description'] ?? ''), 'image' => (string) ($old['image'] ?? ''), 'noindex' => (bool) ($old['noindex'] ?? false)];
        Pages::save($page, ['title' => $title, 'slug' => $slug, 'template' => $template, 'answer_summary' => $summary, 'seo' => $seo, 'blocks' => $blocks], $by);
        if ($page->status === 'published') {
            Pages::publish(DB::table('cms_pages')->where('id', $page->id)->firstOrFail(), null, $by);
        }

        return true;
    }

    /** Create an industry's six template pages as drafts (in its own words); returns how many were added. */
    public static function industryPages(\App\Domains\Network\Industries\Models\Industry $industry, ?User $by): int
    {
        $vars = Tokens::industry($industry);
        $n = 0;
        foreach (Sections::industryTemplates($industry) as $t) {
            if (DB::table('cms_pages')->where('slug', $t['slug'])->exists()) {
                continue;
            }
            /** @var list<array<string, mixed>> $blocks */
            $blocks = array_values(Tokens::fillOnly(Sections::blocks($t['sections']), $vars));
            Pages::save(null, ['title' => (string) Tokens::fillOnly([$t['title']], $vars)[0], 'slug' => $t['slug'], 'template' => 'landing',
                'answer_summary' => (string) Tokens::fillOnly([$t['summary']], $vars)[0], 'seo' => [], 'blocks' => $blocks], $by);
            $n++;
        }

        return $n;
    }

    /** Fill and publish the core pages; returns how many were written. */
    public static function install(?User $by = null): int
    {
        $n = 0;
        foreach (self::corePages() as $slug => $def) {
            $page = DB::table('cms_pages')->where('slug', $slug)->first();
            $untouched = $page !== null && $page->status === 'draft' && DB::table('cms_page_versions')->where('page_id', $page->id)->count() === 1
                && trim((string) DB::table('cms_page_versions')->where('id', $page->draft_version_id)->value('answer_summary')) === '';
            if ($page !== null && ! $untouched) {
                continue; // someone has worked on it: leave it alone
            }
            $blocks = [...($def['blocks'] ?? []), ...Sections::blocks($def['sections'])];
            $ulid = Pages::save($page, ['title' => $def['title'], 'slug' => $slug, 'template' => $def['template'], 'answer_summary' => $def['summary'], 'seo' => [], 'blocks' => $blocks], $by);
            Pages::publish(DB::table('cms_pages')->where('ulid', $ulid)->firstOrFail(), null, $by);
            $n++;
        }

        return $n;
    }

    /**
     * Publish the default Terms of service and Privacy policy where the site has none. A published page, or a draft
     * someone has edited, is left alone; a missing page or an untouched draft gets the defaults. Returns how many.
     */
    public static function installLegal(?User $by = null): int
    {
        $legal = 0;
        foreach (Pack\LegalDrafts::all() as $slug => $d) {
            $page = DB::table('cms_pages')->where('slug', $slug)->first();
            if ($page !== null && ($page->status !== 'draft' || DB::table('cms_page_versions')->where('page_id', $page->id)->count() > 1)) {
                continue;
            }
            $ulid = Pages::save($page, ['title' => $d['title'], 'slug' => $slug, 'template' => 'legal', 'answer_summary' => $d['summary'], 'seo' => [], 'blocks' => [['type' => 'rich_text', 'html' => $d['html']]]], $by);
            Pages::publish(DB::table('cms_pages')->where('ulid', $ulid)->firstOrFail(), null, $by);
            $legal++;
        }

        return $legal;
    }

    /**
     * Starter writing: the ten blog posts and the help-centre articles as DRAFTS (a super admin reviews and publishes
     * them), and the default Terms and Privacy, published. Anything that already exists, or that someone has edited,
     * is left alone. Returns [posts, help articles, legal pages] added.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    public static function installDrafts(?User $by = null): array
    {
        $posts = 0;
        foreach (Pack\StarterPosts::all() as $p) {
            $sources = $p['sources'] === [] ? '' : '<h2>Sources</h2><ul>'.implode('', array_map(fn ($s) => '<li><a href="'.e($s[1]).'">'.e($s[0]).'</a></li>', $p['sources'])).'</ul>';
            $posts += self::draftPost($p['slug'], $p['title'], $p['summary'], $p['body'].$sources.'<p><em>Facts checked '.Pack\StarterPosts::CHECKED.'.</em></p>', $p['category'], $by) ? 1 : 0;
        }
        $help = 0;
        foreach (Pack\HelpArticles::all() as $a) {
            $help += self::draftPost($a['slug'], $a['title'], $a['summary'], $a['body'], 'Help centre', $by) ? 1 : 0;
        }
        $legal = self::installLegal($by);

        return [$posts, $help, $legal];
    }

    private static function draftPost(string $slug, string $title, string $summary, string $body, string $category, ?User $by): bool
    {
        if (DB::table('posts')->where('slug', $slug)->exists()) {
            return false;
        }
        $catSlug = \Illuminate\Support\Str::slug($category);
        $cat = DB::table('blog_categories')->where('slug', $catSlug)->value('id')
            ?? DB::table('blog_categories')->insertGetId(['slug' => $catSlug, 'name' => $category, 'created_at' => now(), 'updated_at' => now()]);
        Posts::save(null, ['title' => $title, 'slug' => $slug, 'answer_summary' => $summary, 'body' => $body, 'category_id' => (int) $cat, 'author_id' => null, 'reviewer' => null, 'cover_media_id' => null, 'seo' => []], $by);

        return true;
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Network\Profiles;

use App\Domains\Network\Seats\Models\Team;
use App\Domains\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * A team's Google reviews on its public profile. The team picks its Google Business Profile once (search by name and
 * town, or paste its Place ID); the rating, the review count and up to five recent reviews are fetched from the Google
 * Places API and refreshed daily, always shown with Google's attribution and a link to all reviews on Google.
 * Without an API key (Admin → Integrations) the profile still links to the team's reviews on Google.
 */
final class GoogleReviews
{
    public const KEY = 'integrations.google_places.key';

    private const API = 'https://places.googleapis.com/v1/';

    public function __construct(private readonly Settings $settings) {}

    public function ready(): bool
    {
        return (string) $this->settings->get(self::KEY) !== '';
    }

    /** @return list<array{id: string, name: string, address: string}> */
    public function search(string $query): array
    {
        if (! $this->ready()) {
            return [];
        }
        $r = Http::timeout(10)->withHeaders(['X-Goog-Api-Key' => (string) $this->settings->get(self::KEY), 'X-Goog-FieldMask' => 'places.id,places.displayName,places.formattedAddress'])
            ->post(self::API.'places:searchText', ['textQuery' => $query, 'pageSize' => 5]);
        if (! $r->successful()) {
            Log::warning('Google Places search failed', ['status' => $r->status()]);

            return [];
        }

        return array_values(array_map(fn ($p) => ['id' => (string) $p['id'], 'name' => (string) data_get($p, 'displayName.text', ''), 'address' => (string) ($p['formattedAddress'] ?? '')],
            array_filter((array) $r->json('places', []), fn ($p) => is_array($p) && ! empty($p['id']))));
    }

    /** Fetch the rating and reviews now. False when Google can't be reached or doesn't know the place. */
    public function refresh(Team $team): bool
    {
        $id = (string) $team->google_place_id;
        if ($id === '' || ! $this->ready()) {
            return false;
        }
        $r = Http::timeout(10)->withHeaders(['X-Goog-Api-Key' => (string) $this->settings->get(self::KEY), 'X-Goog-FieldMask' => 'id,displayName,rating,userRatingCount,googleMapsUri,reviews'])
            ->get(self::API.'places/'.rawurlencode($id));
        if (! $r->successful()) {
            Log::warning('Google Places details failed', ['team' => $team->id, 'status' => $r->status()]);

            return false;
        }
        $reviews = array_slice(array_values(array_filter(array_map(fn ($v) => [
            'author' => (string) data_get($v, 'authorAttribution.displayName', 'Google user'),
            'authorUrl' => (string) data_get($v, 'authorAttribution.uri', ''),
            'stars' => (int) ($v['rating'] ?? 0),
            'text' => trim((string) data_get($v, 'text.text', data_get($v, 'originalText.text', ''))),
            'when' => (string) ($v['relativePublishTimeDescription'] ?? ''),
        ], (array) $r->json('reviews', [])), fn ($v) => $v['stars'] > 0)), 0, 5);
        DB::table('teams')->where('id', $team->id)->update(['google_reviews' => json_encode([
            'name' => (string) $r->json('displayName.text', ''), 'rating' => $r->json('rating') !== null ? round((float) $r->json('rating'), 1) : null,
            'count' => (int) $r->json('userRatingCount', 0), 'url' => (string) $r->json('googleMapsUri', ''), 'reviews' => $reviews,
        ]), 'google_reviews_at' => now()]);

        return true;
    }

    /** Daily: refresh every team with a Google profile whose reviews are a day old (or never fetched). */
    public function refreshDue(): int
    {
        if (! $this->ready()) {
            return 0;
        }
        $n = 0;
        $due = Team::query()->whereNotNull('google_place_id')->where(fn ($q) => $q->whereNull('google_reviews_at')->orWhere('google_reviews_at', '<=', now()->subHours(20)))->limit(500)->get();
        foreach ($due as $team) {
            $n += $this->refresh($team) ? 1 : 0;
        }

        return $n;
    }

    /**
     * What the profile shows: the rating and reviews when fetched, otherwise just the link to the reviews on Google.
     *
     * @return array{url: string, rating: ?float, count: int, reviews: list<array<string, mixed>>}|null
     */
    public static function forProfile(Team $team): ?array
    {
        $id = (string) $team->google_place_id;
        if ($id === '') {
            return null;
        }
        $c = json_decode((string) DB::table('teams')->where('id', $team->id)->value('google_reviews'), true);
        $c = is_array($c) ? $c : [];

        return ['url' => ($c['url'] ?? '') !== '' ? (string) $c['url'] : 'https://www.google.com/maps/place/?q=place_id:'.rawurlencode($id),
            'rating' => isset($c['rating']) ? (float) $c['rating'] : null, 'count' => (int) ($c['count'] ?? 0), 'reviews' => array_values((array) ($c['reviews'] ?? []))];
    }
}

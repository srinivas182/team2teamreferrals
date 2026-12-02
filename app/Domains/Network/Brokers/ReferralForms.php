<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Network\Industries\Models\Industry;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use stdClass;

/**
 * The referral forms real estate agreements are signed on. Each is the form a local broker uses, given for a whole
 * state or for one city (a city's own form wins), per industry, and versioned: uploading a new one retires the last.
 * A referral to a city is always on the receiving side's form, and a city with no form isn't open for referrals in
 * an industry that needs one (every industry where a broker approves teams).
 */
final class ReferralForms
{
    public const MAX_KB = 10240;

    /** The form for referrals into this seat: its city's own, else its state's. */
    public static function for(Industry $industry, Seat $seat): ?stdClass
    {
        $q = fn () => DB::table('referral_forms')->where(['industry_id' => $industry->id, 'status' => 'active']);
        if ($seat->territory_type === 'city') {
            $city = $q()->where('city_id', $seat->territory_id)->orderByDesc('version')->first();
            if ($city !== null) {
                return $city;
            }
        }

        return $seat->state_code !== null ? $q()->where('state_code', $seat->state_code)->whereNull('city_id')->orderByDesc('version')->first() : null;
    }

    /** Whether a city can receive referrals: always, unless its industry signs on local forms and it has none. */
    public static function open(Industry $industry, Seat $seat): bool
    {
        return ! $industry->needs_broker || self::for($industry, $seat) !== null;
    }

    /**
     * Store a form for a state (or one city) in each given industry, retiring the one it replaces.
     *
     * @param  list<int>  $industryIds
     * @return list<int> the new form ids
     */
    public static function store(array $industryIds, string $stateCode, ?int $cityId, string $brokerage, ?string $providedBy, UploadedFile $file, string $source, ?int $userId): array
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $hash = hash('sha256', $bytes);
        $path = 'referral-forms/'.strtolower($stateCode).'/'.$hash.'.pdf';
        Storage::disk('private')->put($path, $bytes);
        $ids = [];
        foreach ($industryIds as $industryId) {
            $ids[] = DB::transaction(function () use ($industryId, $stateCode, $cityId, $brokerage, $providedBy, $file, $path, $hash, $source, $userId) {
                $scope = fn () => DB::table('referral_forms')->where(['industry_id' => $industryId, 'state_code' => $stateCode])->where(fn ($q) => $cityId === null ? $q->whereNull('city_id') : $q->where('city_id', $cityId));
                $version = (int) $scope()->max('version') + 1;
                $scope()->where('status', 'active')->update(['status' => 'retired', 'updated_at' => now()]);

                return (int) DB::table('referral_forms')->insertGetId(['industry_id' => $industryId, 'state_code' => $stateCode, 'city_id' => $cityId, 'version' => $version,
                    'brokerage_name' => mb_substr($brokerage, 0, 160), 'provided_by' => $providedBy !== null ? mb_substr($providedBy, 0, 160) : null, 'file_path' => $path,
                    'file_name' => mb_substr($file->getClientOriginalName(), 0, 190), 'file_hash' => $hash, 'status' => 'active', 'source' => $source, 'uploaded_by' => $userId,
                    'created_at' => now(), 'updated_at' => now()]);
            });
        }

        return $ids;
    }

    /**
     * Validation for an uploaded form (PDF, up to 10 MB).
     *
     * @return list<string>
     */
    public static function fileRules(): array
    {
        return ['file', 'mimes:pdf', 'max:'.self::MAX_KB];
    }

    /**
     * The states (2-letter codes) where this team holds or backs up a seat in an industry that signs on local forms
     * and has no form yet: its broker is asked to give one when approving it.
     *
     * @return list<string>
     */
    public static function missingFor(Team $team): array
    {
        $out = [];
        foreach (Seat::query()->with('group.industry')->where(fn ($q) => $q->where('primary_team_id', $team->id)->orWhere('backup_team_id', $team->id))
            ->whereHas('group.industry', fn ($q) => $q->where('needs_broker', true))->get() as $seat) {
            if ($seat->state_code !== null && self::for($seat->group->industry, $seat) === null) {
                $out[$seat->state_code] = $seat->state_code;
            }
        }

        return array_values($out);
    }

    /**
     * The industries that sign on local forms (each form a broker gives is used for all of them).
     *
     * @return list<int>
     */
    public static function industries(): array
    {
        return array_values(DB::table('industries')->where('needs_broker', true)->orderBy('name')->pluck('id')->map(fn ($v) => (int) $v)->all());
    }
}

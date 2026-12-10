<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Published pricing, join and FAQ pages say what the fee is for: "You’re paying to own your city, not for leads."
 * Each changed page gets a new version, so it can be rolled back from Admin → Content.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('cms_pages')->exists()) {
            App\Domains\Content\ContentPack::addCityValue();
        }
    }

    public function down(): void
    {
        // Each changed page keeps its earlier version: roll back from Admin → Content if ever needed.
    }
};

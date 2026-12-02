<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Published pages and help articles written while the fee waiver and the per-referral platform fee existed get the
 * new Platform Usage Fee copy ("free to join, $0 until your first lead"). Pages written from scratch are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('cms_pages')->exists() || DB::table('posts')->exists()) {
            App\Domains\Content\ContentPack::refreshFeeCopy();
        }
    }

    public function down(): void
    {
        // Each refreshed page keeps its earlier versions: roll back from Admin → Content if ever needed.
    }
};

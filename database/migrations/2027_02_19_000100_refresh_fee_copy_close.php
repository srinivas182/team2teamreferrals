<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Pages and help articles still saying the fee starts on the first lead get the current copy (a new page version each). */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('cms_pages')->exists()) {
            App\Domains\Content\ContentPack::refreshFeeCopy();
        }
    }

    public function down(): void
    {
        // Each page keeps its earlier version: roll back from Admin → Content if ever needed.
    }
};

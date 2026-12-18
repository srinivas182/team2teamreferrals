<?php

declare(strict_types=1);

use App\Domains\Content\ContentPack;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Publish the default Terms of service and Privacy policy where the site has none (an edited page is left alone). */
return new class extends Migration
{
    public function up(): void
    {
        // Only on a site that is already set up; a fresh install gets them from t2t:install.
        if (DB::table('cms_pages')->exists()) {
            ContentPack::installLegal();
        }
    }

    public function down(): void
    {
        // Pages: unpublish or roll back from Admin → Website.
    }
};

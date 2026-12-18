<?php

declare(strict_types=1);

use App\Domains\Content\ContentPack;
use Illuminate\Database\Migrations\Migration;

/** The pricing page lists what Premium now includes (only where it still shows the earlier default). */
return new class extends Migration
{
    public function up(): void
    {
        ContentPack::refreshPremiumFeatures();
    }

    public function down(): void
    {
        // A page version: roll back from Admin → Content.
    }
};

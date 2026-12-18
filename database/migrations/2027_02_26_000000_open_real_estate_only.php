<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Launch: only real estate is open for claiming. Every other network goes back to draft (hidden from claiming); the
 * real estate launch networks go live when the industry is approved. Change either any time in Admin → Groups
 * (select networks, then Go live or Back to draft).
 */
return new class extends Migration
{
    public function up(): void
    {
        $re = DB::table('industries')->where('slug', 'real-estate')->first(['id', 'status']);
        $reId = $re !== null ? (int) $re->id : 0;
        DB::table('groups')->where('status', 'live')->where('industry_id', '!=', $reId)->update(['status' => 'draft', 'updated_at' => now()]);
        if ($re !== null && $re->status === 'live') {
            DB::table('groups')->where(['industry_id' => $re->id, 'is_launch' => true, 'is_private' => false])->update(['status' => 'live', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Statuses are changed in Admin → Groups.
    }
};

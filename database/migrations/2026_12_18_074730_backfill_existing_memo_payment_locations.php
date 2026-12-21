<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('memos')
            ->whereNull('payment_location')
            ->whereIn('status', ['approved', 'disbursed', 'completed'])
            ->update(['payment_location' => 'head_office']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Backfill data is intentionally retained.
    }
};

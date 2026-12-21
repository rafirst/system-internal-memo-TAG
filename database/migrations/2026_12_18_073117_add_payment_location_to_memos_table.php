<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('memos', function (Blueprint $table): void {
            $table->string('payment_location')->nullable()->after('payment_selections');
            $table->foreignId('payment_location_selected_by')->nullable()->after('payment_location')->constrained('users')->nullOnDelete();
            $table->timestamp('payment_location_selected_at')->nullable()->after('payment_location_selected_by');
        });

        DB::table('memos')
            ->whereNull('payment_location')
            ->whereIn('status', ['approved', 'disbursed', 'completed'])
            ->update([
                'payment_location' => 'head_office',
                'payment_location_selected_at' => DB::raw('COALESCE(payment_location_selected_at, approved_at, updated_at)'),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('memos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_location_selected_by');
            $table->dropColumn(['payment_location', 'payment_location_selected_at']);
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('branches') && ! Schema::hasColumn('branches', 'weekly_schedule')) {
            Schema::table('branches', function (Blueprint $table): void {
                $table->json('weekly_schedule')->nullable()->after('address');
            });
        }

        if (Schema::hasTable('salon_stations') && ! Schema::hasColumn('salon_stations', 'weekly_schedule')) {
            Schema::table('salon_stations', function (Blueprint $table): void {
                $table->json('weekly_schedule')->nullable()->after('notes');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('salon_stations') && Schema::hasColumn('salon_stations', 'weekly_schedule')) {
            Schema::table('salon_stations', function (Blueprint $table): void {
                $table->dropColumn('weekly_schedule');
            });
        }

        if (Schema::hasTable('branches') && Schema::hasColumn('branches', 'weekly_schedule')) {
            Schema::table('branches', function (Blueprint $table): void {
                $table->dropColumn('weekly_schedule');
            });
        }
    }
};

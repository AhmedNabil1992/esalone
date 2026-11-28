<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->unsignedSmallInteger('min_services_count')->nullable()->after('salon_service_ids');
            $table->unsignedBigInteger('reward_salon_service_id')->nullable()->index()->after('min_services_count');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropColumn([
                'min_services_count',
                'reward_salon_service_id',
            ]);
        });
    }
};

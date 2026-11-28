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
            $table->string('offer_type', 24)->default('service_discount')->after('is_active');
            $table->string('discount_type', 24)->default('fixed_price')->after('offer_type');
            $table->json('salon_service_ids')->nullable()->after('discount_type');
            $table->date('starts_on')->nullable()->after('salon_service_ids');
            $table->date('ends_on')->nullable()->after('starts_on');
            $table->json('weekdays')->nullable()->after('ends_on');
            $table->unsignedInteger('priority')->default(100)->after('weekdays');
            $table->json('customer_level_ids')->nullable()->after('priority');
            $table->timestamp('wallet_published_at')->nullable()->after('customer_level_ids');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropColumn([
                'offer_type',
                'discount_type',
                'salon_service_ids',
                'starts_on',
                'ends_on',
                'weekdays',
                'priority',
                'customer_level_ids',
                'wallet_published_at',
            ]);
        });
    }
};

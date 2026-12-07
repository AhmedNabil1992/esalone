<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('salon_packages')) {
            Schema::create('salon_packages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('catalog_item_id')->nullable()->constrained('catalog_items')->nullOnDelete();
                $table->string('name', 120);
                $table->string('category', 40)->default('groom_bride');
                $table->string('gender_scope', 20)->default('unisex');
                $table->text('description')->nullable();
                $table->decimal('price', 10, 2);
                $table->unsignedSmallInteger('duration_minutes')->default(60);
                $table->unsignedSmallInteger('sessions_count')->default(1);
                $table->unsignedSmallInteger('validity_days')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['branch_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('salon_package_services')) {
            Schema::create('salon_package_services', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('salon_package_id')->constrained('salon_packages')->cascadeOnDelete();
                $table->foreignId('salon_service_id')->constrained('salon_services')->restrictOnDelete();
                $table->unsignedSmallInteger('quantity')->default(1);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['salon_package_id', 'sort_order']);
            });
        }

        if (! Schema::hasTable('appointment_retail_items')) {
            Schema::create('appointment_retail_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
                $table->foreignId('catalog_item_id')->constrained('catalog_items')->restrictOnDelete();
                $table->string('item_name', 120);
                $table->unsignedSmallInteger('quantity')->default(1);
                $table->decimal('unit_price', 10, 2);
                $table->timestamps();

                $table->index('appointment_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_retail_items');
        Schema::dropIfExists('salon_package_services');
        Schema::dropIfExists('salon_packages');
    }
};

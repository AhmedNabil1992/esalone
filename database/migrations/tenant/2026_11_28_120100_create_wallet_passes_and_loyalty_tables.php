<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_passes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 12);
            $table->string('serial', 128);
            $table->unsignedBigInteger('update_tag')->default(0);
            $table->boolean('offer_alerts')->default(false);
            $table->timestamps();
            $table->unique(['customer_id', 'provider']);
            $table->unique(['provider', 'serial']);
        });

        Schema::create('wallet_device_registrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_pass_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 128);
            $table->text('push_token');
            $table->timestamps();
            $table->unique(['wallet_pass_id', 'device_id'], 'wallet_pass_device_unique');
            $table->index('device_id');
        });

        Schema::create('loyalty_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('visited_on');
            $table->decimal('eligible_amount', 12, 2);
            $table->index(['customer_id', 'visited_on']);
        });

        Schema::create('wallet_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_pass_id')->constrained()->cascadeOnDelete();
            $table->string('intent', 160);
            $table->string('status', 24)->default('pending');
            $table->string('title', 80);
            $table->string('body', 255);
            $table->timestamp('attempted_at')->nullable();
            $table->unsignedSmallInteger('provider_status')->nullable();
            $table->timestamps();
            $table->unique(['wallet_pass_id', 'intent']);
            $table->index(['wallet_pass_id', 'attempted_at']);
        });

        Schema::create('invoice_promotion_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('offer_id')->index();
            $table->unsignedInteger('sequence');
            $table->decimal('discount_amount', 12, 2);
            $table->unsignedInteger('bonus_points')->default(0);
            $table->json('terms');
            $table->unique(['invoice_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_promotion_applications');
        Schema::dropIfExists('wallet_notifications');
        Schema::dropIfExists('loyalty_visits');
        Schema::dropIfExists('wallet_device_registrations');
        Schema::dropIfExists('wallet_passes');
    }
};

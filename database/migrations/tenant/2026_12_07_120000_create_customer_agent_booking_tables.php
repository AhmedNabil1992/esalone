<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers') && ! Schema::hasColumn('customers', 'allow_ai_agent_booking')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->boolean('allow_ai_agent_booking')->default(true)->after('is_active');
            });
        }

        if (! Schema::hasTable('customer_agent_tokens')) {
            Schema::create('customer_agent_tokens', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('name', 80);
                $table->string('auth_method', 20)->default('personal');
                $table->string('token_hash', 64)->unique();
                $table->string('refresh_token_hash', 64)->nullable()->unique();
                $table->json('scopes');
                $table->string('client_id', 80)->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->index(['customer_id', 'revoked_at']);
            });
        }

        if (! Schema::hasTable('customer_agent_otps')) {
            Schema::create('customer_agent_otps', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('code_hash', 64);
                $table->string('confirm_token_hash', 64)->unique();
                $table->string('purpose', 30)->default('booking_auth');
                $table->json('payload')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('expires_at');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();

                $table->index(['customer_id', 'expires_at']);
            });
        }

        if (! Schema::hasTable('oauth_agent_clients')) {
            Schema::create('oauth_agent_clients', function (Blueprint $table): void {
                $table->id();
                $table->string('client_id', 80)->unique();
                $table->string('client_name', 120);
                $table->json('redirect_uris');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('oauth_agent_codes')) {
            Schema::create('oauth_agent_codes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('client_id', 80);
                $table->string('code_hash', 64)->unique();
                $table->string('redirect_uri', 500);
                $table->string('code_challenge', 128);
                $table->string('code_challenge_method', 10)->default('S256');
                $table->json('scopes');
                $table->timestamp('expires_at');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('agent_booking_idempotencies')) {
            Schema::create('agent_booking_idempotencies', function (Blueprint $table): void {
                $table->id();
                $table->string('idempotency_key', 128)->unique();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->string('endpoint', 80);
                $table->unsignedSmallInteger('status_code')->default(200);
                $table->json('response_body');
                $table->timestamp('expires_at');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_booking_idempotencies');
        Schema::dropIfExists('oauth_agent_codes');
        Schema::dropIfExists('oauth_agent_clients');
        Schema::dropIfExists('customer_agent_otps');
        Schema::dropIfExists('customer_agent_tokens');

        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'allow_ai_agent_booking')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->dropColumn('allow_ai_agent_booking');
            });
        }
    }
};

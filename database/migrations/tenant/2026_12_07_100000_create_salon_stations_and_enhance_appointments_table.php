<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('salon_stations')) {
            Schema::create('salon_stations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->string('name', 80);
                $table->string('code', 20)->nullable();
                $table->string('station_type', 40)->default('barber_chair');
                $table->string('gender_scope', 20)->default('unisex');
                $table->foreignId('default_staff_member_id')->nullable()->constrained('staff_members')->nullOnDelete();
                $table->string('status', 20)->default('available');
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['branch_id', 'is_active', 'sort_order']);
                $table->index(['branch_id', 'station_type']);
            });
        }

        if (Schema::hasTable('salon_services')) {
            Schema::table('salon_services', function (Blueprint $table): void {
                if (! Schema::hasColumn('salon_services', 'required_station_type')) {
                    $table->string('required_station_type', 40)->nullable()->after('category');
                }
                if (! Schema::hasColumn('salon_services', 'gender_scope')) {
                    $table->string('gender_scope', 20)->default('unisex')->after('required_station_type');
                }
            });
        }

        if (Schema::hasTable('appointments')) {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->unsignedBigInteger('staff_member_id')->nullable()->change();

                if (! Schema::hasColumn('appointments', 'salon_station_id')) {
                    $table->foreignId('salon_station_id')->nullable()->after('staff_member_id')->constrained('salon_stations')->nullOnDelete();
                }
                if (! Schema::hasColumn('appointments', 'visit_type')) {
                    $table->string('visit_type', 20)->default('appointment')->after('status');
                }
                if (! Schema::hasColumn('appointments', 'deposit_amount')) {
                    $table->decimal('deposit_amount', 10, 2)->default(0)->after('total_price');
                }
                if (! Schema::hasColumn('appointments', 'started_at')) {
                    $table->dateTime('started_at')->nullable()->after('end_at');
                }
                if (! Schema::hasColumn('appointments', 'completed_at')) {
                    $table->dateTime('completed_at')->nullable()->after('started_at');
                }

                $table->index(['branch_id', 'salon_station_id', 'status'], 'appointments_branch_station_status_idx');
            });
        }

        if (Schema::hasTable('appointment_services')) {
            Schema::table('appointment_services', function (Blueprint $table): void {
                $table->index(['appointment_id', 'salon_service_id'], 'appointment_services_appt_svc_idx');
            });

            Schema::table('appointment_services', function (Blueprint $table): void {
                $table->dropUnique(['appointment_id', 'salon_service_id']);
            });

            Schema::table('appointment_services', function (Blueprint $table): void {
                if (! Schema::hasColumn('appointment_services', 'staff_member_id')) {
                    $table->foreignId('staff_member_id')->nullable()->after('salon_service_id')->constrained('staff_members')->nullOnDelete();
                }
                if (! Schema::hasColumn('appointment_services', 'salon_station_id')) {
                    $table->foreignId('salon_station_id')->nullable()->after('staff_member_id')->constrained('salon_stations')->nullOnDelete();
                }
                if (! Schema::hasColumn('appointment_services', 'salon_package_id')) {
                    $table->unsignedBigInteger('salon_package_id')->nullable()->after('salon_station_id');
                    $table->index('salon_package_id', 'appointment_services_package_idx');
                }
                if (! Schema::hasColumn('appointment_services', 'status')) {
                    $table->string('status', 20)->default('pending')->after('unit_price');
                }
                if (! Schema::hasColumn('appointment_services', 'started_at')) {
                    $table->dateTime('started_at')->nullable();
                }
                if (! Schema::hasColumn('appointment_services', 'completed_at')) {
                    $table->dateTime('completed_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('staff_commissions')) {
            Schema::table('staff_commissions', function (Blueprint $table): void {
                $table->index('appointment_id', 'staff_commissions_appointment_idx');
                $table->index('invoice_id', 'staff_commissions_invoice_idx');
            });

            Schema::table('staff_commissions', function (Blueprint $table): void {
                $table->dropUnique(['appointment_id']);
                $table->dropUnique(['invoice_id']);
            });

            Schema::table('staff_commissions', function (Blueprint $table): void {
                $table->unique(['appointment_id', 'staff_member_id'], 'staff_commissions_appt_staff_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('staff_commissions')) {
            Schema::table('staff_commissions', function (Blueprint $table): void {
                $table->dropUnique('staff_commissions_appt_staff_unique');
                $table->unique('appointment_id');
                $table->unique('invoice_id');
                $table->dropIndex('staff_commissions_appointment_idx');
                $table->dropIndex('staff_commissions_invoice_idx');
            });
        }

        if (Schema::hasTable('appointment_services')) {
            Schema::table('appointment_services', function (Blueprint $table): void {
                if (Schema::hasColumn('appointment_services', 'salon_station_id')) {
                    $table->dropConstrainedForeignId('salon_station_id');
                }
                if (Schema::hasColumn('appointment_services', 'staff_member_id')) {
                    $table->dropConstrainedForeignId('staff_member_id');
                }
                foreach (['salon_package_id', 'status', 'started_at', 'completed_at'] as $column) {
                    if (Schema::hasColumn('appointment_services', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('appointments')) {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->dropIndex('appointments_branch_station_status_idx');
                if (Schema::hasColumn('appointments', 'salon_station_id')) {
                    $table->dropConstrainedForeignId('salon_station_id');
                }
                foreach (['visit_type', 'deposit_amount', 'started_at', 'completed_at'] as $column) {
                    if (Schema::hasColumn('appointments', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('salon_services')) {
            Schema::table('salon_services', function (Blueprint $table): void {
                foreach (['required_station_type', 'gender_scope'] as $column) {
                    if (Schema::hasColumn('salon_services', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        Schema::dropIfExists('salon_stations');
    }
};

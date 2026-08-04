<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('status', ['eligible', 'ineligible', 'graduated', 'suspended'])->default('eligible');
            $table->string('faculty_code', 32)->nullable();
            $table->string('major_code', 32)->nullable();
            $table->unsignedTinyInteger('study_year')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('registration_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->enum('status', ['draft', 'scheduled', 'waiting_room', 'open', 'closed', 'cancelled'])->default('draft');
            $table->timestamp('waiting_room_opens_at')->nullable();
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->boolean('allow_cancel')->default(true);
            $table->boolean('virtual_queue_enabled')->default(false);
            $table->unsignedInteger('virtual_queue_admit_rate')->nullable();
            $table->timestamps();

            $table->index(['status', 'opens_at']);
        });

        Schema::create('clubs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_round_id')->constrained()->restrictOnDelete();
            $table->string('slug', 128);
            $table->string('name');
            $table->string('category', 64);
            $table->mediumText('description')->nullable();
            $table->string('location')->nullable();
            $table->json('eligibility_rules')->nullable();
            $table->boolean('is_open')->default(false);
            $table->boolean('allow_cancel')->default(true);
            $table->boolean('allow_waitlist')->default(true);
            $table->integer('sort_order')->default(0);
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['registration_round_id', 'slug']);
            $table->index(['registration_round_id', 'category', 'name'], 'clubs_round_category_name_index');
            $table->index('is_open');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE clubs ADD FULLTEXT clubs_name_description_fulltext (name, description)');
        }

        Schema::create('club_quotas', function (Blueprint $table) {
            $table->foreignId('club_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('capacity');
            $table->unsignedInteger('registered_count')->default(0);
            $table->unsignedInteger('version')->default(0);
            $table->timestamp('updated_at')->nullable();
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE club_quotas ADD CONSTRAINT club_quotas_capacity_check CHECK (registered_count <= capacity)');
        }

        Schema::create('club_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['image', 'video']);
            $table->string('url', 2048);
            $table->string('thumbnail_url', 2048)->nullable();
            $table->string('title')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['club_id', 'sort_order']);
        });

        Schema::create('club_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['club_id', 'sort_order']);
        });

        Schema::create('club_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 64)->nullable();
            $table->timestamps();

            $table->unique(['club_id', 'user_id']);
        });

        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('club_id')->constrained()->restrictOnDelete();
            $table->foreignId('registration_round_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['confirmed', 'waitlisted', 'cancelled']);
            $table->string('receipt_number', 32)->nullable()->unique();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['club_id', 'status']);
            $table->index(['registration_round_id', 'status', 'confirmed_at'], 'registrations_round_status_confirmed_index');
            $table->index('user_id');
        });

        $this->addGeneratedActiveSlot(
            'registrations',
            "IF(status IN ('confirmed', 'waitlisted'), 1, NULL)",
            "CASE WHEN status IN ('confirmed', 'waitlisted') THEN 1 ELSE NULL END"
        );

        Schema::table('registrations', function (Blueprint $table) {
            $table->unique(['user_id', 'registration_round_id', 'active_slot'], 'registrations_user_round_active_unique');
        });

        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('registration_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->enum('status', ['active', 'promoted', 'withdrawn', 'expired'])->default('active');
            $table->timestamp('promoted_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->index(['club_id', 'status', 'position'], 'waitlist_club_status_position_index');
        });

        $this->addGeneratedActiveSlot(
            'waitlist_entries',
            "IF(status = 'active', 1, NULL)",
            "CASE WHEN status = 'active' THEN 1 ELSE NULL END"
        );

        Schema::table('waitlist_entries', function (Blueprint $table) {
            $table->unique(['club_id', 'user_id', 'active_slot'], 'waitlist_club_user_active_unique');
        });

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 128);
            $table->string('route', 128);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_code');
            $table->json('response_body');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'key']);
            $table->index('created_at');
        });

        Schema::create('virtual_queue_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('ticket_code', 26)->unique();
            $table->unsignedInteger('position');
            $table->enum('status', ['waiting', 'admitted', 'expired'])->default('waiting');
            $table->timestamp('admitted_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'registration_round_id', 'status'], 'virtual_queue_user_round_status_index');
            $table->index(['registration_round_id', 'status', 'position'], 'virtual_queue_round_status_position_index');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('label', 128);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 128)->unique();
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('role_permission', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 64);
            $table->string('auditable_type', 128);
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['actor_id', 'created_at']);
            $table->index(['auditable_type', 'auditable_id']);
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 64);
            $table->string('description');
            $table->json('properties')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index(['type', 'created_at']);
        });

        Schema::create('system_logs', function (Blueprint $table) {
            $table->id();
            $table->enum('level', ['debug', 'info', 'warning', 'error', 'critical'])->default('info');
            $table->string('channel', 64);
            $table->string('message', 512);
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['level', 'created_at']);
            $table->index(['channel', 'created_at']);
        });

        Schema::create('notification_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('channel', ['email', 'line', 'push']);
            $table->string('template', 64);
            $table->json('payload');
            $table->enum('status', ['pending', 'processing', 'sent', 'failed', 'dead'])->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('available_at')->useCurrent();
            $table->timestamp('sent_at')->nullable();
            $table->string('last_error', 512)->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at']);
            $table->index('user_id');
        });

        Schema::create('export_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['members_excel', 'members_pdf', 'stats_excel']);
            $table->enum('status', ['pending', 'processing', 'ready', 'failed'])->default('pending');
            $table->json('filters')->nullable();
            $table->string('file_path', 1024)->nullable();
            $table->string('error_message', 512)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_jobs');
        Schema::dropIfExists('notification_outbox');
        Schema::dropIfExists('system_logs');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('virtual_queue_tickets');
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('waitlist_entries');
        Schema::dropIfExists('registrations');
        Schema::dropIfExists('club_user');
        Schema::dropIfExists('club_schedules');
        Schema::dropIfExists('club_media');
        Schema::dropIfExists('club_quotas');
        Schema::dropIfExists('clubs');
        Schema::dropIfExists('registration_rounds');
        Schema::dropIfExists('academic_years');
        Schema::dropIfExists('student_profiles');
    }

    private function addGeneratedActiveSlot(string $table, string $mysqlExpr, string $sqliteExpr): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement("ALTER TABLE {$table} ADD COLUMN active_slot INTEGER GENERATED ALWAYS AS ({$sqliteExpr}) STORED");

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE {$table} ADD COLUMN active_slot TINYINT UNSIGNED GENERATED ALWAYS AS ({$mysqlExpr}) STORED");

            return;
        }

        // Fallback for other drivers used in tests
        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->unsignedTinyInteger('active_slot')->nullable();
        });
    }
};

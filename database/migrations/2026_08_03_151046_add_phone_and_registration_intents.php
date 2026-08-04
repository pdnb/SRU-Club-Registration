<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->after('student_code');
            $table->index('phone');
        });

        Schema::create('registration_intents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registration_round_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32);
            $table->string('desired_action', 16);
            $table->uuid('idempotency_key');
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'registration_round_id', 'status']);
            $table->index(['registration_round_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_intents');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['phone']);
            $table->dropColumn('phone');
        });
    }
};

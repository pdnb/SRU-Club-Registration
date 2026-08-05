<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->boolean('require_invite_code')->default(false)->after('allow_waitlist');
        });

        Schema::create('club_invite_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('code', 6);
            $table->string('status', 16)->default('unused');
            $table->foreignId('used_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->foreignId('registration_id')->nullable()->constrained('registrations')->nullOnDelete();
            $table->foreignId('registration_intent_id')->nullable()->constrained('registration_intents')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('code');
            $table->index(['club_id', 'status']);
        });

        if (Schema::hasTable('permissions')) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => 'clubs.manage_invite_codes'],
                ['label' => 'Manage and print club invite codes'],
            );

            foreach (['club_officer', 'staff', 'admin'] as $roleName) {
                $role = Role::query()->where('name', $roleName)->first();
                $role?->permissions()->syncWithoutDetaching([$permission->id]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            $permission = Permission::query()->where('name', 'clubs.manage_invite_codes')->first();
            if ($permission) {
                $permission->roles()->detach();
                $permission->delete();
            }
        }

        Schema::dropIfExists('club_invite_codes');

        Schema::table('clubs', function (Blueprint $table) {
            $table->dropColumn('require_invite_code');
        });
    }
};

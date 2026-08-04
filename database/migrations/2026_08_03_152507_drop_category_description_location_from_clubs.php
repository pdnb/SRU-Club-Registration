<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE clubs DROP INDEX clubs_name_description_fulltext');
        }

        Schema::table('clubs', function (Blueprint $table) {
            $table->dropIndex('clubs_round_category_name_index');
            $table->dropColumn(['category', 'description', 'location']);
        });
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->string('category', 64)->default('')->after('name');
            $table->mediumText('description')->nullable()->after('category');
            $table->string('location')->nullable()->after('description');
            $table->index(['registration_round_id', 'category', 'name'], 'clubs_round_category_name_index');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE clubs ADD FULLTEXT clubs_name_description_fulltext (name, description)');
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('adopter_compatibility_profiles', 'locked_recommended_pet_ids')) {
            Schema::table('adopter_compatibility_profiles', function (Blueprint $table) {
                $table->json('locked_recommended_pet_ids')->nullable()->after('next_retake_available_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('adopter_compatibility_profiles', 'locked_recommended_pet_ids')) {
            Schema::table('adopter_compatibility_profiles', function (Blueprint $table) {
                $table->dropColumn('locked_recommended_pet_ids');
            });
        }
    }
};

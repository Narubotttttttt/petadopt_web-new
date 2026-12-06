<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('adopter_compatibility_profiles', 'apartment_floor')) {
            Schema::table('adopter_compatibility_profiles', function (Blueprint $table) {
                $table->string('apartment_floor', 20)->nullable()->after('living_environment');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('adopter_compatibility_profiles', 'apartment_floor')) {
            Schema::table('adopter_compatibility_profiles', function (Blueprint $table) {
                $table->dropColumn('apartment_floor');
            });
        }
    }
};

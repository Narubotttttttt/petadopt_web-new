<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE adoption_applications MODIFY status ENUM('under_review', 'pending', 'approved', 'rejected', 'returned') DEFAULT 'under_review'");
        }

        Schema::table('adoption_applications', function (Blueprint $table) {
            if (! Schema::hasColumn('adoption_applications', 'home_visit_date')) {
                $table->date('home_visit_date')->nullable()->after('evaluated_at');
            }
            if (! Schema::hasColumn('adoption_applications', 'home_visit_condition')) {
                $table->string('home_visit_condition', 50)->nullable()->after('home_visit_date');
            }
            if (! Schema::hasColumn('adoption_applications', 'home_visit_notes')) {
                $table->text('home_visit_notes')->nullable()->after('home_visit_condition');
            }
            if (! Schema::hasColumn('adoption_applications', 'home_visited_by')) {
                $table->foreignId('home_visited_by')->nullable()->after('home_visit_notes')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('adoption_applications', 'returned_at')) {
                $table->timestamp('returned_at')->nullable()->after('home_visited_by');
            }
            if (! Schema::hasColumn('adoption_applications', 'returned_by')) {
                $table->foreignId('returned_by')->nullable()->after('returned_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('adoption_applications', 'return_reason')) {
                $table->text('return_reason')->nullable()->after('returned_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('adoption_applications', function (Blueprint $table) {
            foreach (['returned_by', 'home_visited_by'] as $fkCol) {
                if (Schema::hasColumn('adoption_applications', $fkCol)) {
                    $table->dropConstrainedForeignId($fkCol);
                }
            }

            foreach (['return_reason', 'returned_at', 'home_visit_notes', 'home_visit_condition', 'home_visit_date'] as $col) {
                if (Schema::hasColumn('adoption_applications', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("UPDATE adoption_applications SET status = 'rejected' WHERE status = 'returned'");
            DB::statement("ALTER TABLE adoption_applications MODIFY status ENUM('under_review', 'pending', 'approved', 'rejected') DEFAULT 'under_review'");
        }
    }
};

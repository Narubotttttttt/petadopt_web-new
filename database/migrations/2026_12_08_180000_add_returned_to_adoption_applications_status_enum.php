<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE adoption_applications MODIFY status ENUM('under_review', 'pending', 'approved', 'rejected', 'returned') DEFAULT 'under_review'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("UPDATE adoption_applications SET status = 'rejected' WHERE status = 'returned'");
            DB::statement("ALTER TABLE adoption_applications MODIFY status ENUM('under_review', 'pending', 'approved', 'rejected') DEFAULT 'under_review'");
        }
    }
};

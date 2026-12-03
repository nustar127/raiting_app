<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rating_periods', function (Blueprint $table) {
            $table->dropUnique('rating_periods_faculty_year_sem_unique');
        });
    }

    public function down(): void
    {
        Schema::table('rating_periods', function (Blueprint $table) {
            $table->unique(
                ['faculty_id', 'academic_year', 'semester'],
                'rating_periods_faculty_year_sem_unique'
            );
        });
    }
};

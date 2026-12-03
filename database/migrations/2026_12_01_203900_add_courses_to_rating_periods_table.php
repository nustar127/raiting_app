<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rating_periods', function (Blueprint $table) {
            $table->jsonb('courses')
                ->default(json_encode([1, 2, 3, 4, 5, 6]));
        });
    }

    public function down(): void
    {
        Schema::table('rating_periods', function (Blueprint $table) {
            $table->dropColumn('courses');
        });
    }
};

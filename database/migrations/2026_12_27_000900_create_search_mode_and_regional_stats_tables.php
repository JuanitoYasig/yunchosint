<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investigations', function (Blueprint $table): void {
            $table->string('search_mode', 20)->default('standard')->after('target_type');
        });

        Schema::create('regional_stats', function (Blueprint $table): void {
            $table->id();
            $table->string('dataset', 60)->index();
            $table->unsignedSmallInteger('year')->nullable()->index();
            $table->string('province', 100)->index();
            $table->string('canton', 120)->default('')->index();
            $table->string('category', 80)->default('total');
            $table->string('metric_label', 160)->default('registros');
            $table->unsignedInteger('metric_count')->default(0);
            $table->string('source_file', 180)->nullable();
            $table->timestamps();

            $table->unique(
                ['dataset', 'year', 'province', 'canton', 'category', 'metric_label'],
                'regional_stats_unique_agg'
            );
            $table->index(['province', 'canton', 'dataset'], 'regional_stats_location_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regional_stats');

        Schema::table('investigations', function (Blueprint $table): void {
            $table->dropColumn('search_mode');
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('open_companies_catalog', function (Blueprint $table): void {
            $table->id();
            $table->string('ruc', 20)->unique();
            $table->string('expediente', 40)->nullable()->index();
            $table->string('legal_name', 255);
            $table->string('normalized_name', 255);
            $table->string('company_type', 100)->nullable();
            $table->string('status', 80)->nullable()->index();
            $table->string('province', 100)->nullable()->index();
            $table->string('city', 100)->nullable();
            $table->string('activity_ciiu', 255)->nullable();
            $table->string('constitution_date', 30)->nullable();
            $table->string('source_dataset', 120)->default('SCVS CSV');
            $table->boolean('is_synthetic')->default(false);
            $table->timestamps();

            $table->index('normalized_name');

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->fullText(['legal_name', 'normalized_name', 'activity_ciiu'], 'open_companies_fulltext');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('open_companies_catalog');
    }
};

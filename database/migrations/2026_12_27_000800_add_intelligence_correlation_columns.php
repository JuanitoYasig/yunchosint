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
            $table->foreignId('parent_investigation_id')
                ->nullable()
                ->after('user_id')
                ->constrained('investigations')
                ->nullOnDelete();
            $table->string('pivot_clue', 255)->nullable()->after('purpose');
            $table->json('manual_clues')->nullable()->after('parsed_plan');
        });
    }

    public function down(): void
    {
        Schema::table('investigations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_investigation_id');
            $table->dropColumn(['pivot_clue', 'manual_clues']);
        });
    }
};

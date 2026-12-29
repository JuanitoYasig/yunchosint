<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('canonical_name', 255);
            $table->string('normalized_name', 255);
            $table->text('summary')->nullable();
            $table->boolean('is_synthetic')->default(false);
            $table->timestamps();

            $table->index(['workspace_id', 'type', 'normalized_name']);

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->fullText(['canonical_name', 'normalized_name'], 'entities_name_fulltext');
            }
        });

        Schema::create('investigation_candidates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('investigation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('entity_id')->constrained()->cascadeOnDelete();
            $table->decimal('match_score', 5, 2)->default(0);
            $table->unsignedInteger('rank_position')->default(1);
            $table->json('score_breakdown')->nullable();
            $table->text('ai_explanation')->nullable();
            $table->string('analyst_status', 30)->default('pending');
            $table->text('analyst_notes')->nullable();
            $table->timestamps();

            $table->unique(['investigation_id', 'entity_id']);
            $table->index(['investigation_id', 'match_score']);
        });

        Schema::create('entity_identifiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('raw_evidence_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->char('value_hash', 64);
            $table->text('value_encrypted');
            $table->string('value_masked', 120);
            $table->boolean('is_verified')->default(false);
            $table->timestamps();

            $table->index(['entity_id', 'type']);
            $table->index(['type', 'value_hash']);
        });

        Schema::create('entity_attributes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('raw_evidence_id')->nullable()->constrained()->nullOnDelete();
            $table->string('attr_key', 80);
            $table->text('attr_value');
            $table->decimal('confidence', 3, 2)->default(0.70);
            $table->timestamp('observed_at')->nullable();
            $table->timestamps();

            $table->index(['entity_id', 'attr_key']);
        });

        Schema::create('entity_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('raw_evidence_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 40)->default('official_record');
            $table->string('platform', 80)->nullable();
            $table->string('url', 1000);
            $table->char('url_hash', 64);
            $table->string('title', 255)->nullable();
            $table->text('snippet')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->boolean('is_manual_verification')->default(false);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['entity_id', 'url_hash']);
            $table->index(['entity_id', 'category']);
        });

        Schema::create('entity_relationships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('target_entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('raw_evidence_id')->nullable()->constrained()->nullOnDelete();
            $table->string('relation_type', 80);
            $table->decimal('confidence', 3, 2)->default(0.70);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['source_entity_id', 'relation_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_relationships');
        Schema::dropIfExists('entity_links');
        Schema::dropIfExists('entity_attributes');
        Schema::dropIfExists('entity_identifiers');
        Schema::dropIfExists('investigation_candidates');
        Schema::dropIfExists('entities');
    }
};

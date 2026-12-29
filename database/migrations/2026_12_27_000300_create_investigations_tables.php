<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investigations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->string('title', 180);
            $table->string('target_type', 30)->default('auto');
            $table->text('raw_input');
            $table->string('image_path', 500)->nullable();
            $table->string('purpose', 120)->default('portfolio_demo');
            $table->json('parsed_plan')->nullable();
            $table->string('ai_provider_used', 80)->nullable();
            $table->longText('ai_executive_summary')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('batch_id', 100)->nullable();
            $table->unsignedInteger('total_queries')->default(0);
            $table->unsignedInteger('completed_queries')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['workspace_id', 'status', 'created_at']);
        });

        Schema::create('search_queries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('investigation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_slug', 100);
            $table->string('provider_name', 120);
            $table->string('query_text', 500);
            $table->json('request_params')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedInteger('results_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            $table->index(['investigation_id', 'status']);
            $table->index(['workspace_id', 'provider_slug']);
        });

        Schema::create('raw_evidences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('search_query_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_name', 120);
            $table->string('source_type', 50);
            $table->char('cache_key', 64);
            $table->string('external_url', 1000)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->char('payload_hash', 64);
            $table->longText('raw_payload');
            $table->timestamp('retrieved_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'cache_key', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('raw_evidences');
        Schema::dropIfExists('search_queries');
        Schema::dropIfExists('investigations');
    }
};

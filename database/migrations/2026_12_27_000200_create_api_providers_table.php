<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_providers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 100);
            $table->string('vendor', 100)->nullable();
            $table->string('category', 50);
            $table->string('connector_type', 40)->default('api_rest');
            $table->string('adapter_key', 80)->default('generic_rest');
            $table->string('logo_icon', 80)->nullable();
            $table->string('logo_url', 500)->nullable();
            $table->string('brand_color', 20)->default('#06b6d4');
            $table->text('description')->nullable();
            $table->string('base_url', 500);
            $table->string('endpoint_template', 600)->nullable();
            $table->string('health_endpoint', 500)->nullable();
            $table->string('http_method', 10)->default('GET');
            $table->string('auth_type', 30)->default('none');
            $table->string('auth_param_name', 100)->nullable();
            $table->text('api_key')->nullable();
            $table->text('api_secret')->nullable();
            $table->json('default_headers')->nullable();
            $table->json('config')->nullable();
            $table->string('docs_url', 500)->nullable();
            $table->string('free_tier_notes', 255)->nullable();
            $table->boolean('requires_key')->default(false);
            $table->boolean('allow_local_host')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(100);
            $table->unsignedInteger('rate_limit_rpm')->default(30);
            $table->unsignedTinyInteger('timeout_seconds')->default(15);
            $table->unsignedInteger('cache_ttl_hours')->default(24);
            $table->decimal('reliability_weight', 3, 2)->default(0.75);
            $table->string('last_status', 30)->default('untested');
            $table->unsignedInteger('last_latency_ms')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'slug']);
            $table->index(['workspace_id', 'category', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_providers');
    }
};

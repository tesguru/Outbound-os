<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('total_emails')->default(0);
            $table->unsignedInteger('processed_emails')->default(0);
            $table->unsignedInteger('valid_count')->default(0);
            $table->unsignedInteger('invalid_count')->default(0);
            $table->unsignedInteger('unknown_count')->default(0);
            $table->unsignedInteger('catch_all_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->string('status', 20)->default('PENDING')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('email_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('verification_batches')->cascadeOnDelete();
            $table->string('email');
            $table->string('normalized_email');
            $table->string('domain');
            $table->string('status', 20)->default('UNKNOWN');
            $table->jsonb('mx_records')->nullable();
            $table->boolean('is_disposable')->default(false);
            $table->boolean('is_role_based')->default(false);
            $table->boolean('is_catch_all')->default(false);
            $table->text('smtp_response')->nullable();
            $table->unsignedInteger('verification_duration_ms')->nullable();
            $table->jsonb('raw_response')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['batch_id', 'normalized_email']);
            $table->index(['batch_id', 'status']);
            $table->index(['batch_id', 'verified_at']);
            $table->index('normalized_email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_verifications');
        Schema::dropIfExists('verification_batches');
    }
};

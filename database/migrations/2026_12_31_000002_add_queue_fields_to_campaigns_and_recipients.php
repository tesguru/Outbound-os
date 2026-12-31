<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            if (! Schema::hasColumn('campaigns', 'draft_jobs_dispatched_at')) {
                $table->timestamp('draft_jobs_dispatched_at')->nullable();
            }
            if (! Schema::hasColumn('campaigns', 'followup_jobs_dispatched_at')) {
                $table->timestamp('followup_jobs_dispatched_at')->nullable();
            }
        });

        Schema::table('recipients', function (Blueprint $table) {
            if (! Schema::hasColumn('recipients', 'draft_error')) {
                $table->text('draft_error')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->dropColumn('draft_error');
        });
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['draft_jobs_dispatched_at', 'followup_jobs_dispatched_at']);
        });
    }
};

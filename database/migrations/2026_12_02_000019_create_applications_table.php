<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resume_id')->nullable()->constrained('candidate_resumes')->nullOnDelete();
            $table->text('cover_letter')->nullable();
            $table->string('status', 40)->default('applied');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['candidate_id', 'job_id']);
            $table->index(['job_id', 'status']);
            $table->index(['candidate_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};

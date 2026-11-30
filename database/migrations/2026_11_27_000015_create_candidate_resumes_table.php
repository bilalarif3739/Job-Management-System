<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_resumes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->string('original_name');
            $table->string('file_path')->unique();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->index(['candidate_profile_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_resumes');
    }
};

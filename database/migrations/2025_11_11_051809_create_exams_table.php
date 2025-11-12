<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->enum('type', ['mock', 'grand'])->default('mock')->index();
            $table->unsignedInteger('duration_minutes');
            $table->boolean('has_negative_marking')->default(true);
            $table->decimal('default_negative_mark', 5, 2)->default(0);
            $table->unsignedInteger('max_attempts')->default(1);
            $table->enum('randomization_mode', ['none', 'blueprint', 'per_student'])->default('blueprint');
            $table->boolean('shuffle_questions')->default(true);
            $table->boolean('shuffle_options')->default(true);
            $table->timestamp('available_from')->nullable()->index();
            $table->timestamp('available_to')->nullable()->index();
            $table->boolean('is_published')->default(false)->index();
            $table->decimal('price', 10, 2)->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exams');
    }
};

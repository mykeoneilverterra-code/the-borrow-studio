<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('dress_model_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dress_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('image_path', 255);
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dress_model_photos');
    }
};

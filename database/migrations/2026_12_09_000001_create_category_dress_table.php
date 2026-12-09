<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('category_dress', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('dress_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['category_id', 'dress_id']);
        });

        DB::table('dresses')->select('id', 'category_id')->chunkById(500, function ($dresses) {
            $now = now();
            DB::table('category_dress')->insert($dresses->map(fn ($dress) => [
                'dress_id' => $dress->id,
                'category_id' => $dress->category_id,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_dress');
    }
};

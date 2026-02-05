<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tag_translation_key', function (Blueprint $table) {
            $table->foreignId('translation_key_id')->constrained()->onDelete('cascade');
            $table->foreignId('tag_id')->constrained()->onDelete('cascade');
            
            $table->unique(['translation_key_id', 'tag_id']);
            $table->index(['tag_id', 'translation_key_id']); // For reverse lookups
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_translation_key');
    }
};

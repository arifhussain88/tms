<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('translation_key_id')->constrained()->onDelete('cascade');
            $table->foreignId('locale_id')->constrained()->onDelete('cascade');
            $table->text('value');
            $table->timestamps();
            
            $table->unique(['translation_key_id', 'locale_id']);
            $table->index('locale_id');
        });

        // Add prefix index for value search
        DB::statement('CREATE INDEX idx_translations_value_prefix ON translations(value(100))');
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};

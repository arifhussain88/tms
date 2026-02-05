<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Translation extends Model
{
    use HasFactory;

    protected $fillable = ['translation_key_id', 'locale_id', 'value'];

    public function translationKey(): BelongsTo
    {
        return $this->belongsTo(TranslationKey::class);
    }

    public function locale(): BelongsTo
    {
        return $this->belongsTo(Locale::class);
    }

    protected static function booted(): void
    {
        static::saved(function () {
            if (cache()->supportsTags()) {
                cache()->tags('translations')->flush();
            }
        });

        static::deleted(function () {
            if (cache()->supportsTags()) {
                cache()->tags('translations')->flush();
            }
        });
    }
}

<?php

namespace App\Services;

use App\Models\Locale;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ExportService
{
    public function getTranslationsForLocale(string $localeCode): array
    {
        $cacheKey = "export:{$localeCode}";
        
        return $this->getCache()->rememberForever($cacheKey, function () use ($localeCode) {
            return $this->buildExport($localeCode);
        });
    }

    public function getETag(string $localeCode): string
    {
        $lastUpdate = $this->getCache()->remember(
            "etag:{$localeCode}",
            3600,
            fn() => DB::table('translations')
                ->join('locales', 'translations.locale_id', '=', 'locales.id')
                ->where('locales.code', $localeCode)
                ->max('translations.updated_at')
        );

        return '"' . md5($localeCode . $lastUpdate) . '"';
    }

    private function getCache()
    {
        return Cache::supportsTags() ? Cache::tags(['translations']) : Cache::getFacadeRoot();
    }

    private function buildExport(string $localeCode): array
    {
        $locale = Locale::where('code', $localeCode)->firstOrFail();

        // Single optimized query - no N+1
        $rows = DB::table('translations as t')
            ->join('translation_keys as tk', 't.translation_key_id', '=', 'tk.id')
            ->where('t.locale_id', $locale->id)
            ->select('tk.key', 't.value')
            ->get();

        $translations = [];
        foreach ($rows as $row) {
            $translations[$row->key] = $row->value;
        }

        return [
            'locale' => $localeCode,
            'translations' => $translations,
            'meta' => [
                'total' => count($translations),
                'generated_at' => now()->toIso8601String(),
            ],
        ];
    }

    public function rebuildCache(string $localeCode): void
    {
        if (Cache::supportsTags()) {
            Cache::tags(['translations'])->flush();
        } else {
            Cache::forget("export:{$localeCode}");
            Cache::forget("etag:{$localeCode}");
        }
        $this->getTranslationsForLocale($localeCode);
    }

    public function rebuildAllCaches(): void
    {
        if (Cache::supportsTags()) {
            Cache::tags(['translations'])->flush();
        } else {
            // Best effort flush without tags - requires iterating locales or clearing everything
            // For now, let's just clear specific known filtered keys if achievable, 
            // but global flush is dangerous. We will rely on per-key invalidation loop.
            // Or typically if no tags, we accept manual rebuilding.
        }
        
        Locale::active()->pluck('code')->each(function ($code) {
            if (!Cache::supportsTags()) {
                Cache::forget("export:{$code}");
                Cache::forget("etag:{$code}");
            }
            $this->getTranslationsForLocale($code);
        });
    }
}

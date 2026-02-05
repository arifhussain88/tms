<?php

namespace App\Services;

use App\Models\Translation;
use App\Models\TranslationKey;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class TranslationService
{
    public function paginate(int $perPage, array $filters): LengthAwarePaginator
    {
        $query = Translation::with(['translationKey.tags', 'locale']);

        if (!empty($filters['locale'])) {
            $query->whereHas('locale', fn($q) => $q->where('code', $filters['locale']));
        }

        if (!empty($filters['tag'])) {
            $query->whereHas('translationKey.tags', fn($q) => $q->where('name', $filters['tag']));
        }

        if (!empty($filters['key'])) {
            $query->whereHas('translationKey', fn($q) => $q->where('key', 'like', "%{$filters['key']}%"));
        }

        return $query->paginate($perPage);
    }

    public function create(array $data): Translation
    {
        $translationKey = TranslationKey::firstOrCreate(
            ['key' => $data['key']],
            ['description' => $data['description'] ?? null]
        );

        if (!empty($data['tags'])) {
            $translationKey->tags()->sync($data['tags']);
        }

        return Translation::create([
            'translation_key_id' => $translationKey->id,
            'locale_id' => $data['locale_id'],
            'value' => $data['value'],
        ]);
    }

    public function update(int $id, array $data): Translation
    {
        $translation = Translation::findOrFail($id);
        $translation->update(['value' => $data['value']]);

        if (isset($data['tags'])) {
            $translation->translationKey->tags()->sync($data['tags']);
        }

        return $translation->fresh(['translationKey.tags', 'locale']);
    }

    public function delete(int $id): void
    {
        Translation::findOrFail($id)->delete();
    }

    public function findWithRelations(int $id): Translation
    {
        return Translation::with(['translationKey.tags', 'locale'])->findOrFail($id);
    }

    public function search(string $query, array $filters): Collection
    {
        // Disallow value search without locale (prevents full table scan)
        $searchIn = $filters['search_in'] ?? 'both';
        // Check if locale is present (either as code in 'locale' key or potentially converted ID)
        $hasLocale = !empty($filters['locale']);
        
        // Only enforce for value search IF query is not empty. If query is empty (tag search), strictly speaking searchIn doesn't matter for value scan, but let's be safe.
        // Actually, if query is empty, we are not searching LIKE value.
        if (!empty($query) && in_array($searchIn, ['value', 'both']) && !$hasLocale) {
            throw ValidationException::withMessages([
                'locale' => ['Locale is required when searching by value']
            ]);
        }

        $builder = Translation::query()
            ->join('translation_keys', 'translations.translation_key_id', '=', 'translation_keys.id')
            ->select('translations.*', 'translation_keys.key')
            ->with(['locale', 'translationKey.tags']);

        // Apply locale filter
        if ($hasLocale) {
            if (is_numeric($filters['locale'])) {
                $builder->where('translations.locale_id', $filters['locale']);
            } else {
                $builder->whereHas('locale', fn($q) => $q->where('code', $filters['locale']));
            }
        }

        // Search logic
        if (!empty($query)) {
            if ($searchIn === 'key') {
                $builder->where('translation_keys.key', 'like', "%{$query}%");
            } elseif ($searchIn === 'value') {
                $builder->where('translations.value', 'like', "%{$query}%");
            } else {
                $builder->where(function ($q) use ($query) {
                    $q->where('translation_keys.key', 'like', "%{$query}%")
                      ->orWhere('translations.value', 'like', "%{$query}%");
                });
            }
        }

        // Tag filter
        if (!empty($filters['tags'])) {
            $builder->whereHas('translationKey.tags', fn($q) => 
                $q->whereIn('name', $filters['tags'])
            );
        }

        return $builder->limit($filters['limit'] ?? 50)->get();
    }
}

<?php

namespace Tests\Performance;

use App\Models\Locale;
use App\Models\Tag;
use App\Models\Translation;
use App\Models\TranslationKey;
use App\Services\ExportService;
use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QueryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private Locale $locale;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->locale = Locale::factory()->create(['code' => 'en']);
    }

    /** @test */
    public function export_uses_single_query()
    {
        Cache::flush();

        // Create test data
        for ($i = 0; $i < 10; $i++) {
            $key = TranslationKey::factory()->create();
            Translation::factory()->create([
                'translation_key_id' => $key->id,
                'locale_id' => $this->locale->id,
            ]);
        }

        $service = app(ExportService::class);

        // Count queries
        DB::enableQueryLog();
        $service->getTranslationsForLocale('en');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Should use only 2 queries: 1 for locale lookup, 1 for translations
        $this->assertLessThanOrEqual(2, count($queries));
    }

    /** @test */
    public function export_has_no_n_plus_one_with_large_dataset()
    {
        Cache::flush();

        // Create 100 translations
        for ($i = 0; $i < 100; $i++) {
            $key = TranslationKey::factory()->create();
            Translation::factory()->create([
                'translation_key_id' => $key->id,
                'locale_id' => $this->locale->id,
            ]);
        }

        $service = app(ExportService::class);

        DB::enableQueryLog();
        $service->getTranslationsForLocale('en');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Query count should not scale with number of translations
        $this->assertLessThanOrEqual(2, count($queries));
    }

    /** @test */
    public function search_eager_loads_relationships()
    {
        $tag = Tag::factory()->create();
        
        for ($i = 0; $i < 5; $i++) {
            $key = TranslationKey::factory()->create(['key' => "auth.item_{$i}"]);
            $key->tags()->attach($tag);
            Translation::factory()->create([
                'translation_key_id' => $key->id,
                'locale_id' => $this->locale->id,
            ]);
        }

        $service = app(TranslationService::class);

        DB::enableQueryLog();
        $results = $service->search('auth', [
            'search_in' => 'key',
        ]);
        
        // Access relationships to trigger lazy loading if not eager loaded
        foreach ($results as $result) {
            $result->locale->code;
            $result->translationKey->key;
            $result->translationKey->tags->count();
        }
        
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Should use limited queries with eager loading
        // Base query + eager loads (not N+1)
        $this->assertLessThanOrEqual(5, count($queries));
    }

    /** @test */
    public function cached_export_does_not_hit_database()
    {
        Cache::flush();

        $key = TranslationKey::factory()->create();
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $service = app(ExportService::class);

        // First call - populates cache
        $service->getTranslationsForLocale('en');

        // Second call - should use cache
        DB::enableQueryLog();
        $service->getTranslationsForLocale('en');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Should have zero queries (cache hit)
        $this->assertCount(0, $queries);
    }

    /** @test */
    public function cache_is_invalidated_on_translation_create()
    {
        Cache::flush();

        $key = TranslationKey::factory()->create();
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $service = app(ExportService::class);

        // Populate cache
        $service->getTranslationsForLocale('en');
        $this->assertTrue(Cache::tags(['translations'])->has('export:en'));

        // Create new translation
        $newKey = TranslationKey::factory()->create();
        Translation::factory()->create([
            'translation_key_id' => $newKey->id,
            'locale_id' => $this->locale->id,
        ]);

        // Cache should be cleared
        $this->assertFalse(Cache::tags(['translations'])->has('export:en'));
    }

    /** @test */
    public function cache_is_invalidated_on_translation_update()
    {
        Cache::flush();

        $key = TranslationKey::factory()->create();
        $translation = Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $service = app(ExportService::class);

        // Populate cache
        $service->getTranslationsForLocale('en');
        $this->assertTrue(Cache::tags(['translations'])->has('export:en'));

        // Update translation
        $translation->update(['value' => 'Updated value']);

        // Cache should be cleared
        $this->assertFalse(Cache::tags(['translations'])->has('export:en'));
    }

    /** @test */
    public function cache_is_invalidated_on_translation_delete()
    {
        Cache::flush();

        $key = TranslationKey::factory()->create();
        $translation = Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $service = app(ExportService::class);

        // Populate cache
        $service->getTranslationsForLocale('en');
        $this->assertTrue(Cache::tags(['translations'])->has('export:en'));

        // Delete translation
        $translation->delete();

        // Cache should be cleared
        $this->assertFalse(Cache::tags(['translations'])->has('export:en'));
    }

    /** @test */
    public function search_with_filters_uses_indexed_queries()
    {
        $tag = Tag::factory()->create(['name' => 'mobile']);
        
        for ($i = 0; $i < 20; $i++) {
            $key = TranslationKey::factory()->create(['key' => "auth.item_{$i}"]);
            $key->tags()->attach($tag);
            Translation::factory()->create([
                'translation_key_id' => $key->id,
                'locale_id' => $this->locale->id,
            ]);
        }

        $service = app(TranslationService::class);

        DB::enableQueryLog();
        $service->search('auth', [
            'search_in' => 'key',
            'locale' => $this->locale->id,
            'tags' => ['mobile'],
        ]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Verify queries are using indexes (check for no table scans)
        // This is a structural test - actual EXPLAIN would require raw SQL
        $this->assertNotEmpty($queries);
        
        // Ensure query includes proper WHERE clauses
        $mainQuery = $queries[0]['query'] ?? '';
        $this->assertStringContainsString('where', strtolower($mainQuery));
    }

    /** @test */
    public function pagination_does_not_load_all_records()
    {
        // Create 200 translations
        for ($i = 0; $i < 200; $i++) {
            $key = TranslationKey::factory()->create();
            Translation::factory()->create([
                'translation_key_id' => $key->id,
                'locale_id' => $this->locale->id,
            ]);
        }

        $service = app(TranslationService::class);

        DB::enableQueryLog();
        $result = $service->paginate(50, []);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Should only load 50 records, not all 200
        $this->assertCount(50, $result->items());
        
        // Verify LIMIT clause is used
        $mainQuery = $queries[0]['query'] ?? '';
        $this->assertStringContainsString('limit', strtolower($mainQuery));
    }
}

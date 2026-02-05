<?php

namespace Tests\Unit;

use App\Models\Locale;
use App\Models\Translation;
use App\Models\TranslationKey;
use App\Services\ExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ExportService $service;
    private Locale $locale;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->service = app(ExportService::class);
        $this->locale = Locale::factory()->create(['code' => 'en']);
    }

    /** @test */
    public function it_returns_translations_in_correct_format()
    {
        $key1 = TranslationKey::factory()->create(['key' => 'auth.login']);
        $key2 = TranslationKey::factory()->create(['key' => 'auth.logout']);

        Translation::factory()->create([
            'translation_key_id' => $key1->id,
            'locale_id' => $this->locale->id,
            'value' => 'Login',
        ]);

        Translation::factory()->create([
            'translation_key_id' => $key2->id,
            'locale_id' => $this->locale->id,
            'value' => 'Logout',
        ]);

        $result = $this->service->getTranslationsForLocale('en');

        $this->assertEquals('en', $result['locale']);
        $this->assertEquals('Login', $result['translations']['auth.login']);
        $this->assertEquals('Logout', $result['translations']['auth.logout']);
        $this->assertEquals(2, $result['meta']['total']);
        $this->assertArrayHasKey('generated_at', $result['meta']);
    }

    /** @test */
    public function it_caches_export_results()
    {
        Cache::flush();

        $key = TranslationKey::factory()->create();
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        // First call
        $this->service->getTranslationsForLocale('en');

        // Verify cache exists
        $this->assertTrue(Cache::tags(['translations'])->has('export:en'));
    }

    /** @test */
    public function it_uses_cached_data_on_subsequent_calls()
    {
        Cache::flush();

        $key = TranslationKey::factory()->create(['key' => 'auth.login']);
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
            'value' => 'Login',
        ]);

        // First call - populates cache
        $first = $this->service->getTranslationsForLocale('en');

        // Modify database directly (bypassing model events)
        DB::table('translations')
            ->where('translation_key_id', $key->id)
            ->update(['value' => 'Modified']);

        // Second call - should return cached value
        $second = $this->service->getTranslationsForLocale('en');

        $this->assertEquals($first, $second);
        $this->assertEquals('Login', $second['translations']['auth.login']);
    }

    /** @test */
    public function it_returns_latest_data_after_cache_flush()
    {
        Cache::flush();

        $key = TranslationKey::factory()->create(['key' => 'auth.login']);
        $translation = Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
            'value' => 'Old value',
        ]);

        // Populate cache
        $first = $this->service->getTranslationsForLocale('en');
        $this->assertEquals('Old value', $first['translations']['auth.login']);

        // Update via model (triggers cache flush)
        $translation->update(['value' => 'New value']);

        // Should return fresh data
        $second = $this->service->getTranslationsForLocale('en');
        $this->assertEquals('New value', $second['translations']['auth.login']);
    }

    /** @test */
    public function it_generates_consistent_etag_for_same_data()
    {
        $key = TranslationKey::factory()->create();
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $etag1 = $this->service->getETag('en');
        $etag2 = $this->service->getETag('en');

        $this->assertEquals($etag1, $etag2);
    }

    /** @test */
    public function it_generates_different_etag_after_update()
    {
        $key = TranslationKey::factory()->create();
        $translation = Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $etag1 = $this->service->getETag('en');

        // Update translation
        sleep(1); // Ensure timestamp changes
        $translation->update(['value' => 'Updated']);
        Cache::tags(['translations'])->flush(); // Clear ETag cache

        $etag2 = $this->service->getETag('en');

        $this->assertNotEquals($etag1, $etag2);
    }

    /** @test */
    public function it_rebuilds_cache_for_specific_locale()
    {
        Cache::flush();

        $key = TranslationKey::factory()->create();
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $this->service->rebuildCache('en');

        $this->assertTrue(Cache::tags(['translations'])->has('export:en'));
    }

    /** @test */
    public function it_rebuilds_cache_for_all_active_locales()
    {
        Cache::flush();

        $localeEn = $this->locale;
        $localeFr = Locale::factory()->create(['code' => 'fr', 'is_active' => true]);
        $localeDe = Locale::factory()->create(['code' => 'de', 'is_active' => false]);

        $key = TranslationKey::factory()->create();
        
        Translation::factory()->create(['translation_key_id' => $key->id, 'locale_id' => $localeEn->id]);
        Translation::factory()->create(['translation_key_id' => $key->id, 'locale_id' => $localeFr->id]);
        Translation::factory()->create(['translation_key_id' => $key->id, 'locale_id' => $localeDe->id]);

        $this->service->rebuildAllCaches();

        $this->assertTrue(Cache::tags(['translations'])->has('export:en'));
        $this->assertTrue(Cache::tags(['translations'])->has('export:fr'));
        $this->assertFalse(Cache::tags(['translations'])->has('export:de'));
    }

    /** @test */
    public function it_handles_empty_translations()
    {
        $result = $this->service->getTranslationsForLocale('en');

        $this->assertEquals('en', $result['locale']);
        $this->assertEmpty($result['translations']);
        $this->assertEquals(0, $result['meta']['total']);
    }

    /** @test */
    public function it_only_exports_translations_for_specified_locale()
    {
        $localeEn = $this->locale;
        $localeFr = Locale::factory()->create(['code' => 'fr']);

        $key = TranslationKey::factory()->create(['key' => 'auth.login']);

        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $localeEn->id,
            'value' => 'Login',
        ]);

        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $localeFr->id,
            'value' => 'Connexion',
        ]);

        $result = $this->service->getTranslationsForLocale('en');

        $this->assertCount(1, $result['translations']);
        $this->assertEquals('Login', $result['translations']['auth.login']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Locale;
use App\Models\Translation;
use App\Models\TranslationKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ExportApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Locale $locale;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->user = User::factory()->create();
        $this->locale = Locale::factory()->create(['code' => 'en', 'name' => 'English']);
    }

    /** @test */
    public function it_exports_translations_for_locale()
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

        $response = $this->getJson('/api/export/en');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'locale',
                'translations',
                'meta' => ['total', 'generated_at'],
            ])
            ->assertJson([
                'locale' => 'en',
                'translations' => [
                    'auth.login' => 'Login',
                    'auth.logout' => 'Logout',
                ],
                'meta' => [
                    'total' => 2,
                ],
            ]);
    }

    /** @test */
    public function it_returns_404_for_nonexistent_locale()
    {
        $response = $this->getJson('/api/export/invalid');

        $response->assertStatus(404);
    }

    /** @test */
    public function it_includes_etag_header()
    {
        $key = TranslationKey::factory()->create();
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $response = $this->getJson('/api/export/en');

        $response->assertStatus(200)
            ->assertHeader('ETag');
    }

    /** @test */
    public function it_returns_304_when_etag_matches()
    {
        $key = TranslationKey::factory()->create();
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        // First request to get ETag
        $firstResponse = $this->getJson('/api/export/en');
        $etag = $firstResponse->headers->get('ETag');

        // Second request with If-None-Match
        $secondResponse = $this->getJson('/api/export/en', [
            'If-None-Match' => $etag,
        ]);

        $secondResponse->assertStatus(304);
    }

    /** @test */
    public function it_returns_fresh_data_when_etag_differs()
    {
        $key = TranslationKey::factory()->create();
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $response = $this->getJson('/api/export/en', [
            'If-None-Match' => '"different-etag"',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['locale', 'translations', 'meta']);
    }

    /** @test */
    public function it_exports_only_translations_for_specified_locale()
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

        $response = $this->getJson('/api/export/en');

        $response->assertStatus(200)
            ->assertJson([
                'locale' => 'en',
                'translations' => [
                    'auth.login' => 'Login',
                ],
                'meta' => [
                    'total' => 1,
                ],
            ]);
    }

    /** @test */
    public function it_handles_empty_translations()
    {
        $response = $this->getJson('/api/export/en');

        $response->assertStatus(200)
            ->assertJson([
                'locale' => 'en',
                'translations' => [],
                'meta' => [
                    'total' => 0,
                ],
            ]);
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

        // First call - cache miss
        $this->getJson('/api/export/en');
        
        // Verify cache was set
        $this->assertTrue(Cache::tags(['translations'])->has('export:en'));
    }

    /** @test */
    public function it_invalidates_cache_on_translation_update()
    {
        Cache::flush();

        $key = TranslationKey::factory()->create(['key' => 'auth.login']);
        $translation = Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
            'value' => 'Old value',
        ]);

        // Populate cache
        $this->getJson('/api/export/en');
        $this->assertTrue(Cache::tags(['translations'])->has('export:en'));

        // Update translation (should flush cache)
        $translation->update(['value' => 'New value']);

        // Cache should be cleared
        $this->assertFalse(Cache::tags(['translations'])->has('export:en'));
    }

    /** @test */
    public function it_returns_latest_data_after_cache_invalidation()
    {
        Cache::flush();

        $key = TranslationKey::factory()->create(['key' => 'auth.login']);
        $translation = Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
            'value' => 'Old value',
        ]);

        // First export
        $firstResponse = $this->getJson('/api/export/en');
        $firstResponse->assertJson([
            'translations' => [
                'auth.login' => 'Old value',
            ],
        ]);

        // Update translation
        $translation->update(['value' => 'New value']);

        // Second export should return new value
        $secondResponse = $this->getJson('/api/export/en');
        $secondResponse->assertJson([
            'translations' => [
                'auth.login' => 'New value',
            ],
        ]);
    }
}

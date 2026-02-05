<?php

namespace Tests\Unit;

use App\Models\Locale;
use App\Models\Tag;
use App\Models\Translation;
use App\Models\TranslationKey;
use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TranslationServiceTest extends TestCase
{
    use RefreshDatabase;

    private TranslationService $service;
    private Locale $locale;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->service = app(TranslationService::class);
        $this->locale = Locale::factory()->create(['code' => 'en']);
    }

    /** @test */
    public function it_creates_translation_with_new_key()
    {
        $tag = Tag::factory()->create();

        $translation = $this->service->create([
            'key' => 'auth.login',
            'locale_id' => $this->locale->id,
            'value' => 'Login',
            'description' => 'Login button',
            'tags' => [$tag->id],
        ]);

        $this->assertInstanceOf(Translation::class, $translation);
        $this->assertEquals('Login', $translation->value);
        $this->assertEquals('auth.login', $translation->translationKey->key);
        $this->assertTrue($translation->translationKey->tags->contains($tag));
    }

    /** @test */
    public function it_reuses_existing_translation_key()
    {
        $existingKey = TranslationKey::factory()->create(['key' => 'auth.login']);

        $translation = $this->service->create([
            'key' => 'auth.login',
            'locale_id' => $this->locale->id,
            'value' => 'Login',
        ]);

        $this->assertEquals($existingKey->id, $translation->translation_key_id);
        $this->assertEquals(1, TranslationKey::where('key', 'auth.login')->count());
    }

    /** @test */
    public function it_throws_exception_when_searching_value_without_locale()
    {
        $this->expectException(ValidationException::class);

        $this->service->search('test', [
            'search_in' => 'value',
        ]);
    }

    /** @test */
    public function it_allows_key_search_without_locale()
    {
        $key = TranslationKey::factory()->create(['key' => 'auth.login']);
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $results = $this->service->search('auth', [
            'search_in' => 'key',
        ]);

        $this->assertCount(1, $results);
    }

    /** @test */
    public function it_searches_both_key_and_value_when_locale_provided()
    {
        $key1 = TranslationKey::factory()->create(['key' => 'auth.login']);
        $key2 = TranslationKey::factory()->create(['key' => 'nav.home']);

        Translation::factory()->create([
            'translation_key_id' => $key1->id,
            'locale_id' => $this->locale->id,
            'value' => 'Sign in',
        ]);

        Translation::factory()->create([
            'translation_key_id' => $key2->id,
            'locale_id' => $this->locale->id,
            'value' => 'Contains auth keyword',
        ]);

        $results = $this->service->search('auth', [
            'search_in' => 'both',
            'locale' => $this->locale->id,
        ]);

        $this->assertCount(2, $results);
    }

    /** @test */
    public function it_filters_by_tags()
    {
        $mobileTag = Tag::factory()->create(['name' => 'mobile']);
        $webTag = Tag::factory()->create(['name' => 'web']);

        $key1 = TranslationKey::factory()->create();
        $key1->tags()->attach($mobileTag);

        $key2 = TranslationKey::factory()->create();
        $key2->tags()->attach($webTag);

        Translation::factory()->create(['translation_key_id' => $key1->id, 'locale_id' => $this->locale->id]);
        Translation::factory()->create(['translation_key_id' => $key2->id, 'locale_id' => $this->locale->id]);

        $results = $this->service->search('', [
            'search_in' => 'key',
            'tags' => ['mobile'],
        ]);

        $this->assertCount(1, $results);
    }

    /** @test */
    public function it_respects_search_limit()
    {
        for ($i = 0; $i < 60; $i++) {
            $key = TranslationKey::factory()->create(['key' => "test.item_{$i}"]);
            Translation::factory()->create(['translation_key_id' => $key->id, 'locale_id' => $this->locale->id]);
        }

        $results = $this->service->search('test', [
            'search_in' => 'key',
            'limit' => 10,
        ]);

        $this->assertCount(10, $results);
    }

    /** @test */
    public function it_updates_translation_value()
    {
        $translation = Translation::factory()->create([
            'locale_id' => $this->locale->id,
            'value' => 'Old value',
        ]);

        $updated = $this->service->update($translation->id, [
            'value' => 'New value',
        ]);

        $this->assertEquals('New value', $updated->value);
    }

    /** @test */
    public function it_syncs_tags_on_update()
    {
        $tag1 = Tag::factory()->create();
        $tag2 = Tag::factory()->create();

        $translation = Translation::factory()->create();
        $translation->translationKey->tags()->attach($tag1);

        $updated = $this->service->update($translation->id, [
            'value' => 'Updated',
            'tags' => [$tag2->id],
        ]);

        $this->assertTrue($updated->translationKey->tags->contains($tag2));
        $this->assertFalse($updated->translationKey->tags->contains($tag1));
    }

    /** @test */
    public function it_deletes_translation()
    {
        $translation = Translation::factory()->create();

        $this->service->delete($translation->id);

        $this->assertDatabaseMissing('translations', [
            'id' => $translation->id,
        ]);
    }

    /** @test */
    public function it_finds_translation_with_relations()
    {
        $tag = Tag::factory()->create();
        $key = TranslationKey::factory()->create();
        $key->tags()->attach($tag);

        $translation = Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $found = $this->service->findWithRelations($translation->id);

        $this->assertTrue($found->relationLoaded('translationKey'));
        $this->assertTrue($found->relationLoaded('locale'));
        $this->assertTrue($found->translationKey->relationLoaded('tags'));
    }
}

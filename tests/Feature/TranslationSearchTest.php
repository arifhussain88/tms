<?php

namespace Tests\Feature;

use App\Models\Locale;
use App\Models\Tag;
use App\Models\Translation;
use App\Models\TranslationKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranslationSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Locale $locale;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->user = User::factory()->create();
        $this->locale = Locale::factory()->create(['code' => 'en']);
    }

    /** @test */
    public function it_searches_by_key()
    {
        $key1 = TranslationKey::factory()->create(['key' => 'auth.login']);
        $key2 = TranslationKey::factory()->create(['key' => 'auth.logout']);
        $key3 = TranslationKey::factory()->create(['key' => 'nav.home']);

        Translation::factory()->create(['translation_key_id' => $key1->id, 'locale_id' => $this->locale->id]);
        Translation::factory()->create(['translation_key_id' => $key2->id, 'locale_id' => $this->locale->id]);
        Translation::factory()->create(['translation_key_id' => $key3->id, 'locale_id' => $this->locale->id]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?q=auth&search_in=key');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    /** @test */
    public function it_searches_by_value_with_locale()
    {
        $key1 = TranslationKey::factory()->create();
        $key2 = TranslationKey::factory()->create();

        Translation::factory()->create([
            'translation_key_id' => $key1->id,
            'locale_id' => $this->locale->id,
            'value' => 'Click here to login',
        ]);
        
        Translation::factory()->create([
            'translation_key_id' => $key2->id,
            'locale_id' => $this->locale->id,
            'value' => 'Welcome home',
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?q=login&search_in=value&locale=en');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.value', 'Click here to login');
    }

    /** @test */
    public function it_rejects_value_search_without_locale()
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?q=login&search_in=value');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['locale']);
    }

    /** @test */
    public function it_searches_by_tag()
    {
        $tag = Tag::factory()->create(['name' => 'mobile']);
        
        $key1 = TranslationKey::factory()->create();
        $key1->tags()->attach($tag);
        
        $key2 = TranslationKey::factory()->create();

        Translation::factory()->create(['translation_key_id' => $key1->id, 'locale_id' => $this->locale->id]);
        Translation::factory()->create(['translation_key_id' => $key2->id, 'locale_id' => $this->locale->id]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?q=&tags=mobile');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    /** @test */
    public function it_searches_with_multiple_filters()
    {
        $tag = Tag::factory()->create(['name' => 'mobile']);
        
        $key1 = TranslationKey::factory()->create(['key' => 'auth.login']);
        $key1->tags()->attach($tag);
        
        $key2 = TranslationKey::factory()->create(['key' => 'auth.logout']);
        $key2->tags()->attach($tag);
        
        $key3 = TranslationKey::factory()->create(['key' => 'nav.home']);

        Translation::factory()->create(['translation_key_id' => $key1->id, 'locale_id' => $this->locale->id]);
        Translation::factory()->create(['translation_key_id' => $key2->id, 'locale_id' => $this->locale->id]);
        Translation::factory()->create(['translation_key_id' => $key3->id, 'locale_id' => $this->locale->id]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?q=auth&locale=en&tags=mobile&search_in=key');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    /** @test */
    public function it_limits_search_results()
    {
        $key = TranslationKey::factory()->create(['key' => 'test.item']);
        
        for ($i = 0; $i < 60; $i++) {
            $k = TranslationKey::factory()->create(['key' => "auth.item_{$i}"]);
            Translation::factory()->create(['translation_key_id' => $k->id, 'locale_id' => $this->locale->id]);
        }

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?q=auth&limit=10&search_in=key');

        $response->assertStatus(200)
            ->assertJsonCount(10, 'data');
    }



    /** @test */
    public function it_validates_minimum_query_length()
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/translations/search?q=a');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['q']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Locale;
use App\Models\Tag;
use App\Models\Translation;
use App\Models\TranslationKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranslationApiTest extends TestCase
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
    public function it_creates_translation_successfully()
    {
        $tag = Tag::factory()->create(['name' => 'mobile']);

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/translations', [
                'key' => 'auth.login',
                'locale_code' => 'en',
                'value' => 'Login to your account',
                'description' => 'Login button text',
                'tags' => ['mobile'],
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['id', 'key', 'locale', 'value', 'tags', 'created_at']);

        $this->assertDatabaseHas('translation_keys', [
            'key' => 'auth.login',
            'description' => 'Login button text',
        ]);

        $this->assertDatabaseHas('translations', [
            'locale_id' => $this->locale->id,
            'value' => 'Login to your account',
        ]);
    }

    /** @test */
    public function it_validates_required_fields_on_create()
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/translations', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['key', 'locale_code', 'value']);
    }

    /** @test */
    public function it_validates_locale_exists_on_create()
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/translations', [
                'key' => 'auth.login',
                'locale_code' => 'invalid',
                'value' => 'Login',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['locale_code']);
    }

    /** @test */
    public function it_prevents_duplicate_key_locale_combination()
    {
        $key = TranslationKey::factory()->create(['key' => 'auth.login']);
        Translation::factory()->create([
            'translation_key_id' => $key->id,
            'locale_id' => $this->locale->id,
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/translations', [
                'key' => 'auth.login',
                'locale_code' => 'en',
                'value' => 'Different value',
            ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function it_updates_translation_successfully()
    {
        $translation = Translation::factory()->create([
            'locale_id' => $this->locale->id,
            'value' => 'Old value',
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->putJson("/api/translations/{$translation->id}", [
                'value' => 'New value',
            ]);

        $response->assertStatus(200)
            ->assertJson(['value' => 'New value']);

        $this->assertDatabaseHas('translations', [
            'id' => $translation->id,
            'value' => 'New value',
        ]);
    }

    /** @test */
    public function it_updates_translation_tags()
    {
        $tag1 = Tag::factory()->create(['name' => 'mobile']);
        $tag2 = Tag::factory()->create(['name' => 'web']);
        
        $translation = Translation::factory()->create();
        $translation->translationKey->tags()->attach($tag1);

        $response = $this->actingAs($this->user, 'sanctum')
            ->putJson("/api/translations/{$translation->id}", [
                'value' => 'Updated',
                'tags' => [$tag2->id],
            ]);

        $response->assertStatus(200);
        
        $this->assertTrue($translation->translationKey->fresh()->tags->contains($tag2));
        $this->assertFalse($translation->translationKey->fresh()->tags->contains($tag1));
    }

    /** @test */
    public function it_returns_404_when_updating_nonexistent_translation()
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->putJson('/api/translations/99999', [
                'value' => 'New value',
            ]);

        $response->assertStatus(404);
    }



    /** @test */
    public function it_deletes_translation_successfully()
    {
        $translation = Translation::factory()->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->deleteJson("/api/translations/{$translation->id}");

        $response->assertStatus(204);
        
        $this->assertDatabaseMissing('translations', [
            'id' => $translation->id,
        ]);
    }
}

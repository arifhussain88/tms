<?php

namespace Database\Seeders;

use App\Models\Locale;
use App\Models\Tag;
use App\Models\TranslationKey;
use App\Models\Translation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TranslationSeeder extends Seeder
{
    private const BATCH_SIZE = 1000;
    private const TOTAL_KEYS = 100000;

    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        
        // Seed locales
        $locales = $this->seedLocales();
        
        // Seed tags
        $tags = $this->seedTags();
        
        // Seed translation keys and translations in batches
        $this->seedTranslations($locales, $tags);
        
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
    }

    private function seedLocales(): array
    {
        $locales = [
            ['code' => 'en', 'name' => 'English', 'is_active' => true],
            ['code' => 'fr', 'name' => 'French', 'is_active' => true],
            ['code' => 'es', 'name' => 'Spanish', 'is_active' => true],
            ['code' => 'de', 'name' => 'German', 'is_active' => true],
            ['code' => 'it', 'name' => 'Italian', 'is_active' => true],
        ];

        foreach ($locales as $locale) {
            Locale::create($locale);
        }

        return Locale::all();
    }

    private function seedTags(): array
    {
        $tags = ['mobile', 'desktop', 'web', 'admin', 'public', 'email'];

        foreach ($tags as $tag) {
            Tag::create(['name' => $tag]);
        }

        return Tag::all();
    }

    private function seedTranslations($locales, $tags): void
    {
        $categories = ['auth', 'nav', 'form', 'error', 'success', 'validation', 'profile', 'settings'];
        
        for ($batch = 0; $batch < self::TOTAL_KEYS / self::BATCH_SIZE; $batch++) {
            $keyBatch = [];
            $translationBatch = [];
            $pivotBatch = [];

            for ($i = 0; $i < self::BATCH_SIZE; $i++) {
                $keyId = ($batch * self::BATCH_SIZE) + $i + 1;
                $category = $categories[array_rand($categories)];
                
                $keyBatch[] = [
                    'id' => $keyId,
                    'key' => "{$category}.key_{$keyId}",
                    'description' => "Description for key {$keyId}",
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                // Create translations for each locale
                foreach ($locales as $locale) {
                    $translationBatch[] = [
                        'translation_key_id' => $keyId,
                        'locale_id' => $locale->id,
                        'value' => "Translation value for key {$keyId} in {$locale->code}",
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                // Assign random tags
                $randomTags = $tags->random(rand(1, 3));
                foreach ($randomTags as $tag) {
                    $pivotBatch[] = [
                        'translation_key_id' => $keyId,
                        'tag_id' => $tag->id,
                    ];
                }
            }

            DB::table('translation_keys')->insert($keyBatch);
            DB::table('translations')->insert($translationBatch);
            DB::table('translation_key_tag')->insert($pivotBatch);

            echo "Seeded batch " . ($batch + 1) . " of " . (self::TOTAL_KEYS / self::BATCH_SIZE) . "\n";
        }
    }
}

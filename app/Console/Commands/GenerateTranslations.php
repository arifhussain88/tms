<?php

namespace App\Console\Commands;

use App\Models\Locale;
use App\Models\Tag;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateTranslations extends Command
{
    protected $signature = 'translations:generate {count=100000}';
    protected $description = 'Generate realistic translation data with multiple locales and non-uniform tags';

    private const BATCH_SIZE = 500;
    private const CATEGORIES = ['auth', 'nav', 'form', 'error', 'validation', 'profile', 'settings', 'dashboard'];

    public function handle(): int
    {
        $count = (int) $this->argument('count');
        $locales = Locale::all();
        $tags = Tag::all();

        if ($locales->isEmpty() || $tags->isEmpty()) {
            $this->error('Please seed locales and tags first using BaseDataSeeder');
            return 1;
        }

        $this->info("Generating {$count} translation keys...");
        
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('translations')->truncate();
        DB::table('translation_keys')->truncate();
        DB::table('translation_key_tag')->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $batches = ceil($count / self::BATCH_SIZE);
        $bar = $this->output->createProgressBar($batches);

        for ($batch = 0; $batch < $batches; $batch++) {
            $keyBatch = [];
            $translationBatch = [];
            $pivotBatch = [];

            for ($i = 0; $i < self::BATCH_SIZE && ($batch * self::BATCH_SIZE + $i) < $count; $i++) {
                $index = $batch * self::BATCH_SIZE + $i;
                $category = self::CATEGORIES[$index % count(self::CATEGORIES)];
                $keyId = $index + 1;

                $keyBatch[] = [
                    'id' => $keyId,
                    'key' => "{$category}.item_{$index}",
                    'description' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                // Create translation for each locale
                foreach ($locales as $locale) {
                    $translationBatch[] = [
                        'translation_key_id' => $keyId,
                        'locale_id' => $locale->id,
                        'value' => "Translation {$index} in {$locale->code}",
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                // Non-uniform tag distribution
                // 20% get 1 tag, 30% get 2 tags, 10% get 3+ tags, 40% get no tags
                $rand = rand(1, 100);
                if ($rand <= 20) {
                    $tagCount = 1;
                } elseif ($rand <= 50) {
                    $tagCount = 2;
                } elseif ($rand <= 60) {
                    $tagCount = 3;
                } else {
                    $tagCount = 0;
                }
                
                if ($tagCount > 0) {
                    foreach ($tags->random(min($tagCount, $tags->count())) as $tag) {
                        $pivotBatch[] = [
                            'translation_key_id' => $keyId,
                            'tag_id' => $tag->id,
                        ];
                    }
                }
            }

            DB::table('translation_keys')->insert($keyBatch);
            DB::table('translations')->insert($translationBatch);
            
            if (!empty($pivotBatch)) {
                // Deduplicate pivot entries
                $uniquePivot = collect($pivotBatch)->unique(fn($item) => 
                    $item['translation_key_id'] . '-' . $item['tag_id']
                )->values()->toArray();
                
                DB::table('translation_key_tag')->insert($uniquePivot);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        
        $totalTranslations = $count * $locales->count();
        $this->info("✓ Generated {$count} keys × {$locales->count()} locales = {$totalTranslations} translations");
        
        return 0;
    }
}

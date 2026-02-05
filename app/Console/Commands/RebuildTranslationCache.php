<?php

namespace App\Console\Commands;

use App\Services\ExportService;
use Illuminate\Console\Command;

class RebuildTranslationCache extends Command
{
    protected $signature = 'translations:rebuild-cache {locale?}';
    protected $description = 'Rebuild translation cache for specified locale or all locales';

    public function __construct(
        private ExportService $exportService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $locale = $this->argument('locale');

        if ($locale) {
            $this->info("Rebuilding cache for locale: {$locale}");
            $this->exportService->rebuildCache($locale);
            $this->info("Cache rebuilt successfully for {$locale}");
        } else {
            $this->info("Rebuilding cache for all locales");
            $this->exportService->rebuildAllCaches();
            $this->info("Cache rebuilt successfully for all locales");
        }

        return self::SUCCESS;
    }
}

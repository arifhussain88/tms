<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    public function __construct(
        private ExportService $exportService
    ) {}

    public function export(Request $request, string $locale): JsonResponse
    {
        $data = $this->exportService->getTranslationsForLocale($locale);
        $etag = $this->exportService->getETag($locale);

        if ($request->header('If-None-Match') === $etag) {
            return response()->json(null, 304);
        }

        return response()
            ->json($data)
            ->header('ETag', $etag)
            ->header('Cache-Control', 'public, max-age=3600');
    }
}

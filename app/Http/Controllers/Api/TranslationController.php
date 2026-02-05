<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTranslationRequest;
use App\Http\Requests\UpdateTranslationRequest;
use App\Models\Locale;
use App\Models\Tag;
use App\Services\TranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TranslationController extends Controller
{
    public function __construct(
        private TranslationService $translationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $translations = $this->translationService->paginate(
            perPage: $request->input('per_page', 50),
            filters: $request->only(['locale', 'tag', 'key'])
        );

        return response()->json($translations);
    }

    public function store(StoreTranslationRequest $request): JsonResponse
    {
        // Convert locale_code to locale_id
        $locale = Locale::where('code', $request->input('locale_code'))->firstOrFail();
        
        $data = $request->validated();
        $data['locale_id'] = $locale->id;
        unset($data['locale_code']);

        if (isset($data['tags'])) {
            $data['tags'] = Tag::whereIn('name', $data['tags'])->pluck('id')->toArray();
        }

        $translation = $this->translationService->create($data);

        return response()->json([
            'id' => $translation->id,
            'key' => $translation->translationKey->key,
            'locale' => $translation->locale->code,
            'value' => $translation->value,
            'tags' => $translation->translationKey->tags->pluck('name'),
            'created_at' => $translation->created_at->toIso8601String(),
        ], 201);
    }

    public function show($id): JsonResponse
    {
        $translation = $this->translationService->findWithRelations((int) $id);

        return response()->json($translation);
    }

    public function update(UpdateTranslationRequest $request, $id): JsonResponse
    {
        $translation = $this->translationService->update((int) $id, $request->validated());

        return response()->json([
            'id' => $translation->id,
            'key' => $translation->translationKey->key,
            'locale' => $translation->locale->code,
            'value' => $translation->value,
            'tags' => $translation->translationKey->tags->pluck('name'),
            'updated_at' => $translation->updated_at->toIso8601String(),
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $this->translationService->delete((int) $id);

        return response()->json(null, 204);
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'min:2', function ($attribute, $value, $fail) use ($request) {
                if (empty($value) && empty($request->input('tags'))) {
                    $fail('The query field is required when no tags are provided.');
                }
            }],
            'locale' => 'nullable|string|exists:locales,code',
            'tags' => 'nullable|string',
            'search_in' => 'nullable|in:key,value,both',
            'limit' => 'nullable|integer|max:100',
        ]);

        // Convert locale code to ID
        $filters = [
            'search_in' => $validated['search_in'] ?? 'both',
            'limit' => $validated['limit'] ?? 50,
        ];

        if (!empty($validated['locale'])) {
            $locale = Locale::where('code', $validated['locale'])->first();
            $filters['locale'] = $locale?->id;
        }

        if (!empty($validated['tags'])) {
            $filters['tags'] = explode(',', $validated['tags']);
        }

        $results = $this->translationService->search($validated['q'] ?? '', $filters);

        return response()->json([
            'data' => $results->map(fn($t) => [
                'id' => $t->id,
                'key' => $t->translationKey->key,
                'locale' => $t->locale->code,
                'value' => $t->value,
                'tags' => $t->translationKey->tags->pluck('name'),
            ]),
            'meta' => [
                'total' => $results->count(),
                'limit' => $filters['limit'],
            ],
        ]);
    }
}

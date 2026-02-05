<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Locale::all());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:10|unique:locales',
            'name' => 'required|string|max:100',
            'is_active' => 'boolean',
        ]);

        $locale = Locale::create($validated);

        return response()->json($locale, 201);
    }

    public function show(Locale $locale): JsonResponse
    {
        return response()->json($locale);
    }

    public function update(Request $request, Locale $locale): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:100',
            'is_active' => 'sometimes|boolean',
        ]);

        $locale->update($validated);

        return response()->json($locale);
    }

    public function destroy(Locale $locale): JsonResponse
    {
        $locale->delete();

        return response()->json(null, 204);
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

use App\Models\Locale;
use App\Models\TranslationKey;
use Illuminate\Validation\Validator;

class StoreTranslationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'key' => 'required|string|max:255',
            'locale_code' => 'required|exists:locales,code',
            'value' => 'required|string|max:5000',
            'description' => 'nullable|string|max:500',
            'tags' => 'nullable|array',
            'tags.*' => 'string|exists:tags,name',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->has(['key', 'locale_code'])) {
                $locale = Locale::where('code', $this->locale_code)->first();
                
                if ($locale) {
                    $exists = TranslationKey::where('key', $this->key)
                        ->whereHas('translations', fn($q) => $q->where('locale_id', $locale->id))
                        ->exists();

                    if ($exists) {
                        $validator->errors()->add('key', 'Translation for this key and locale already exists.');
                    }
                }
            }
        });
    }
}

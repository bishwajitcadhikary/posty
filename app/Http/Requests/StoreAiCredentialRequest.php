<?php

namespace App\Http\Requests;

use App\Enums\AiProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAiCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', Rule::enum(AiProvider::class)],
            'label' => ['required', 'string', 'max:100'],
            'api_key' => ['required', 'string', 'min:8', 'max:255'],
            'default_text_model' => ['nullable', 'string', 'max:100'],
            'default_image_model' => ['nullable', 'string', 'max:100'],
        ];
    }
}

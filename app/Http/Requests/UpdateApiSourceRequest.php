<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateApiSourceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorization handled in controller
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:100'],
            'base_url' => ['sometimes', 'url', 'max:500'],
            'auth_type' => ['sometimes', 'in:none,bearer,api_key,oauth2'],
            'auth_credentials' => ['nullable', 'array'],
            'mapping_config' => ['nullable', 'array'],
            'mapping_config.*' => ['string'],
            'sync_frequency' => ['sometimes', 'in:manual,hourly,daily,weekly,custom'],
            'sync_cron' => ['nullable', 'string', 'max:100'],
            'sync_timezone' => ['nullable', 'timezone', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Handle a failed validation attempt.
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422)
        );
    }
}

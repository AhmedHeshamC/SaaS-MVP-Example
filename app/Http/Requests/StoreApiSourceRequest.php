<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreApiSourceRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
            'base_url' => [
                'required',
                'url',
                'max:500',
                function ($attribute, $value, $fail) {
                    // SSRF protection: validate URL doesn't point to private IPs
                    $parsed = parse_url($value);
                    if ($parsed === false || !isset($parsed['host'])) {
                        $fail('Invalid URL format.');
                        return;
                    }

                    $host = strtolower($parsed['host']);

                    // Block localhost variants
                    if (in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1', '0.0.0.0', '[::]'])) {
                        $fail('Access to localhost is not allowed.');
                        return;
                    }

                    // Block IPv6 addresses (contain colons)
                    if (str_contains($host, ':')) {
                        $fail('IPv6 addresses are not allowed.');
                        return;
                    }

                    // Block private IP ranges
                    if (preg_match('/^(10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.|192\.168\.|169\.254\.|127\.)/', $host)) {
                        $fail('Access to private IP addresses is not allowed.');
                        return;
                    }

                    // Block metadata endpoints
                    if (str_contains($host, '169.254.169.254') || str_contains($host, 'metadata.google.internal')) {
                        $fail('Access to metadata endpoints is blocked.');
                        return;
                    }

                    // Only allow HTTP/HTTPS
                    if (isset($parsed['scheme']) && !in_array($parsed['scheme'], ['http', 'https'])) {
                        $fail('Only HTTP and HTTPS schemes are allowed.');
                        return;
                    }

                    // Block non-standard ports
                    if (isset($parsed['port']) && !in_array($parsed['port'], [80, 443])) {
                        $fail('Non-standard ports are not allowed.');
                        return;
                    }

                    // Block credentials in URL
                    if (isset($parsed['user']) || isset($parsed['pass'])) {
                        $fail('Credentials in URL are not allowed.');
                        return;
                    }
                },
            ],
            'auth_type' => ['required', 'in:none,bearer,api_key,oauth2'],
            'auth_credentials' => ['nullable', 'array'],
            'auth_credentials.token' => ['required_if:auth_type,bearer,oauth2', 'string'],
            'auth_credentials.key_name' => ['required_if:auth_type,api_key', 'string'],
            'auth_credentials.key_value' => ['required_if:auth_type,api_key', 'string'],
            'auth_credentials.access_token' => ['required_if:auth_type,oauth2', 'string'],
            'mapping_config' => ['nullable', 'array'],
            'mapping_config.*' => ['string'],
            'sync_frequency' => ['required', 'in:manual,hourly,daily,weekly,custom'],
            'sync_cron' => ['nullable', 'string', 'max:100'],
            'sync_timezone' => ['nullable', 'timezone', 'max:50'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Get custom error messages.
     */
    public function messages(): array
    {
        return [
            'base_url.url' => 'The base URL must be a valid URL.',
            'auth_type.in' => 'Auth type must be one of: none, bearer, api_key, oauth2.',
            'sync_frequency.in' => 'Sync frequency must be one of: manual, hourly, daily, weekly, custom.',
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

<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('domain'))) {
            $this->merge([
                'domain' => rtrim(strtolower(trim($this->input('domain'))), '.'),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'domain' => [
                'required',
                'string',
                'max:255',
                'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $centralDomains = array_map(
                        static fn (mixed $domain): string => rtrim(strtolower(trim((string) $domain)), '.'),
                        (array) config('tenancy.central_domains', []),
                    );

                    if (in_array($value, array_filter($centralDomains), true)) {
                        $fail('The domain cannot match a central domain.');

                        return;
                    }

                    $allowedSuffix = config('tenancy.allowed_domain_suffix');
                    if (is_string($allowedSuffix)) {
                        $normalizedSuffix = strtolower(trim($allowedSuffix, " \t\n\r\0\x0B."));
                        if ($normalizedSuffix !== '' && ! str_ends_with($value, '.'.$normalizedSuffix)) {
                            $fail("The domain must end with .{$normalizedSuffix}.");
                        }
                    }
                },
            ],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'started_at' => ['required', 'date', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/'],
            'ended_at' => ['required', 'date', 'after:started_at', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/'],
            'user_id' => ['required', 'integer'],
            'external_subscription_id' => ['required', 'string', 'max:255'],
            'auto_renew' => ['required', 'boolean'],
            'branches_limit' => ['nullable', 'integer', 'min:1'],
            'has_ai_subscription' => ['nullable', 'boolean'],
            'ai_requests_limit' => ['nullable', 'integer', 'min:0'],
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json([
            'error_code' => 'PROVISIONING_FAILED',
            'message' => 'The tenant provisioning request is invalid.',
            'errors' => $validator->errors(),
        ], 422));
    }
}

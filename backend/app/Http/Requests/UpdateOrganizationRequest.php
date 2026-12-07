<?php

namespace App\Http\Requests;

use App\Rules\ValidDocument;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('document') && is_string($this->document)) {
            $digits = preg_replace('/\D/', '', $this->document);
            $merge['document'] = $digits !== '' ? $digits : null;
        }

        if ($this->has('slug') && is_string($this->slug)) {
            $merge['slug'] = Str::slug($this->slug);
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $routeOrg = $this->route('organization');
        $organizationId = $routeOrg !== null
            ? (int) $routeOrg
            : (int) app(TenantContext::class)->organization()->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('organizations', 'slug')->ignore($organizationId),
            ],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'document' => [
                'nullable',
                'string',
                'max:20',
                new ValidDocument(),
                Rule::unique('organizations', 'document')->ignore($organizationId),
            ],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'O nome da organização é obrigatório.',
            'slug.required' => 'O identificador (slug) da organização é obrigatório.',
            'slug.alpha_dash' => 'O identificador deve conter apenas letras, números, hífens e sublinhados.',
            'slug.unique' => 'Este identificador já está em uso por outra organização.',
            'document.unique' => 'Este documento (CPF/CNPJ) já está cadastrado em outra organização.',
            'email.email' => 'Informe um endereço de e-mail válido.',
        ];
    }
}

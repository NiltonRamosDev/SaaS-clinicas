<?php

namespace App\Http\Requests;

use App\Rules\ValidDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_super_admin;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->document)) {
            $digits = preg_replace('/\D/', '', $this->document);
            $merge['document'] = $digits !== '' ? $digits : null;
        }

        if (is_string($this->slug) && trim($this->slug) !== '') {
            $merge['slug'] = Str::slug($this->slug);
        } elseif (is_string($this->name) && trim($this->name) !== '') {
            $merge['slug'] = Str::slug($this->name);
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('organizations', 'slug')],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'document' => ['nullable', 'string', 'max:20', new ValidDocument(), Rule::unique('organizations', 'document')],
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

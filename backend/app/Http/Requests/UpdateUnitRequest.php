<?php

namespace App\Http\Requests;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code') && is_string($this->code)) {
            $code = strtoupper(trim($this->code));
            $this->merge(['code' => $code !== '' ? $code : null]);
        }
    }

    public function rules(): array
    {
        $organizationId = app(TenantContext::class)->organization()->id;
        $unitId = $this->route('unit');

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('units', 'code')
                    ->where('organization_id', $organizationId)
                    ->ignore($unitId),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => [
                'integer',
                Rule::exists('users', 'id')->where('organization_id', $organizationId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'O nome da unidade é obrigatório.',
            'code.unique' => 'Este código de unidade já está cadastrado nesta organização.',
            'email.email' => 'Informe um endereço de e-mail válido.',
            'user_ids.*.exists' => 'Um ou mais usuários selecionados não pertencem a esta organização.',
        ];
    }
}

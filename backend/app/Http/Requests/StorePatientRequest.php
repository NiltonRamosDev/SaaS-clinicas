<?php

namespace App\Http\Requests;

use App\Rules\ValidCpf;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->cpf)) {
            $this->merge([
                'cpf' => preg_replace('/\D/', '', $this->cpf),
            ]);
        }
    }

    public function rules(): array
    {
        $organizationId = app(TenantContext::class)->organization()->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'social_name' => ['nullable', 'string', 'max:255'],
            'cpf' => [
                'required',
                'string',
                'size:11',
                new ValidCpf(),
                Rule::unique('patients', 'cpf')
                    ->where('organization_id', $organizationId),
            ],
            'birth_date' => [
                'nullable',
                'date',
                'before_or_equal:today',
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'accepts_notifications' => ['nullable', 'boolean'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'O nome do paciente é obrigatório.',
            'cpf.required' => 'O CPF do paciente é obrigatório.',
            'cpf.size' => 'O CPF deve conter exatamente 11 dígitos.',
            'cpf.unique' => 'Este CPF já está cadastrado nesta organização.',
            'birth_date.before_or_equal' => 'A data de nascimento não pode ser futura.',
            'email.email' => 'Informe um endereço de e-mail válido.',
        ];
    }
}

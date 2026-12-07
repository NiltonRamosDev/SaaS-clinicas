<?php

namespace App\Http\Requests;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $organizationId = app(TenantContext::class)->organization()->id;
        $userId = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('status', 'active'),
            ],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => [
                'integer',
                Rule::exists('units', 'id')->where('organization_id', $organizationId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'O nome do usuário é obrigatório.',
            'email.required' => 'O e-mail do usuário é obrigatório.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Este e-mail já está em uso.',
            'password.min' => 'A senha deve ter ao menos 8 caracteres.',
            'password.confirmed' => 'A confirmação de senha não confere.',
            'role_id.required' => 'Selecione um perfil de acesso.',
            'role_id.exists' => 'O perfil selecionado é inválido ou não pertence a esta organização.',
            'unit_ids.*.exists' => 'Uma ou mais unidades selecionadas não pertencem a esta organização.',
        ];
    }
}

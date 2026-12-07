<?php

namespace App\Http\Requests;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('slug') && is_string($this->slug) && trim($this->slug) !== '') {
            $this->merge([
                'slug' => Str::slug($this->slug),
            ]);
        }
    }

    public function rules(): array
    {
        $organizationId = app(TenantContext::class)->organization()->id;
        $roleId = $this->route('role');

        return [
            'name' => ['required', 'string', 'max:100'],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:60',
                'alpha_dash',
                Rule::unique('roles', 'slug')
                    ->where('organization_id', $organizationId)
                    ->ignore($roleId),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
            'permission_ids' => ['required', 'array', 'min:1'],
            'permission_ids.*' => ['integer', Rule::exists('permissions', 'id')],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'O nome do perfil é obrigatório.',
            'slug.unique' => 'Já existe um perfil com este identificador nesta organização.',
            'permission_ids.required' => 'Selecione ao menos uma permissão para o perfil.',
            'permission_ids.min' => 'Selecione ao menos uma permissão para o perfil.',
        ];
    }
}

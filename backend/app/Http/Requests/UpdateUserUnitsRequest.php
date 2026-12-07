<?php

namespace App\Http\Requests;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserUnitsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $organizationId = app(TenantContext::class)->organization()->id;

        return [
            'unit_ids' => ['present', 'array'],
            'unit_ids.*' => [
                'integer',
                Rule::exists('units', 'id')->where('organization_id', $organizationId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'unit_ids.present' => 'Informe a lista de unidades do usuário.',
            'unit_ids.*.exists' => 'Uma ou mais unidades selecionadas não pertencem a esta organização.',
        ];
    }
}

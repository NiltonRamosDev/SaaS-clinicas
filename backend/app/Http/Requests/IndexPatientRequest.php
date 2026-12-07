<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->q)) {
            $this->merge([
                'q' => trim($this->q),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'q.max' => 'A pesquisa deve ter no máximo 100 caracteres.',
            'page.min' => 'A página deve ser maior que zero.',
            'per_page.min' => 'A quantidade por página deve ser maior que zero.',
            'per_page.max' => 'O limite máximo é de 100 pacientes por página.',
        ];
    }
}

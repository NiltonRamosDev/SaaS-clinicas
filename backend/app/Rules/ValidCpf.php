<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidCpf implements ValidationRule
{
    public function validate(
        string $attribute,
        mixed $value,
        Closure $fail
    ): void {
        if ($value === null || $value === '') {
            return;
        }

        if (!is_string($value) && !is_numeric($value)) {
            $fail('O CPF informado é inválido.');
            return;
        }

        $cpf = preg_replace('/\D/', '', (string) $value);

        if (strlen($cpf) !== 11) {
            $fail('O CPF deve conter 11 dígitos.');
            return;
        }

        // Rejeita sequências repetidas, como 11111111111
        if (preg_match('/^(\d)\1{10}$/', $cpf)) {
            $fail('O CPF informado é inválido.');
            return;
        }

        // Calcula o primeiro dígito verificador
        $sum = 0;

        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $cpf[$i] * (10 - $i);
        }

        $remainder = ($sum * 10) % 11;
        $firstDigit = $remainder === 10 ? 0 : $remainder;

        if ($firstDigit !== (int) $cpf[9]) {
            $fail('O CPF informado é inválido.');
            return;
        }

        // Calcula o segundo dígito verificador
        $sum = 0;

        for ($i = 0; $i < 10; $i++) {
            $sum += (int) $cpf[$i] * (11 - $i);
        }

        $remainder = ($sum * 10) % 11;
        $secondDigit = $remainder === 10 ? 0 : $remainder;

        if ($secondDigit !== (int) $cpf[10]) {
            $fail('O CPF informado é inválido.');
        }
    }
}
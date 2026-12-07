<?php

namespace Tests\Unit;

use App\Rules\ValidCpf;
use App\Rules\ValidDocument;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ValidCpfAndDocumentTest extends TestCase
{
    public function test_valid_cpf_rule_accepts_valid_and_rejects_invalid_cpfs(): void
    {
        $validFormatted = Validator::make(
            ['cpf' => '529.982.247-25'],
            ['cpf' => [new ValidCpf()]]
        );
        $this->assertFalse($validFormatted->fails());

        $validDigits = Validator::make(
            ['cpf' => '52998224725'],
            ['cpf' => [new ValidCpf()]]
        );
        $this->assertFalse($validDigits->fails());

        $repeated = Validator::make(
            ['cpf' => '111.111.111-11'],
            ['cpf' => [new ValidCpf()]]
        );
        $this->assertTrue($repeated->fails());

        $invalidDigit = Validator::make(
            ['cpf' => '52998224720'],
            ['cpf' => [new ValidCpf()]]
        );
        $this->assertTrue($invalidDigit->fails());
    }

    public function test_valid_document_rule_accepts_valid_cpf_and_cnpj_and_rejects_invalid(): void
    {
        $validCpf = Validator::make(
            ['document' => '52998224725'],
            ['document' => [new ValidDocument()]]
        );
        $this->assertFalse($validCpf->fails());

        $validCnpj = Validator::make(
            ['document' => '11.222.333/0001-81'],
            ['document' => [new ValidDocument()]]
        );
        $this->assertFalse($validCnpj->fails());

        $invalidCnpj = Validator::make(
            ['document' => '11.222.333/0001-80'],
            ['document' => [new ValidDocument()]]
        );
        $this->assertTrue($invalidCnpj->fails());

        $invalidLength = Validator::make(
            ['document' => '123456'],
            ['document' => [new ValidDocument()]]
        );
        $this->assertTrue($invalidLength->fails());
    }
}

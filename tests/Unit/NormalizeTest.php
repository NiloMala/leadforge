<?php

namespace Tests\Unit;

use App\Support\Normalize;
use PHPUnit\Framework\TestCase;

class NormalizeTest extends TestCase
{
    public function test_domain_is_normalized(): void
    {
        $this->assertSame('exemplo.com.br', Normalize::domain('https://www.Exemplo.com.br/contato?x=1'));
        $this->assertSame('exemplo.com.br', Normalize::domain('exemplo.com.br'));
        $this->assertNull(Normalize::domain('  '));
        $this->assertNull(Normalize::domain(null));
    }

    public function test_phone_keeps_digits_and_drops_country_code(): void
    {
        $this->assertSame('11999990000', Normalize::phone('+55 (11) 99999-0000'));
        $this->assertSame('1133334444', Normalize::phone('(11) 3333-4444'));
        $this->assertNull(Normalize::phone('sem telefone'));
    }

    public function test_cnpj_requires_14_digits(): void
    {
        $this->assertSame('11222333000181', Normalize::cnpj('11.222.333/0001-81'));
        $this->assertNull(Normalize::cnpj('123'));
    }

    public function test_text_removes_accents_and_punctuation(): void
    {
        $this->assertSame('barbearia sao jose', Normalize::text('Barbearia São José!'));
    }
}

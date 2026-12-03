<?php

namespace Tests\Unit;

use App\Jobs\SendOrderNotification;
use App\Rules\EcuadorianId;
use App\Sri\AccessKey;
use PHPUnit\Framework\TestCase;

class SriTest extends TestCase
{
    public function test_check_digit_matches_the_examples_of_the_sri(): void
    {
        $this->assertSame(6, AccessKey::checkDigit('41261533')); // ejemplo de la ficha tecnica, seccion 5.2
        $key = '0503201201176001321000110010030009900641234567814'; // factura de ejemplo, anexo 14
        $this->assertSame((int) $key[48], AccessKey::checkDigit(substr($key, 0, 48)));
    }

    public function test_cedula_check_digit(): void
    {
        $this->assertTrue(EcuadorianId::isCedula('1710034065'));
        $this->assertFalse(EcuadorianId::isCedula('1710034066'));
        $this->assertFalse(EcuadorianId::isCedula('9910034065'));
        $this->assertFalse(EcuadorianId::isCedula('171003406'));
    }

    public function test_phones_are_normalized_for_whatsapp(): void
    {
        $this->assertSame('593991112222', SendOrderNotification::internationalPhone('099 111 2222'));
        $this->assertSame('593991112222', SendOrderNotification::internationalPhone('+593 99 111 2222'));
        $this->assertNull(SendOrderNotification::internationalPhone('022345678'));
        $this->assertNull(SendOrderNotification::internationalPhone(null));
    }
}

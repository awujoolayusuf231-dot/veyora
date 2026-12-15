<?php

namespace Tests\\Unit;

use App\\Services\\WaybillNumber;
use PHPUnit\\Framework\\TestCase;

class WaybillNumberTest extends TestCase
{
    public function test_it_generates_a_veyora_owned_waybill_reference(): void
    {
        $number = (new WaybillNumber())->generate();

        $this->assertMatchesRegularExpression('/^VEY-WB-\\d{6}-[A-Z0-9]{8}$/', $number);
    }
}

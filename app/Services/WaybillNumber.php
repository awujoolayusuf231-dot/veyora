<?php

namespace App\\Services;

use Illuminate\\Support\\Str;

class WaybillNumber
{
    public function generate(): string
    {
        return 'VEY-WB-'.now()->format('ymd').'-'.strtoupper(Str::random(8));
    }
}

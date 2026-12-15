<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('about:marketplace', function () {
    $this->comment('Ecommerce Platform application console is ready.');
})->purpose('Display marketplace application status');

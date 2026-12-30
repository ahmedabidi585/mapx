<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'platform' => 'MAP X',
    'api' => '/api/v1',
    'status' => 'ok',
]));

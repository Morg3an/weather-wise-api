<?php

use Illuminate\Support\Facades\Route;

// No `web` middleware: this page needs no session or cookies.
Route::get('/', fn () => [
    'name' => 'WeatherWise API',
    'endpoints' => ['/api/weather/current', '/api/weather/forecast'],
    'docs' => 'https://github.com/Morg3an/weather-wise-api',
])->withoutMiddleware('web');

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\OpenWeatherService;
use App\Http\Resources\CurrentWeatherResource;
use App\Http\Resources\ForecastResource;
use Illuminate\Http\Request;

class WeatherController extends Controller
{
    public function __construct(private OpenWeatherService $owm) {}

    public function current(Request $r)
    {
        return new CurrentWeatherResource($this->owm->current($r->query('city', 'Nairobi')));
    }

    public function forecast(Request $r)
    {
        return new ForecastResource($this->owm->forecast($r->query('city', 'Nairobi')));
    }
}
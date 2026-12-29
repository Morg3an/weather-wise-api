<?php

namespace App\Http\Controllers;

use App\Http\Requests\WeatherRequest;
use App\Http\Resources\CurrentWeatherResource;
use App\Http\Resources\ForecastResource;
use App\Services\OpenWeatherService;

class WeatherController extends Controller
{
    public function __construct(private OpenWeatherService $owm) {}

    public function current(WeatherRequest $r)
    {
        return new CurrentWeatherResource($this->owm->current($this->place($r)));
    }

    public function forecast(WeatherRequest $r)
    {
        return new ForecastResource($this->owm->forecast($this->place($r)));
    }

    private function place(WeatherRequest $r): array
    {
        $input = $r->validated();

        return isset($input['lat'])
            ? $this->owm->placeByCoordinates((float) $input['lat'], (float) $input['lon'])
            : $this->owm->placeByCity($input['city']);
    }
}

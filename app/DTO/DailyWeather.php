<?php

namespace App\DTO;

/** One forecast day. The API returns these properties as they are named here. */
class DailyWeather
{
    public function __construct(
        public ?int    $timestamp,
        public ?float  $temp,
        public ?float  $tempMin,
        public ?float  $tempMax,
        public ?float  $feelsLike,
        public ?int    $humidity,
        public ?int    $pressure,
        public ?float  $windSpeed,   // km/h
        public ?int    $windDeg,
        public ?string $summary,
        public ?string $icon,
    ) {}
}

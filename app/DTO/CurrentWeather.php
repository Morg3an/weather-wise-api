<?php

namespace App\DTO;

class CurrentWeather
{
    public function __construct(
        public ?string $city,
        public ?int    $timezoneOffset,
        public ?int    $timestamp,
        public ?float  $temp,
        public ?float  $feelsLike,
        public ?int    $humidity,
        public ?int    $pressure,
        public ?float  $windSpeed,   // km/h
        public ?int    $windDeg,
        public ?string $summary,
        public ?string $icon,
    ) {}
}

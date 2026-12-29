<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class CurrentWeatherResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'city'           => $this->city,
            'timezoneOffset' => $this->timezoneOffset,
            'slice'          => [
                'timestamp' => $this->timestamp,
                'temp'      => $this->temp,
                'feelsLike' => $this->feelsLike,
                'humidity'  => $this->humidity,
                'pressure'  => $this->pressure,
                'windSpeed' => $this->windSpeed,
                'windDeg'   => $this->windDeg,
                'summary'   => $this->summary,
                'icon'      => $this->icon,
            ],
        ];
    }
}

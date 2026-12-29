<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ForecastResource extends JsonResource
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
            'city'           => $this->resource['city'],
            'timezoneOffset' => $this->resource['timezoneOffset'],
            'slices'         => $this->resource['days'],
        ];
    }
}

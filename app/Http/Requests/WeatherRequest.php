<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Accepts either `city`, or both `lat` and `lon`. */
class WeatherRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'city' => ['nullable', 'required_without_all:lat,lon', 'prohibits:lat,lon', 'string', 'max:100'],
            'lat'  => ['nullable', 'required_with:lon', 'numeric', 'between:-90,90'],
            'lon'  => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ];
    }
}

# WeatherWise API

A small Laravel API that returns current weather and a five-day forecast from
[OpenWeather](https://openweathermap.org/api/one-call-3) as clean JSON. It is
the backend of [weather-wise](https://github.com/Morg3an/weather-wise), and it
keeps the OpenWeather key out of the browser.

## Setup

You need PHP 8.3 or newer, [Composer](https://getcomposer.org) and an
OpenWeather key with the One Call subscription. A new key can take a few hours to
work. There is no database to set up.

```bash
git clone https://github.com/Morg3an/weather-wise-api.git
cd weather-wise-api
composer install
cp .env.example .env
php artisan key:generate
```

Put your key in `.env`:

```env
OPENWEATHER_API_KEY=your_key
```

Start the server and try it:

```bash
php artisan serve
curl "http://localhost:8000/api/weather/current?city=London"
```

| Setting | Meaning | Value in `.env.example` |
|---|---|---|
| `OPENWEATHER_API_KEY` | Your OpenWeather key | empty |
| `OPENWEATHER_TTL` | Minutes to keep weather and city lookups | `10` |
| `FRONTEND_URL` | The only website that may call the API from a browser | `http://localhost:9002` |
| `CACHE_STORE` | Where lookups and rate limits are kept | `file` |

## Endpoints

Both accept either `city` (up to 100 characters), or both `lat` and `lon`.

### `GET /api/weather/current?city=London`

```json
{
  "data": {
    "city": "London",
    "timezoneOffset": 0,
    "slice": {
      "timestamp": 1798523643,
      "temp": 22.4,
      "feelsLike": 22.0,
      "humidity": 63,
      "pressure": 1015,
      "windSpeed": 18.7,
      "windDeg": 90,
      "summary": "Moderate rain",
      "icon": "10d"
    }
  }
}
```

### `GET /api/weather/forecast?lat=51.51&lon=-0.13`

`slices` holds five days, starting today. One is shown here.

```json
{
  "data": {
    "city": "London",
    "timezoneOffset": 0,
    "slices": [
      {
        "timestamp": 1798523643,
        "temp": 24.5,
        "tempMin": 14.0,
        "tempMax": 26.0,
        "feelsLike": 24.0,
        "humidity": 60,
        "pressure": 1015,
        "windSpeed": 18.0,
        "windDeg": 90,
        "summary": "Moderate rain",
        "icon": "10d"
      }
    ]
  }
}
```

Temperatures are in °C, wind is in km/h, pressure is in hPa, and
`timezoneOffset` is in seconds from UTC. A value OpenWeather did not send is
`null`.

### Errors

Every error has a `message`. A 422 also has `errors`, listed by field.

| Status | Meaning |
|---|---|
| 404 | City not found |
| 422 | Missing or invalid `city`, `lat` or `lon` |
| 429 | More than 30 requests in a minute, or 300 in a day |
| 502 | OpenWeather returned an error or unusable data |
| 503 | OpenWeather could not be reached, or no key is set |

## Security

- The OpenWeather key stays on the server. Tests check that it does not appear
  in responses or logs when OpenWeather fails.
- Input is checked before anything is sent to OpenWeather.
- Each IP address gets 30 requests a minute and 300 a day across both endpoints.
  An IPv6 `/64` block, the usual size for one home, counts as one address.
- Browsers may call the API only from `FRONTEND_URL`, and only with `GET`.
- Coordinates are rounded to two decimals (about 1 km) before they are sent to
  OpenWeather.
- Requests to OpenWeather stop after 5 seconds, connecting included.

## Tests

```bash
php artisan test
```

The tests use fake OpenWeather responses, so they need no key and no network.
GitHub Actions runs them on PHP 8.3 and 8.4, with `composer audit` and a code
style check.

## Going live

- The `Dockerfile` runs the app with Apache on port 10000, or on `PORT` if it is
  set. It turns debug mode off, logs to `stderr` and contains no keys.
- Without Docker, set `APP_ENV=production` and `APP_DEBUG=false`. Debug mode
  shows server details to visitors.
- Set `APP_KEY` (from `php artisan key:generate --show`), `OPENWEATHER_API_KEY` and
  `FRONTEND_URL` in the host's settings, never in the repo.
- The rate limits are set up for Render, which puts Cloudflare and its own network
  in front of the app. On another host, change `trustProxies` in `bootstrap/app.php`
  and the visitor's address in `app/Providers/AppServiceProvider.php`. Otherwise
  visitors may share one limit, or get around it. Do not trust `*`.
- Use `/up` as the host's health check. It shows only that the app runs, so
  also monitor `/api/weather/current?city=London`. Check it every 10 minutes or
  less often, because checks count towards the 300 a day.
- Set the daily call limit in your OpenWeather account to 1,000. The first 1,000
  calls a day are free, but the default limit is 2,000. The rate limits here are
  per visitor and do not cap total use.

## Roadmap

- TODO: AI activity suggestions (planned in 2025, never finished, removed in the 2026 audit).

## License

[MIT](LICENSE)

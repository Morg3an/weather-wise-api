# Audit, December 2026

WeatherWise checks and displays the current weather and a five-day forecast, using
data from OpenWeather. I first built it in May 2025. This repo is its API, and the
website is [weather-wise](https://github.com/Morg3an/weather-wise).

I came back to it because it was incomplete, and that had been bugging me for a
long while. What surprised me most was that the repo still existed.

I had also planned AI activity suggestions based on the weather. I have archived
that idea, so the project can stand on its own as an app and an API. The work went
into correct data, rate limits and security instead.

Each entry says what was wrong, what it caused, how it was fixed, and which test
or check covers it. Test names refer to files in `tests/Feature`.

| # | Severity | Finding |
|---|---|---|
| 1 | Critical | Credentials committed to a public repo |
| 2 | Critical | The provider key was written to logs and could reach visitors |
| 3 | High | Packages with 140 known security advisories |
| 4 | High | The forecast returned wrong temperatures |
| 5 | High | No limit on requests |
| 6 | High | A visitor's location was ignored |
| 7 | High | A fresh copy did not run |
| 8 | Medium | Input was not checked |
| 9 | Medium | Any website could call the API |
| 10 | Medium | Missing readings were shown as real ones |
| 11 | Medium | Unusual provider responses crashed or were cached |
| 12 | Medium | Slow provider calls could hold up the server |
| 13 | Medium | Tests did not run on `main` and covered no weather code |
| 14 | Medium | The cache made more OpenWeather calls than needed |
| 15 | Low | Unused code, packages and stock files |

## Critical

### 1. Credentials committed to a public repo

- **Wrong:** commit `ff5853e5` put real values for `OPENWEATHER_KEY` and
  `DB_PASSWORD` in `.env.example`. Commits `99de0509` and `d6e328e4` removed them
  from the file, but not from the git history.
- **Impact:** anyone could copy them from the history.
- **Fix:** both credentials are revoked. `.env.example` now has an empty key.
  `.env` files and `auth.json` stay out of git and the Docker image.
- **Checked by:** a search of the current files and the full history. No test
  covers this.

### 2. The provider key was written to logs and could reach visitors

- **Wrong:** every new OpenWeather call logged its full URL, which contains the
  key. Errors returned the raw exception text, and a connection error's text can
  include that URL.
- **Impact:** a visitor could have seen the key during an outage, and anyone with
  access to the logs could read it.
- **Fix:** visitors get a fixed message for each type of failure. Logs hold only
  the endpoint, the status and the type of error. (`05ce747a`)
- **Proved by:** `WeatherErrorsTest`:
  `test_connection_error_does_not_expose_the_key`,
  `test_geocoder_401_does_not_expose_the_key`,
  `test_one_call_401_does_not_expose_the_key`,
  `test_successful_request_does_not_log_the_key_or_location`.

## High

### 3. Packages with 140 known security advisories

- **Wrong:** `composer audit` listed 140 advisories in 21 packages, one of them
  critical. The locked packages also did not install on PHP 8.5.
- **Impact:** a live server would have run code with published security holes.
- **Fix:** updated the locked packages within their existing version ranges.
  (`ced8bc41`)
- **Checked by:** `composer audit`, which now reports none. GitHub Actions runs
  it on every push to `main` and every pull request.

### 4. The forecast returned wrong temperatures

- **Wrong:** daily temperatures arrive as a group (day, min, max), but the code
  read the group as one number. The forecast also had 8 days instead of 5, no
  city name, and no minimum or maximum. Wind and pressure were always empty on
  both endpoints.
- **Impact:** every forecast day showed 1 °C, whatever the weather.
- **Fix:** daily weather has its own mapping and class. Wind is converted from
  m/s to km/h. (`7dd078df`)
- **Proved by:** `WeatherDataTest`: `test_forecast_is_five_flat_days_starting_today`,
  `test_current_weather_matches_the_contract`.

### 5. No limit on requests

- **Wrong:** a visitor could send any number of requests, and each new location
  uses up some of the daily OpenWeather quota. A first fix of 30 requests a
  minute was not enough: in a test with fake responses, one address made 1,000
  weather calls in 34 minutes.
- **Impact:** one visitor could use up the daily quota, and then weather fails
  for everyone.
- **Fix:** each IP address gets 30 requests a minute (`6484ab63`) and 300 a day
  (`39dcb6ad`) across both endpoints. An IPv6 `/64` block counts as one address,
  because one home connection can use all of it. The live server logs showed that
  requests arrive through Cloudflare and Render, so the visitor's address is now
  read from the entry before Cloudflare's. Until then, visitors could share a limit.
- **Proved by:** `RateLimitTest`: `test_31st_request_in_a_minute_is_a_429`, which
  also sends a forged `X-Forwarded-For` header,
  `test_301st_request_in_a_day_is_a_429`,
  `test_one_ipv6_network_is_one_visitor`,
  `test_visitors_behind_render_are_counted_separately` and
  `test_made_up_address_does_not_get_around_the_limit_on_render`.

### 6. A visitor's location was ignored

- **Wrong:** the API did not read `lat` and `lon`. Without a city it returned
  Nairobi. A place with a latitude or longitude of exactly 0 counted as not found.
- **Impact:** "use my location" showed Nairobi's weather to everyone.
- **Fix:** both endpoints accept coordinates and look up the place name. If that
  lookup fails, the weather is still returned. Coordinates are rounded to two
  decimals, about 1 km, before they leave the API. (`0723b07f`, `bb172bc1`)
- **Proved by:** `WeatherLocationTest`: `test_london_coordinates_return_london`,
  `test_zero_coordinates_are_valid`,
  `test_city_on_the_equator_and_prime_meridian_is_found`,
  `test_failed_name_lookup_still_returns_weather`.

### 7. A fresh copy did not run

- **Wrong:** the cache used a database that the setup steps never created, and
  `.env.example` did not list the OpenWeather settings.
- **Impact:** anyone who followed the README got an error on every weather
  request.
- **Fix:** the cache uses files, `.env.example` lists every setting the app needs,
  and the README was rewritten. (`f0495c64`, `84d2db5b`)
- **Checked by:** following the README on a fresh copy with a placeholder key.
  `HomeTest` covers the home page and the health check.

## Medium

### 8. Input was not checked

- **Wrong:** any `city` value was accepted, including lists and text of 10,000
  characters.
- **Impact:** `city[]=x` caused an internal error, and unchecked text was sent to
  OpenWeather.
- **Fix:** a request needs a city of up to 100 characters, or both coordinates in
  range. Anything else is a 422, and nothing is sent. (`bb172bc1`)
- **Proved by:** `WeatherValidationTest`:
  `test_invalid_input_is_a_422_and_never_reaches_the_provider` (13 cases),
  `test_input_at_the_limits_is_accepted`.

### 9. Any website could call the API

- **Wrong:** the framework's default CORS setting lets every website read the
  responses in a visitor's browser.
- **Impact:** another site could have used this API, and its quota, as its own.
- **Fix:** browsers allow only `FRONTEND_URL`, and only `GET`. If the setting is
  empty, no website is allowed. (`e5916d04`)
- **Proved by:** `CorsTest`: `test_only_the_frontend_is_allowed`,
  `test_preflight_allows_only_get`, `test_origins_come_only_from_frontend_url`.

### 10. Missing readings were shown as real ones

- **Wrong:** a value that OpenWeather did not send became `0`.
- **Impact:** a missing temperature looked like a real 0 °C.
- **Fix:** missing values are `null`. (`7dd078df`)
- **Proved by:** `WeatherDataTest`: `test_missing_current_values_are_null`,
  `test_missing_daily_values_are_null`.

### 11. Unusual provider responses crashed or were cached

- **Wrong:** during the rewrite, testing with broken responses showed that text in
  place of a number caused a 500, and that the bad answer stayed in the cache.
- **Impact:** one bad response could break a city until its cache entry ended.
- **Fix:** responses are checked before they are stored. An unusable one is a 502,
  and the next request tries again. (`6ea32703`, `31c8bf7c`)
- **Proved by:** `WeatherErrorsTest`:
  `test_wrong_data_type_is_an_upstream_error_and_is_not_cached`,
  `test_wrong_data_type_in_a_city_lookup_is_an_upstream_error`,
  `test_malformed_forecast_day_is_an_upstream_error`,
  `test_body_that_is_not_json_is_an_upstream_error`.

### 12. Slow provider calls could hold up the server

- **Wrong:** each OpenWeather call could take 10 seconds, and one request can make
  two calls.
- **Impact:** during a provider slowdown, waiting requests could use up the
  server's workers. This comes from reading the code. It was not load tested.
- **Fix:** a call stops after 5 seconds in total. (`6ea32703`) A first version
  also stopped after 2 seconds connecting. Normal connections sometimes take
  longer than that, so visitors got a 503, and that limit was removed.
- **Proved by:** `WeatherErrorsTest`: `test_slow_provider_is_given_up_on_quickly`,
  which checks the limit and that connecting is not cut off sooner.

### 13. Tests did not run on `main` and covered no weather code

- **Wrong:** GitHub Actions watched a branch called `master`, and the only tests
  were the framework's two examples. Other stock workflows had write access to
  the repo.
- **Impact:** a broken change could be pushed without any warning.
- **Fix:** tests run on every push to `main` and every pull request, on PHP 8.3
  and 8.4, with a package audit and a style check. The stock workflows are gone.
  (`98f4e88e`, `6a3197a6`)
- **Checked by:** the workflow runs on GitHub. The suite now has 65 tests, and
  none of them uses the network.

### 14. The cache made more OpenWeather calls than needed

- **Wrong:** the two endpoints cached the same weather separately, and "London"
  and "london" were looked up separately. Unknown cities were not remembered.
  Later testing showed that a blank `OPENWEATHER_TTL` turned the cache off.
- **Impact:** more of the quota used, and slower answers.
- **Fix:** both endpoints share one stored answer, city names are normalised, and
  unknown cities are remembered for 60 seconds. A blank setting means 10 minutes.
  (`7dd078df`, `871bee18`, `be7a3a28`)
- **Proved by:** `WeatherDataTest`: `test_both_endpoints_share_one_weather_request`.
  `CityCacheTest`: `test_spellings_of_one_city_share_one_lookup`,
  `test_unknown_city_is_remembered_for_60_seconds`,
  `test_blank_cache_time_does_not_turn_the_cache_off`.

## Low

### 15. Unused code, packages and stock files

- **Wrong:** the repo held an unused forecast class, two development packages
  nobody used, and the framework's own changelog and welcome page. It also held
  its starter files for users, a database, email and background jobs, and an
  address under `/storage` for reading and uploading files. That address refused
  every request without a signed link.
- **Impact:** more to read and keep updated.
- **Fix:** removed them, and turned the `/storage` address off. (`baa3851b`,
  `aa312594`, `c875a04b`, `6803ba34`, and later commits)
- **Checked by:** the full test suite and `composer audit` after the removal.

## Known limits

- **Old credentials are still in the git history.** They are revoked, so the
  history was not rewritten.
- **Finding the visitor's address depends on the host.** The rate limits expect
  Render with Cloudflare in front. Another host needs its own setting.
- **The rate limits are per address.** Someone with several addresses can still
  use up the daily quota. The limits can also let a few extra requests through
  when many arrive at the same moment.
- **Rate limits and the cache are kept in local files.** They are lost if the
  host replaces the container, and two servers would not share them. Expired
  files are not cleaned up on their own.
- **Failed OpenWeather calls are not remembered.** During an outage, every
  request tries again.
- **Two first requests for one place, at the same moment, each call OpenWeather.**
  The website asks for the current weather first and then the forecast, so one
  visit does not cause this.
- **The forecast has fewer than five days if OpenWeather sends fewer.**
- **GitHub Actions does not build the Docker image.** It was built and run by
  hand.
- **One Call API 3.0 will be retired.** [OpenWeather's guide](https://openweathermap.org/guide)
  recommends 4.0 for new projects. Version 3.0 still works.
- **The tests use fake responses.** They do not notice if OpenWeather changes its
  API.

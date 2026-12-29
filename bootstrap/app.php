<?php

use App\Exceptions\CityNotFoundException;
use App\Exceptions\WeatherUnavailableException;
use App\Exceptions\WeatherUpstreamException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Render's own hops: the container itself and Render's private network.
        $middleware->trustProxies(at: ['::1', '10.0.0.0/8'], headers: Request::HEADER_X_FORWARDED_FOR);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // OpenWeatherService already logs these, without the URL or the key.
        $exceptions->dontReport([
            CityNotFoundException::class,
            WeatherUpstreamException::class,
            WeatherUnavailableException::class,
        ]);

        $exceptions->render(fn (CityNotFoundException $e) => response()->json(['message' => 'City not found.'], 404));
        $exceptions->render(fn (WeatherUpstreamException $e) => response()->json(['message' => 'Weather provider returned an error.'], 502));
        $exceptions->render(fn (WeatherUnavailableException $e) => response()->json(['message' => 'Weather service is unavailable.'], 503));
    })->create();

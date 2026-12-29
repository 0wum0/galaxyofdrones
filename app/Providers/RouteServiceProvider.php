<?php

namespace App\Providers;

use App\Http\Controllers\Web\TileController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->as('api_')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            Route::get('tile/{z}/{x}/{y}.png', [TileController::class, 'show'])
                ->name('tile')
                ->where(['z' => '\d', 'x' => '\d{1,3}', 'y' => '\d{1,3}']);

            Route::get('tile-season/{z}/{x}/{y}.png', [TileController::class, 'show'])
                ->name('tile_season')
                ->where(['z' => '\d', 'x' => '\d{1,3}', 'y' => '\d{1,3}']);

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute((int) config('app.api_limit'))->by(optional($request->user())->id ?: $request->ip());
        });
    }
}

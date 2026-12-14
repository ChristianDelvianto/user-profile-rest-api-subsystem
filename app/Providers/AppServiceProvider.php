<?php

namespace App\Providers;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->app->environment('testing')) {
            DB::listen(function (QueryExecuted $query): void {
                // For tests\Feature\HttpTest\Web\Assets\PostImageGalleryTest.php
                if (str_contains($query->sql, 'select')
                    && str_contains($query->sql, 'posts')
                    && str_contains($query->sql, 'uuid')
                ) {
                    $testHeader = request()->header('X-Test-Run', null);
                    $testCacheKey = request()->header('X-Cache-Key', null);

                    if (isset($testHeader) && Str::isUuid($testHeader)
                        && isset($testCacheKey)
                        && Redis::exists($testCacheKey)
                    ) {
                        Redis::incr($testCacheKey);
                    }
                }
            });
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Throttles
        require base_path('throttles/api.php');

        // Route model binding
        require base_path('routes/models.php');
    }
}

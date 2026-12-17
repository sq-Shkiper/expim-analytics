<?php

namespace App\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Blade::directive('rub', fn (string $expression) => "<?php echo e(\\App\\Support\\Money::format($expression)); ?>");
        Blade::directive('pct', fn (string $expression) => "<?php echo e(\\App\\Support\\Money::percent($expression)); ?>");
    }
}

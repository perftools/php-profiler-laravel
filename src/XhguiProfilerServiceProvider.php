<?php

namespace Xhgui\Profiler\Laravel;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

class XhguiProfilerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/xhgui.php', 'xhgui');
    }

    public function boot(Dispatcher $events): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/xhgui.php' => config_path('xhgui.php'),
            ], 'xhgui-config');
        }
    }
}

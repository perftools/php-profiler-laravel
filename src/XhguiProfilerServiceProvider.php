<?php

namespace Xhgui\Profiler\Laravel;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\RequestTerminated;
use Throwable;
use Xhgui\Profiler\Profiler;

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

        $events->listen(RequestReceived::class, function (RequestReceived $event): void {
            $this->startProfiling($event->sandbox);
        });

        $events->listen(RequestTerminated::class, function (RequestTerminated $event): void {
            $this->stopProfiling($event->sandbox);
        });
    }

    private function startProfiling(Application $sandbox): void
    {
        $config = $sandbox['config']->get('xhgui', []);

        if (!($config['enabled'] ?? false)) {
            return;
        }

        try {
            $profiler = new Profiler($config);
            $profiler->enable();
            $sandbox->instance(Profiler::class, $profiler);
        } catch (Throwable $e) {
            Log::error('Xhgui profiler initialization failed', ['exception' => $e]);
        }
    }

    private function stopProfiling(Application $sandbox): void
    {
        if (!$sandbox->bound(Profiler::class)) {
            return;
        }

        try {
            $sandbox->make(Profiler::class)->stop();
        } catch (Throwable $e) {
            Log::error('Xhgui profiler stop failed', ['exception' => $e]);
        } finally {
            $sandbox->forgetInstance(Profiler::class);
        }
    }
}

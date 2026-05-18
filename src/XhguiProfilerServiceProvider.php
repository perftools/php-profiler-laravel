<?php

namespace Xhgui\Profiler\Laravel;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\RequestTerminated;
use Throwable;
use Xhgui\Profiler\Laravel\Octane\OctaneRequestContextProvider;
use Xhgui\Profiler\Laravel\Octane\OctaneRequestContextState;
use Xhgui\Profiler\Laravel\Octane\OctaneWorkerProfilerManager;
use Xhgui\Profiler\Profiler;

class XhguiProfilerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/xhgui.php', 'xhgui');

        $this->app->singleton(OctaneRequestContextState::class, static function (): OctaneRequestContextState {
            return new OctaneRequestContextState;
        });

        $this->app->singleton(OctaneRequestContextProvider::class, static function (Application $app): OctaneRequestContextProvider {
            return new OctaneRequestContextProvider($app->make(OctaneRequestContextState::class));
        });

        $this->app->singleton(OctaneWorkerProfilerManager::class, static function (Application $app): OctaneWorkerProfilerManager {
            return new OctaneWorkerProfilerManager(
                $app->make(OctaneRequestContextState::class),
                $app->make(OctaneRequestContextProvider::class),
            );
        });
    }

    public function boot(Dispatcher $events): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/xhgui.php' => config_path('xhgui.php'),
            ], 'xhgui-config');
        }

        $events->listen(RequestReceived::class, function (RequestReceived $event): void {
            $this->startProfiling($event->sandbox, $event->request);
        });

        $events->listen(RequestTerminated::class, function (RequestTerminated $event): void {
            $this->stopProfiling($event->sandbox);
        });
    }

    private function startProfiling(Application $sandbox, Request $request): void
    {
        $config = $sandbox['config']->get('xhgui', []);

        if (! ($config['enabled'] ?? false)) {
            $this->recoverStaleWorkerProfilerIfResolved();

            return;
        }

        try {
            $profiler = $this->workerProfilerManager()->startRequest($config, $request);
            $sandbox->instance(Profiler::class, $profiler);
        } catch (Throwable $e) {
            Log::error('Xhgui profiler initialization failed', ['exception' => $e]);
        }
    }

    private function stopProfiling(Application $sandbox): void
    {
        try {
            if (! $sandbox->bound(Profiler::class)) {
                return;
            }

            $this->workerProfilerManager()->stopRequest();
        } catch (Throwable $e) {
            Log::error('Xhgui profiler stop failed', ['exception' => $e]);
        } finally {
            $sandbox->forgetInstance(Profiler::class);
        }
    }

    private function workerProfilerManager(): OctaneWorkerProfilerManager
    {
        return $this->app->make(OctaneWorkerProfilerManager::class);
    }

    private function recoverStaleWorkerProfilerIfResolved(): void
    {
        if (! $this->app->resolved(OctaneWorkerProfilerManager::class)) {
            return;
        }

        $this->workerProfilerManager()->recoverStaleStateIfRunning();
    }
}

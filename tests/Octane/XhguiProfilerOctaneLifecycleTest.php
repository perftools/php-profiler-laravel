<?php

namespace Xhgui\Profiler\Laravel\Tests\Octane;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application as LaravelApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\RequestTerminated;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Xhgui\Profiler\Laravel\Octane\OctaneWorkerProfilerManager;
use Xhgui\Profiler\Laravel\Tests\TestCase;
use Xhgui\Profiler\Laravel\XhguiProfilerServiceProvider;
use Xhgui\Profiler\Profiler;

final class XhguiProfilerOctaneLifecycleTest extends TestCase
{
    public function test_register_binds_worker_profiler_manager_singleton(): void
    {
        $provider = new XhguiProfilerServiceProvider($this->app);

        $provider->register();

        $this->assertTrue($this->app->bound(OctaneWorkerProfilerManager::class));
        $this->assertFalse($this->app->resolved(OctaneWorkerProfilerManager::class));
        $this->assertSame(
            $this->app->make(OctaneWorkerProfilerManager::class),
            $this->app->make(OctaneWorkerProfilerManager::class),
        );
    }

    public function test_request_start_returns_early_when_disabled(): void
    {
        $sandbox = $this->newSandbox(['enabled' => false]);

        $this->bootProvider();
        $this->app['events']->dispatch($this->requestReceived($sandbox));

        $this->assertFalse($this->app->resolved(OctaneWorkerProfilerManager::class));
        $this->assertFalse($sandbox->bound(Profiler::class));
    }

    public function test_disabled_requests_still_recover_stale_worker_profilers(): void
    {
        $manager = $this->createMock(OctaneWorkerProfilerManager::class);
        $manager->expects($this->once())
            ->method('recoverStaleStateIfRunning');

        $enabledSandbox = $this->newSandbox(['enabled' => true]);
        $disabledSandbox = $this->newSandbox(['enabled' => false]);

        $this->bootProvider($manager);
        $this->app['events']->dispatch($this->requestReceived($enabledSandbox));
        $this->app['events']->dispatch($this->requestReceived($disabledSandbox));

        $this->assertFalse($disabledSandbox->bound(Profiler::class));
    }

    public function test_request_start_binds_the_manager_profiler_on_the_sandbox(): void
    {
        $request = Request::create('/hello?foo=bar', 'GET');
        $profiler = new Profiler([]);
        $manager = $this->createMock(OctaneWorkerProfilerManager::class);
        $manager->expects($this->once())
            ->method('startRequest')
            ->with($this->callback(fn (array $config): bool => ($config['enabled'] ?? null) === true), $request)
            ->willReturn($profiler);

        $sandbox = $this->newSandbox(['enabled' => true]);

        $this->bootProvider($manager);
        $this->app['events']->dispatch($this->requestReceived($sandbox, $request));

        $this->assertSame($profiler, $sandbox->make(Profiler::class));
        $this->assertFalse($this->app->bound(Profiler::class));
    }

    public function test_request_start_logs_failures_without_breaking_the_request(): void
    {
        Log::shouldReceive('error')
            ->once()
            ->with('Xhgui profiler initialization failed', $this->callback(function (array $context): bool {
                return ($context['exception'] ?? null) instanceof RuntimeException
                    && $context['exception']->getMessage() === 'boom';
            }));

        $manager = $this->createMock(OctaneWorkerProfilerManager::class);
        $manager->expects($this->once())
            ->method('startRequest')
            ->willThrowException(new RuntimeException('boom'));

        $sandbox = $this->newSandbox(['enabled' => true]);

        $this->bootProvider($manager);
        $this->app['events']->dispatch($this->requestReceived($sandbox));

        $this->assertFalse($sandbox->bound(Profiler::class));
    }

    public function test_request_stop_calls_stop_on_the_manager_and_clears_the_sandbox_binding(): void
    {
        $profiler = new Profiler([]);
        $manager = $this->createMock(OctaneWorkerProfilerManager::class);
        $manager->expects($this->once())
            ->method('startRequest')
            ->willReturn($profiler);
        $manager->expects($this->once())
            ->method('stopRequest');

        $sandbox = $this->newSandbox(['enabled' => true]);

        $this->bootProvider($manager);
        $this->app['events']->dispatch($this->requestReceived($sandbox));
        $this->app['events']->dispatch($this->requestTerminated($sandbox));

        $this->assertFalse($sandbox->bound(Profiler::class));
    }

    public function test_request_stop_logs_failures_and_clears_the_sandbox_binding(): void
    {
        Log::shouldReceive('error')
            ->once()
            ->with('Xhgui profiler stop failed', $this->callback(function (array $context): bool {
                return ($context['exception'] ?? null) instanceof RuntimeException
                    && $context['exception']->getMessage() === 'stop failed';
            }));

        $profiler = new Profiler([]);
        $manager = $this->createMock(OctaneWorkerProfilerManager::class);
        $manager->expects($this->once())
            ->method('startRequest')
            ->willReturn($profiler);
        $manager->expects($this->once())
            ->method('stopRequest')
            ->willThrowException(new RuntimeException('stop failed'));

        $sandbox = $this->newSandbox(['enabled' => true]);

        $this->bootProvider($manager);
        $this->app['events']->dispatch($this->requestReceived($sandbox));
        $this->app['events']->dispatch($this->requestTerminated($sandbox));

        $this->assertFalse($sandbox->bound(Profiler::class));
    }

    private function bootProvider(?OctaneWorkerProfilerManager $manager = null): XhguiProfilerServiceProvider
    {
        $provider = new XhguiProfilerServiceProvider($this->app);
        $provider->register();

        if ($manager !== null) {
            $this->app->instance(OctaneWorkerProfilerManager::class, $manager);
        }

        $provider->boot($this->app['events']);

        return $provider;
    }

    /**
     * @param  array<string, mixed>  $xhguiConfig
     */
    private function newSandbox(array $xhguiConfig): LaravelApplication
    {
        $sandbox = new LaravelApplication($this->app->basePath());
        $sandbox->instance('config', new Repository([
            'xhgui' => $xhguiConfig,
        ]));

        return $sandbox;
    }

    private function requestReceived(LaravelApplication $sandbox, ?Request $request = null): RequestReceived
    {
        return new RequestReceived($this->app, $sandbox, $request ?? Request::create('/'));
    }

    private function requestTerminated(LaravelApplication $sandbox): RequestTerminated
    {
        return new RequestTerminated(
            $this->app,
            $sandbox,
            Request::create('/'),
            new Response,
        );
    }
}

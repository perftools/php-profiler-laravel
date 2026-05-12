<?php

namespace Xhgui\Profiler\Laravel\Tests;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\RequestTerminated;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Xhgui\Profiler\Laravel\Exception\LaravelProfilerException;
use Xhgui\Profiler\Laravel\Octane\OctaneRequestContextProvider;
use Xhgui\Profiler\Laravel\Octane\OctaneRequestContextState;
use Xhgui\Profiler\Laravel\Octane\OctaneWorkerProfilerManager;
use Xhgui\Profiler\Laravel\XhguiProfilerServiceProvider;
use Xhgui\Profiler\Profiler;

final class XhguiProfilerServiceProviderTest extends TestCase
{
    public function test_boot_registers_octane_request_lifecycle_listeners(): void
    {
        $provider = new XhguiProfilerServiceProvider($this->app);
        $listeners = [];

        $events = $this->createMock(Dispatcher::class);
        $events->expects($this->exactly(2))
            ->method('listen')
            ->willReturnCallback(function (string $event, Closure $listener) use (&$listeners): void {
                $listeners[] = [$event, $listener];
            });

        $provider->boot($events);

        $this->assertSame(
            [RequestReceived::class, RequestTerminated::class],
            array_column($listeners, 0),
        );

        $this->assertContainsOnlyInstancesOf(Closure::class, array_column($listeners, 1));
    }

    public function test_request_received_listener_activates_request_context_state(): void
    {
        $provider = $this->newRegisteredProvider();
        $this->app->instance(OctaneWorkerProfilerManager::class, $this->newWorkerProfilerManager());
        $listeners = $this->captureListeners($provider);
        $receivedListener = $listeners[RequestReceived::class];
        $request = Request::create('/hello?foo=bar', 'GET');
        $sandbox = clone $this->app;
        $sandbox['config']->set('xhgui.enabled', true);

        $receivedListener(new RequestReceived($this->app, $sandbox, $request));

        $this->assertSame('/hello?foo=bar', $this->app->make(OctaneRequestContextState::class)->requestUri());

        $baseState = $this->app->make(OctaneRequestContextState::class);
        $this->app->make(OctaneWorkerProfilerManager::class)->stopRequest();

        $this->expectException(LaravelProfilerException::class);
        $this->expectExceptionMessage('Octane request context is not active.');
        $baseState->requestUri();
    }

    public function test_request_terminated_listener_clears_request_context_state(): void
    {
        $provider = $this->newRegisteredProvider();
        $this->app->instance(OctaneWorkerProfilerManager::class, $this->newWorkerProfilerManager());
        $listeners = $this->captureListeners($provider);
        $receivedListener = $listeners[RequestReceived::class];
        $terminatedListener = $listeners[RequestTerminated::class];
        $request = Request::create('/hello?foo=bar', 'GET');
        $state = $this->app->make(OctaneRequestContextState::class);
        $sandbox = clone $this->app;
        $sandbox['config']->set('xhgui.enabled', true);

        $receivedListener(new RequestReceived($this->app, $sandbox, $request));

        $terminatedListener(new RequestTerminated($this->app, $sandbox, $request, new Response));

        $this->expectException(LaravelProfilerException::class);
        $this->expectExceptionMessage('Octane request context is not active.');
        $state->requestUri();
    }

    public function test_new_profiler_configures_request_context_provider(): void
    {
        $this->newRegisteredProvider();
        $method = new ReflectionMethod(OctaneWorkerProfilerManager::class, 'createProfiler');
        $method->setAccessible(true);
        $manager = $this->app->make(OctaneWorkerProfilerManager::class);

        /** @var Profiler $profiler */
        $profiler = $method->invoke($manager, ['enabled' => true]);

        $configProperty = new ReflectionProperty(Profiler::class, 'config');
        $config = $configProperty->getValue($profiler);
        $configuredProvider = $config['profiler.request_context_provider'];

        $this->assertInstanceOf(OctaneRequestContextProvider::class, $configuredProvider);
        $this->assertSame($this->app->make(OctaneRequestContextProvider::class), $configuredProvider);
    }

    private function newRegisteredProvider(): XhguiProfilerServiceProvider
    {
        $provider = new XhguiProfilerServiceProvider($this->app);
        $provider->register();

        return $provider;
    }

    private function newWorkerProfilerManager(): OctaneWorkerProfilerManager
    {
        $state = $this->app->make(OctaneRequestContextState::class);
        $provider = $this->app->make(OctaneRequestContextProvider::class);
        $profiler = $this->newManagedProfiler($provider);

        return new class($state, $provider, $profiler) extends OctaneWorkerProfilerManager
        {
            public function __construct(
                OctaneRequestContextState $state,
                OctaneRequestContextProvider $provider,
                private readonly Profiler $profiler,
            ) {
                parent::__construct($state, $provider);
            }

            protected function createProfiler(array $config): Profiler
            {
                return $this->profiler;
            }
        };
    }

    /**
     * @return array<string, Closure>
     */
    private function captureListeners(XhguiProfilerServiceProvider $provider): array
    {
        $listeners = [];

        $events = $this->createMock(Dispatcher::class);
        $events->expects($this->exactly(2))
            ->method('listen')
            ->willReturnCallback(function (string $event, Closure $listener) use (&$listeners): void {
                $listeners[$event] = $listener;
            });

        $provider->boot($events);

        return $listeners;
    }
}

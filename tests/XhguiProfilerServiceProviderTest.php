<?php

namespace Xhgui\Profiler\Laravel\Tests;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\RequestTerminated;
use Xhgui\Profiler\Laravel\XhguiProfilerServiceProvider;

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
}

<?php

namespace Xhgui\Profiler\Laravel\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use ReflectionClass;
use Xhgui\Profiler\Laravel\Octane\OctaneRequestContextProvider;
use Xhgui\Profiler\Profiler;
use Xhgui\Profiler\Profilers\ProfilerInterface;
use Xhgui\Profiler\RequestContext\Provider\RequestContextProviderInterface;
use Xhgui\Profiler\RequestContext\RequestContextInterface;
use Xhgui\Profiler\Saver\SaverInterface;

abstract class TestCase extends Orchestra
{
    protected function newProfilerState(array $overrides = []): object
    {
        return (object) array_merge([
            'capturedContexts' => [],
            'savedPayloads' => [],
            'enabled' => false,
            'stopped' => false,
            'enableException' => null,
            'disableException' => null,
        ], $overrides);
    }

    protected function newManagedProfiler(OctaneRequestContextProvider $provider, ?object $state = null): Profiler
    {
        $state ??= $this->newProfilerState();

        $profiler = new Profiler([]);
        $profiler->setSaver(new class($state) implements SaverInterface
        {
            public function __construct(private object $state) {}

            public function isSupported()
            {
                return true;
            }

            public function save(array $data)
            {
                $this->state->savedPayloads[] = $data;

                return true;
            }
        });

        $this->setProfilerProperty($profiler, 'profiler', new class($state) implements ProfilerInterface
        {
            public function __construct(private object $state) {}

            public function isSupported()
            {
                return true;
            }

            public function enable($flags = [], $options = [])
            {
                if ($this->state->enableException instanceof \Throwable) {
                    throw $this->state->enableException;
                }

                $this->state->enabled = true;
            }

            public function disable()
            {
                $this->state->stopped = true;

                if ($this->state->disableException instanceof \Throwable) {
                    throw $this->state->disableException;
                }

                return [];
            }
        });

        $this->setProfilerProperty(
            $profiler,
            'requestContextProvider',
            new class($provider, $state) implements RequestContextProviderInterface
            {
                public function __construct(
                    private OctaneRequestContextProvider $provider,
                    private object $state,
                ) {}

                public function capture(): RequestContextInterface
                {
                    $context = $this->provider->capture();
                    $this->state->capturedContexts[] = $context;

                    return $context;
                }
            }
        );

        return $profiler;
    }

    private function setProfilerProperty(Profiler $profiler, string $property, mixed $value): void
    {
        $reflection = new ReflectionClass($profiler);
        $propertyReflection = $reflection->getProperty($property);
        $propertyReflection->setValue($profiler, $value);
    }
}

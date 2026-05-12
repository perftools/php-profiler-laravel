<?php

namespace Xhgui\Profiler\Laravel\Tests\Octane;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Xhgui\Profiler\Laravel\Exception\LaravelProfilerException;
use Xhgui\Profiler\Laravel\Octane\OctaneRequestContextProvider;
use Xhgui\Profiler\Laravel\Octane\OctaneRequestContextState;
use Xhgui\Profiler\Laravel\Octane\OctaneWorkerProfilerManager;
use Xhgui\Profiler\Laravel\Tests\TestCase;
use Xhgui\Profiler\Profiler;

final class OctaneWorkerProfilerManagerTest extends TestCase
{
    public function test_sequential_requests_reuse_the_same_profiler(): void
    {
        $manager = $this->newManager();

        $profilerA = $manager->startRequest($this->enabledConfig(), Request::create('/profiles', 'GET', ['page' => '2']));
        $manager->stopRequest();

        $profilerB = $manager->startRequest($this->enabledConfig(), Request::create('/health', 'GET', ['ping' => '1']));
        $manager->stopRequest();

        $this->assertSame($profilerA, $profilerB);
    }

    public function test_stale_running_profiler_is_stopped_and_rebuilt_before_the_next_request(): void
    {
        $logger = new class
        {
            public array $warnings = [];

            public function warning(string $message): void
            {
                $this->warnings[] = $message;
            }
        };

        Log::swap($logger);

        $firstProfilerState = $this->newProfilerState();
        $manager = $this->newManager([$firstProfilerState, $this->newProfilerState()]);

        $profilerA = $manager->startRequest($this->enabledConfig(), Request::create('/first'));
        $profilerB = $manager->startRequest($this->enabledConfig(), Request::create('/second'));

        $this->assertNotSame($profilerA, $profilerB);
        $this->assertTrue($firstProfilerState->stopped);
        $this->assertSame(
            ['Xhgui Octane profiler was still running at the start of a new request; rebuilding worker profiler state.'],
            $logger->warnings,
        );
    }

    public function test_enable_failure_clears_the_active_request_context(): void
    {
        $profilerState = $this->newProfilerState([
            'enableException' => new \RuntimeException('boom'),
        ]);
        $state = new OctaneRequestContextState;
        $provider = new OctaneRequestContextProvider($state);
        $manager = $this->newManager([$profilerState], $state, $provider);

        try {
            $manager->startRequest($this->enabledConfig(), Request::create('/broken'));
            $this->fail('Expected the profiler enable failure to be rethrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('boom', $exception->getMessage());
        }

        $this->expectException(LaravelProfilerException::class);
        $this->expectExceptionMessage('Octane request context is not active.');

        $provider->capture();
    }

    public function test_stale_cleanup_failures_are_logged_before_rebuild(): void
    {
        $logger = new class
        {
            public array $warnings = [];

            public function warning(string $message): void
            {
                $this->warnings[] = $message;
            }
        };

        Log::swap($logger);

        $firstProfilerState = $this->newProfilerState([
            'disableException' => new \RuntimeException('cleanup failed'),
        ]);
        $manager = $this->newManager([$firstProfilerState, $this->newProfilerState()]);

        $profilerA = $manager->startRequest($this->enabledConfig(), Request::create('/first'));
        $profilerB = $manager->startRequest($this->enabledConfig(), Request::create('/second'));

        $this->assertNotSame($profilerA, $profilerB);
        $this->assertSame([
            'Xhgui Octane profiler was still running at the start of a new request; rebuilding worker profiler state.',
            'Xhgui Octane stale profiler cleanup failed: cleanup failed',
        ], $logger->warnings);
    }

    private function newManager(
        array $profilerStates = [],
        ?OctaneRequestContextState $state = null,
        ?OctaneRequestContextProvider $provider = null,
    ): OctaneWorkerProfilerManager {
        $state ??= new OctaneRequestContextState;
        $provider ??= new OctaneRequestContextProvider($state);

        return new class($state, $provider, $profilerStates, $this) extends OctaneWorkerProfilerManager
        {
            public function __construct(
                OctaneRequestContextState $state,
                private OctaneRequestContextProvider $provider,
                private array $profilerStates,
                private OctaneWorkerProfilerManagerTest $test,
            ) {
                parent::__construct($state, $provider);
            }

            protected function createProfiler(array $config): Profiler
            {
                $profilerState = array_shift($this->profilerStates);

                return $this->test->makeManagedProfiler($this->provider, $profilerState);
            }
        };
    }

    public function makeManagedProfiler(OctaneRequestContextProvider $provider, ?object $state = null): Profiler
    {
        return $this->newManagedProfiler($provider, $state);
    }

    private function enabledConfig(array $overrides = []): array
    {
        return array_replace_recursive([
            'enabled' => true,
            'save.handler' => Profiler::SAVER_FILE,
            'save.handler.file' => [
                'filename' => sys_get_temp_dir().'/xhgui-manager.jsonl',
            ],
        ], $overrides);
    }
}

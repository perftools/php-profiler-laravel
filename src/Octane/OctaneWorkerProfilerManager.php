<?php

namespace Xhgui\Profiler\Laravel\Octane;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;
use Xhgui\Profiler\Profiler;

class OctaneWorkerProfilerManager
{
    private ?Profiler $profiler = null;

    private bool $requestActive = false;

    public function __construct(
        private readonly OctaneRequestContextState $requestState,
        private readonly OctaneRequestContextProvider $requestContextProvider,
    ) {}

    public function startRequest(array $config, Request $request): Profiler
    {
        $this->recoverStaleStateIfRunning();

        if ($this->profiler === null) {
            $this->profiler = $this->createProfiler($config);
        }

        $this->requestState->activate($request, $_ENV);

        try {
            $this->profiler->enable();
        } catch (Throwable $e) {
            $this->requestActive = false;
            $this->requestState->clear();

            throw $e;
        }

        $this->requestActive = true;

        return $this->profiler;
    }

    public function recoverStaleStateIfRunning(): void
    {
        if ($this->profiler !== null && $this->isProfilerRunning($this->profiler)) {
            $this->recoverFromStaleState();
        }
    }

    public function stopRequest(): void
    {
        if (! $this->requestActive || $this->profiler === null) {
            $this->requestActive = false;
            $this->requestState->clear();

            return;
        }

        try {
            $this->profiler->stop();
        } finally {
            $this->requestActive = false;
            $this->requestState->clear();
        }
    }

    protected function createProfiler(array $config): Profiler
    {
        $config['profiler.request_context_provider'] = $this->requestContextProvider;

        return new Profiler($config);
    }

    private function isProfilerRunning(Profiler $profiler): bool
    {
        return $profiler->isRunning();
    }

    private function recoverFromStaleState(): void
    {
        Log::warning(
            'Xhgui Octane profiler was still running at the start of a new request; rebuilding worker profiler state.'
        );

        try {
            $this->profiler?->stop();
        } catch (Throwable $e) {
            Log::warning('Xhgui Octane stale profiler cleanup failed: '.$e->getMessage());
        } finally {
            $this->requestActive = false;
            $this->requestState->clear();
            $this->profiler = null;
        }
    }
}

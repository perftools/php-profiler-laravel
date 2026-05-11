<?php

namespace Xhgui\Profiler\Laravel\Octane;

use Illuminate\Http\Request;
use Xhgui\Profiler\Laravel\Exception\LaravelProfilerException;

final class OctaneRequestContextState
{
    private ?string $requestUri = null;

    private ?array $query = null;

    private ?array $server = null;

    private ?array $env = null;

    public function activate(Request $request, array $env): void
    {
        $this->query = $request->query->all();
        $this->server = $request->server->all();
        $this->requestUri = $this->resolveRequestUri($request, $this->server);
        $this->env = $env;
    }

    public function clear(): void
    {
        $this->requestUri = null;
        $this->query = null;
        $this->server = null;
        $this->env = null;
    }

    public function requestUri(): string
    {
        if ($this->requestUri === null) {
            $this->throwInactiveContext();
        }

        return $this->requestUri;
    }

    public function query(): array
    {
        if ($this->query === null) {
            $this->throwInactiveContext();
        }

        return $this->query;
    }

    public function server(): array
    {
        if ($this->server === null) {
            $this->throwInactiveContext();
        }

        return $this->server;
    }

    public function env(): array
    {
        if ($this->env === null) {
            $this->throwInactiveContext();
        }

        return $this->env;
    }

    private function resolveRequestUri(Request $request, array $server): string
    {
        if (is_string($server['REQUEST_URI'] ?? null)) {
            return $server['REQUEST_URI'];
        }

        $requestUri = $request->getRequestUri();
        if ($requestUri !== '') {
            return $requestUri;
        }

        $query = http_build_query($request->query->all());

        return $query === ''
            ? $request->getPathInfo()
            : $request->getPathInfo().'?'.$query;
    }

    private function throwInactiveContext(): void
    {
        throw new LaravelProfilerException('Octane request context is not active.');
    }
}

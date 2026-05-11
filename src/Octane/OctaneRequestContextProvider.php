<?php

namespace Xhgui\Profiler\Laravel\Octane;

use Xhgui\Profiler\RequestContext\Provider\RequestContextProviderInterface;
use Xhgui\Profiler\RequestContext\RequestContext;
use Xhgui\Profiler\RequestContext\RequestContextInterface;

final class OctaneRequestContextProvider implements RequestContextProviderInterface
{
    public function __construct(private OctaneRequestContextState $state) {}

    public function capture(): RequestContextInterface
    {
        return RequestContext::fromHttp(
            $this->state->requestUri(),
            $this->state->query(),
            $this->state->env(),
            $this->state->server()
        );
    }
}

<?php

namespace Xhgui\Profiler\Laravel\Tests\Octane;

use Illuminate\Http\Request;
use Xhgui\Profiler\Laravel\Exception\LaravelProfilerException;
use Xhgui\Profiler\Laravel\Octane\OctaneRequestContextProvider;
use Xhgui\Profiler\Laravel\Octane\OctaneRequestContextState;
use Xhgui\Profiler\Laravel\Tests\TestCase;
use Xhgui\Profiler\RequestContext\RequestContextInterface;

final class OctaneRequestContextProviderTest extends TestCase
{
    public function test_capture_returns_a_request_context_snapshot(): void
    {
        $request = Request::create('/profiles', 'GET', ['page' => '2'], [], [], [
            'REQUEST_URI' => '/profiles?page=2',
            'REQUEST_METHOD' => 'GET',
            'REQUEST_TIME' => 1234,
            'REQUEST_TIME_FLOAT' => 1234.5,
        ]);

        $state = new OctaneRequestContextState;
        $state->activate($request, ['APP_ENV' => 'testing']);

        $provider = new OctaneRequestContextProvider($state);
        $context = $provider->capture();

        $this->assertInstanceOf(RequestContextInterface::class, $context);
        $this->assertSame('/profiles?page=2', $context->getUrl());
        $this->assertSame(['page' => '2'], $context->getQuery());
        $this->assertSame(['APP_ENV' => 'testing'], $context->getEnv());
        $this->assertSame(1234.5, $context->getServer()['REQUEST_TIME_FLOAT']);
        $this->assertSame(1234, $context->getServer()['REQUEST_TIME']);
    }

    public function test_capture_uses_the_current_active_request_snapshot(): void
    {
        $state = new OctaneRequestContextState;
        $provider = new OctaneRequestContextProvider($state);

        $state->activate(Request::create('/first', 'GET', ['page' => '1'], [], [], [
            'REQUEST_TIME' => 100,
            'REQUEST_TIME_FLOAT' => 100.0,
        ]), ['APP_ENV' => 'testing']);
        $firstContext = $provider->capture();

        $state->clear();
        $state->activate(Request::create('/second', 'GET', ['page' => '2'], [], [], [
            'REQUEST_TIME' => 200,
            'REQUEST_TIME_FLOAT' => 200.0,
        ]), ['APP_ENV' => 'testing']);
        $secondContext = $provider->capture();

        $this->assertSame('/first?page=1', $firstContext->getUrl());
        $this->assertSame('/second?page=2', $secondContext->getUrl());
        $this->assertSame(['page' => '2'], $secondContext->getQuery());
        $this->assertSame(200.0, $secondContext->getServer()['REQUEST_TIME_FLOAT']);
    }

    public function test_capture_fails_without_an_active_request_snapshot(): void
    {
        $provider = new OctaneRequestContextProvider(new OctaneRequestContextState);

        $this->expectException(LaravelProfilerException::class);
        $this->expectExceptionMessage('Octane request context is not active.');

        $provider->capture();
    }
}

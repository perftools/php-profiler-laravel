# perftools/php-profiler-laravel

Laravel Octane bridge for `perftools/php-profiler`.

This package wires the core profiler into the Laravel Octane request lifecycle.

It starts profiling on `RequestReceived` and stops profiling on `RequestTerminated`.

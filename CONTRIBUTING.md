# Contributing

## Development setup

Install package dependencies from the repository root:

```bash
composer install
```

## Verification

Run the package-local checks from the repository root:

```bash
composer validate
php -l src/Octane/OctaneRequestContextState.php
php -l src/Octane/OctaneRequestContextProvider.php
php -l src/XhguiProfilerServiceProvider.php
composer lint:check
composer test
```

## Runtime behavior

- Octane listeners are registered for `RequestReceived` and
  `RequestTerminated`.
- Each request checks the sandbox `xhgui.enabled` flag before starting
  profiling.
- Request context is captured from the current Octane request before profiler
  initialization.
- Worker profilers are reused for the lifetime of an Octane worker unless
  stale-state recovery rebuilds them.
- Profiler config changes require an Octane worker restart before they take
  effect.
- Custom request-context providers are unsupported in this package and are
  silently overridden.
- Startup failures are logged as `Xhgui profiler initialization failed`.
- Shutdown failures are logged as `Xhgui profiler stop failed`.
- If startup failed earlier in the request, shutdown exits safely without
  calling `stop()`.

## Scope reminders

- Treat this repository as the Laravel Octane package only.
- Keep failure handling tolerant so profiler startup or shutdown errors are
  logged without breaking the request.
- Preserve the shutdown guard around
  `$sandbox->bound(Xhgui\Profiler\Profiler::class)` because startup can fail
  before a profiler instance is bound.

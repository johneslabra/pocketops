<div>
    @if ($driver->name() === 'stub')
        <div class="po-card mb-3 d-flex gap-3 align-items-start" style="border-color: var(--po-warn);">
            <x-ui.icon name="alert" size="20" style="color: var(--po-warn); flex: 0 0 auto; margin-top: 2px;" />
            <div>
                <div class="fw-semibold">Development stub active</div>
                <p class="mb-0 small text-body-secondary">
                    This host has no <code>/proc</code>, so PocketOps is synthesising system values in order to
                    exercise the interface. Nothing on this page is a measurement of a real device.
                </p>
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-xl-5">
            <section class="po-card">
                <h2 class="po-card__title">Platform</h2>
                <dl class="po-kv">
                    <dt>Driver</dt>
                    <dd>
                        <span class="po-pill {{ $driver->name() === 'stub' ? 'po-pill--warn' : 'po-pill--ok' }}">
                            {{ $driver->name() }}
                        </span>
                    </dd>

                    <dt>Detected</dt>
                    <dd>{{ $driver->description() }}</dd>

                    <dt>Prefix</dt>
                    <dd class="po-mono small">{{ $driver->prefix() }}</dd>

                    <dt>Home</dt>
                    <dd class="po-mono small">{{ $driver->homeDir() }}</dd>

                    <dt>Roots</dt>
                    <dd class="po-mono small">{{ implode(', ', $driver->defaultRoots()) }}</dd>

                    <dt>PHP</dt>
                    <dd>{{ PHP_VERSION }} <span class="text-body-secondary">({{ PHP_SAPI }})</span></dd>
                </dl>
            </section>
        </div>

        <div class="col-12 col-xl-7">
            <section class="po-card">
                <h2 class="po-card__title d-flex justify-content-between align-items-center">
                    <span>Capabilities</span>
                    <span class="po-pill po-pill--muted">{{ $available }} / {{ $capabilities->count() }}</span>
                </h2>

                <div class="po-caps">
                    @foreach ($capabilities as $capability)
                        <div class="po-cap">
                            <x-ui.icon :name="$capability['supported'] ? 'check' : 'x'"
                                       size="16"
                                       :style="'flex: 0 0 auto; margin-top: 3px; color: var(--po-'.($capability['supported'] ? 'ok' : 'muted').');'" />
                            <div class="po-cap__body">
                                <div class="po-cap__label">{{ $capability['label'] }}</div>
                                @unless ($capability['supported'])
                                    @if ($capability['remediation'])
                                        <p class="po-cap__hint">{{ $capability['remediation'] }}</p>
                                    @else
                                        <p class="po-cap__hint">Not available on this host.</p>
                                    @endif
                                @endunless
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <div class="col-12">
            <section class="po-card">
                <h2 class="po-card__title">Detected binaries</h2>
                <div class="row g-2">
                    @foreach ($binaries as $binary => $path)
                        <div class="col-12 col-md-6 col-xl-4">
                            <div class="po-cap">
                                <div class="po-cap__body">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="po-cap__label po-mono">{{ $binary }}</span>
                                        <span class="po-pill {{ $path ? 'po-pill--ok' : 'po-pill--muted' }}">
                                            {{ $path ? 'found' : 'missing' }}
                                        </span>
                                    </div>
                                    @if ($path)
                                        <p class="po-cap__hint po-mono">{{ $path }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <div class="col-12">
            <section class="po-card">
                <h2 class="po-card__title">Next</h2>
                <p class="small text-body-secondary mb-2">
                    Phase 1 is complete: platform detection, configuration, authentication and the application shell.
                    Live metric tiles land in Phase 3, once the execution core in Phase 2 exists to feed them safely.
                </p>
                <p class="small text-body-secondary mb-0 po-mono">php artisan pocketops:doctor</p>
            </section>
        </div>
    </div>
</div>

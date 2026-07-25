<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="{{ config('pocketops.ui.theme', 'dark') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f14">
    <meta name="robots" content="noindex, nofollow">
    <title>Sign in · {{ config('pocketops.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div class="po-auth">
        <main class="po-auth__card">
            <div class="po-auth__brand">
                <span class="po-brand__mark">PO</span>
                <span class="po-brand__text">
                    {{ config('pocketops.name') }}
                    <small>v{{ config('pocketops.version') }}</small>
                </span>
            </div>

            @if ($errors->any())
                <div class="alert alert-danger py-2 px-3 small" role="alert">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}" novalidate>
                @csrf

                <div class="mb-3">
                    <label for="email" class="form-label small fw-medium">Email</label>
                    <input id="email"
                           name="email"
                           type="email"
                           class="form-control @error('email') is-invalid @enderror"
                           value="{{ old('email') }}"
                           autocomplete="username"
                           inputmode="email"
                           autofocus
                           required>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label small fw-medium">Password</label>
                    <input id="password"
                           name="password"
                           type="password"
                           class="form-control"
                           autocomplete="current-password"
                           required>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                    <label class="form-check-label small text-body-secondary" for="remember">Stay signed in</label>
                </div>

                <button type="submit" class="btn btn-primary w-100">Sign in</button>
            </form>

            <p class="mt-4 mb-0 small text-body-secondary text-center">
                This panel can execute commands on the device it runs on.
                Keep it on loopback, Tailscale or an SSH tunnel.
            </p>
        </main>
    </div>
</body>
</html>

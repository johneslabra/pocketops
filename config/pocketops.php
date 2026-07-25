<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Panel identity
    |--------------------------------------------------------------------------
    */

    'name' => env('POCKETOPS_NAME', 'PocketOps'),

    'version' => '0.1.0',

    /*
    |--------------------------------------------------------------------------
    | Platform driver
    |--------------------------------------------------------------------------
    |
    | Which PlatformDriver backs system inspection. "auto" detects Termux, then
    | a generic Linux host, then falls back to the stub used for development on
    | machines that have no /proc (Windows, macOS).
    |
    | Supported: "auto", "termux", "linux", "stub"
    |
    */

    'driver' => env('POCKETOPS_DRIVER', 'auto'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem roots
    |--------------------------------------------------------------------------
    |
    | PathGuard refuses to operate outside these roots. Anything listed in
    | "denied" is rejected for both read and write even when it sits inside an
    | allowed root — that is how the panel avoids serving up its own .env or
    | database to the file manager.
    |
    | Leave "allowed" empty to have the driver supply its defaults (the Termux
    | home directory, and shared storage when it has been granted).
    |
    */

    'filesystem' => [

        'allowed' => array_filter(explode(':', (string) env('POCKETOPS_ALLOWED_ROOTS', ''))),

        'readonly' => array_filter(explode(':', (string) env('POCKETOPS_READONLY_ROOTS', ''))),

        'denied' => [
            base_path('.env'),
            base_path('.env.backup'),
            base_path('database/database.sqlite'),
            storage_path('app/pocketops/run'),
        ],

        // Files larger than this are download-only; the editor refuses them.
        'max_edit_bytes' => 2 * 1024 * 1024,

        'max_upload_bytes' => 64 * 1024 * 1024,
    ],

    /*
    |--------------------------------------------------------------------------
    | Command execution
    |--------------------------------------------------------------------------
    */

    'execution' => [

        // Fallback timeout for whitelist entries that do not declare their own.
        'default_timeout' => (int) env('POCKETOPS_COMMAND_TIMEOUT', 30),

        // Kill a command that produces no output for this long.
        'idle_timeout' => (int) env('POCKETOPS_COMMAND_IDLE_TIMEOUT', 15),

        // Hard cap on captured stdout/stderr. Beyond this the result is marked
        // truncated rather than allowed to exhaust the phone's memory.
        'max_output_bytes' => 2 * 1024 * 1024,

        // Environment variables forwarded to every child process. Everything
        // else is stripped so a leaked APP_KEY cannot ride along.
        'env_allowlist' => ['PATH', 'HOME', 'PREFIX', 'LANG', 'LC_ALL', 'TERM', 'TMPDIR', 'ANDROID_DATA', 'ANDROID_ROOT'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Interactive terminal
    |--------------------------------------------------------------------------
    |
    | This is the one feature that is NOT whitelisted — it exists to run
    | arbitrary shell commands, which is what a terminal is for. Enabling it
    | grants full device-level shell access to anyone who can reach the panel
    | and authenticate. It is off until the operator turns it on deliberately.
    |
    */

    'terminal' => [

        'enabled' => env('POCKETOPS_TERMINAL_ENABLED', false),

        'timeout' => (int) env('POCKETOPS_TERMINAL_TIMEOUT', 60),

        'max_output_bytes' => 512 * 1024,

        'history_limit' => 500,
    ],

    /*
    |--------------------------------------------------------------------------
    | Metrics
    |--------------------------------------------------------------------------
    */

    'metrics' => [

        // Collectors are cached briefly so several polling components on one
        // page cost a single read of /proc instead of one each.
        'cache_ttl' => 2,

        // Sampling window for the two /proc/stat reads used to derive CPU load.
        'cpu_sample_ms' => 200,

        // Public IP lookup is the only outbound request the panel makes, so it
        // stays opt-in and clearly labelled in the UI.
        'public_ip' => [
            'enabled' => env('POCKETOPS_PUBLIC_IP_ENABLED', false),
            'endpoint' => env('POCKETOPS_PUBLIC_IP_ENDPOINT', 'https://api.ipify.org'),
            'cache_ttl' => 900,
        ],

        'thermal_zones' => '/sys/class/thermal/thermal_zone*/temp',
    ],

    /*
    |--------------------------------------------------------------------------
    | Process supervision
    |--------------------------------------------------------------------------
    */

    'processes' => [

        'run_path' => storage_path('app/pocketops/run'),

        'log_path' => storage_path('app/pocketops/logs'),

        // Seconds to wait after SIGTERM before escalating to SIGKILL.
        'stop_grace' => 5,

        'port_range' => [8000, 9000],
    ],

    /*
    |--------------------------------------------------------------------------
    | User interface
    |--------------------------------------------------------------------------
    */

    'ui' => [

        'theme' => env('POCKETOPS_THEME', 'dark'),

        'auto_refresh' => true,

        // Poll intervals in seconds, per surface. Raised automatically when the
        // device reports it is running on battery below the threshold.
        'poll' => [
            'dashboard' => 5,
            'services' => 10,
            'logs' => 2,
            'processes' => 5,
        ],

        'battery_saver_threshold' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Security
    |--------------------------------------------------------------------------
    */

    'security' => [

        // Idle session lifetime in minutes.
        'session_timeout' => (int) env('POCKETOPS_SESSION_TIMEOUT', 120),

        'max_login_attempts' => 5,

        'lockout_seconds' => 300,

        // Keys whose values are replaced with [REDACTED] before anything is
        // written to the activity log.
        'redact_patterns' => [
            'password', 'passwd', 'secret', 'token', 'api_key', 'apikey',
            'authorization', 'bearer', 'private_key', 'sk-', 'ghp_',
        ],

        'activity_log_retention_days' => 90,
    ],

];

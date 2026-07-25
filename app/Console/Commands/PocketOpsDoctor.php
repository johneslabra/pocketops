<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\PlatformDriver;
use App\Enums\Capability;
use App\Services\Platform\TermuxDriver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

use function Laravel\Prompts\table;

/**
 * Environment diagnostics.
 *
 * The first thing to run after installing on a phone, and the fastest way to
 * find out why a dashboard tile says "unknown".
 */
class PocketOpsDoctor extends Command
{
    protected $signature = 'pocketops:doctor {--json : Emit machine-readable output}';

    protected $description = 'Report the detected platform, capabilities and configuration warnings';

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<string> */
    private array $failures = [];

    public function handle(PlatformDriver $driver): int
    {
        $report = [
            'platform' => $this->platform($driver),
            'capabilities' => $this->capabilities($driver),
            'binaries' => $this->binaries($driver),
            'php' => $this->php(),
            'database' => $this->database(),
        ];

        $this->configuration($driver);

        if ($this->option('json')) {
            $this->line((string) json_encode(
                $report + ['warnings' => $this->warnings, 'failures' => $this->failures],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
            ));

            return $this->failures === [] ? self::SUCCESS : self::FAILURE;
        }

        $this->render($report);

        return $this->failures === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array<string, string>
     */
    private function platform(PlatformDriver $driver): array
    {
        $platform = [
            'driver' => $driver->name(),
            'description' => $driver->description(),
            'configured' => (string) config('pocketops.driver'),
            'prefix' => $driver->prefix(),
            'home' => $driver->homeDir(),
            'roots' => implode(', ', $driver->defaultRoots()),
            'os' => PHP_OS_FAMILY.' / '.php_uname('m'),
        ];

        if ($driver->name() === 'stub') {
            $this->warnings[] = 'Running on the development stub — every system metric shown is synthetic.';
        }

        if ($driver instanceof TermuxDriver && ! $driver->hasSharedStorage()) {
            $this->warnings[] = 'Shared storage is not set up. Run `termux-setup-storage` to browse ~/storage.';
        }

        return $platform;
    }

    /**
     * @return array<string, array{supported: bool, remediation: ?string}>
     */
    private function capabilities(PlatformDriver $driver): array
    {
        $capabilities = [];

        foreach (Capability::cases() as $capability) {
            $supported = $driver->supports($capability);

            $capabilities[$capability->value] = [
                'supported' => $supported,
                'remediation' => $supported ? null : $capability->remediation(),
            ];
        }

        return $capabilities;
    }

    /**
     * @return array<string, string|null>
     */
    private function binaries(PlatformDriver $driver): array
    {
        $binaries = [];

        foreach (['sh', 'bash', 'git', 'php', 'node', 'npm', 'python', 'pm2', 'sshd', 'pkg', 'ps', 'ip', 'termux-battery-status', 'termux-wifi-connectioninfo'] as $binary) {
            $binaries[$binary] = $driver->which($binary);
        }

        if ($binaries['git'] === null) {
            $this->warnings[] = 'git is not installed — the Git and Projects features will be unavailable.';
        }

        return $binaries;
    }

    /**
     * @return array<string, string>
     */
    private function php(): array
    {
        $required = ['pdo_sqlite', 'mbstring', 'openssl', 'tokenizer', 'fileinfo', 'ctype', 'json'];
        $missing = array_values(array_filter($required, fn (string $e) => ! extension_loaded($e)));

        foreach ($missing as $extension) {
            $this->failures[] = "Required PHP extension [{$extension}] is not loaded.";
        }

        if (! extension_loaded('posix')) {
            $this->warnings[] = 'ext-posix is missing — process supervision will fall back to reading /proc, which is less reliable.';
        }

        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            $this->failures[] = 'PHP 8.2 or newer is required.';
        }

        return [
            'version' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'memory_limit' => (string) ini_get('memory_limit'),
            'missing_extensions' => $missing === [] ? 'none' : implode(', ', $missing),
            'posix' => extension_loaded('posix') ? 'yes' : 'no',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function database(): array
    {
        try {
            $journal = (string) DB::selectOne('PRAGMA journal_mode')->journal_mode;
            $foreignKeys = (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys;

            if (strtolower($journal) !== 'wal') {
                $this->warnings[] = "SQLite journal mode is [{$journal}], not WAL. Concurrent reads during a write will block.";
            }

            if ($foreignKeys !== 1) {
                $this->warnings[] = 'SQLite foreign key enforcement is off.';
            }

            $path = (string) config('database.connections.sqlite.database');

            if (str_contains(str_replace('\\', '/', $path), '/storage/shared')) {
                $this->failures[] = 'The SQLite database is on Android shared storage, where WAL locking is unsafe. Move it to Termux internal storage.';
            }

            return [
                'driver' => (string) config('database.default'),
                'path' => $path,
                'journal_mode' => $journal,
                'foreign_keys' => $foreignKeys === 1 ? 'on' : 'off',
                'connected' => 'yes',
            ];
        } catch (Throwable $e) {
            $this->failures[] = 'Cannot connect to the database: '.$e->getMessage();

            return ['connected' => 'no', 'error' => $e->getMessage()];
        }
    }

    private function configuration(PlatformDriver $driver): void
    {
        if (config('app.debug') && config('app.env') === 'production') {
            $this->failures[] = 'APP_DEBUG is enabled in production — stack traces will leak paths and configuration.';
        }

        if (config('app.key') === '' || config('app.key') === null) {
            $this->failures[] = 'APP_KEY is not set. Encrypted API keys and environment variables cannot be stored.';
        }

        if (config('pocketops.terminal.enabled')) {
            $this->warnings[] = 'The interactive terminal is ENABLED. Anyone who can reach this panel and log in has full shell access to this device.';
        }

        $url = (string) config('app.url');

        if ($url !== '' && ! str_contains($url, '127.0.0.1') && ! str_contains($url, 'localhost') && ! str_starts_with($url, 'https://')) {
            $this->warnings[] = "APP_URL [{$url}] is neither loopback nor HTTPS. Sessions and passwords will cross the network in cleartext — prefer a Tailscale address or an SSH tunnel.";
        }

        foreach ([config('pocketops.processes.run_path'), config('pocketops.processes.log_path')] as $path) {
            if (! is_dir((string) $path)) {
                $this->failures[] = "Runtime directory [{$path}] does not exist and could not be created.";
            }
        }
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function render(array $report): void
    {
        $this->newLine();
        $this->line('  <fg=cyan;options=bold>PocketOps</> <fg=gray>v'.config('pocketops.version').' — environment report</>');
        $this->newLine();

        $this->section('Platform');
        foreach ($report['platform'] as $key => $value) {
            $this->pair($key, (string) $value);
        }

        $this->section('Capabilities');
        $rows = [];
        foreach ($report['capabilities'] as $name => $detail) {
            $rows[] = [
                $name,
                $detail['supported'] ? '<fg=green>yes</>' : '<fg=yellow>no</>',
                $detail['remediation'] ?? '',
            ];
        }
        table(['Capability', 'Available', 'How to enable'], $rows);

        $this->section('Binaries');
        foreach ($report['binaries'] as $binary => $path) {
            $this->pair($binary, $path ?? '<fg=yellow>not found</>');
        }

        $this->section('PHP');
        foreach ($report['php'] as $key => $value) {
            $this->pair($key, (string) $value);
        }

        $this->section('Database');
        foreach ($report['database'] as $key => $value) {
            $this->pair($key, (string) $value);
        }

        $this->newLine();

        foreach ($this->warnings as $warning) {
            $this->line('  <fg=black;bg=yellow> WARN </> '.$warning);
        }

        foreach ($this->failures as $failure) {
            $this->line('  <fg=white;bg=red> FAIL </> '.$failure);
        }

        if ($this->warnings === [] && $this->failures === []) {
            $this->line('  <fg=black;bg=green> OK </> No problems detected.');
        }

        $this->newLine();
    }

    private function section(string $title): void
    {
        $this->newLine();
        $this->line("  <options=bold>{$title}</>");
        $this->line('  <fg=gray>'.str_repeat('─', 60).'</>');
    }

    private function pair(string $key, string $value): void
    {
        $this->line(sprintf('  <fg=gray>%-22s</> %s', $key, $value));
    }
}

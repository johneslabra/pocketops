<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Enums\Capability;

/**
 * Development driver for hosts with no /proc — Windows and macOS.
 *
 * Rather than have collectors branch on the platform, this synthesises the
 * pseudo-files they already know how to parse. The parsing logic therefore runs
 * for real during development, and only the numbers are fictional.
 *
 * The synthetic values drift over time so polling components visibly update,
 * and the UI labels the whole panel as running on a stub so nobody mistakes
 * them for measurements.
 */
class StubDriver extends AbstractPlatformDriver
{
    public function name(): string
    {
        return 'stub';
    }

    public function description(): string
    {
        return 'Development stub — all system values are synthetic';
    }

    public function supports(Capability $capability): bool
    {
        // Everything is "supported" so the whole UI can be exercised locally.
        // Signals are the exception: they are answered by the real host.
        return match ($capability) {
            Capability::Signals => function_exists('posix_kill'),
            default => true,
        };
    }

    public function prefix(): string
    {
        return storage_path('app/pocketops/stub/usr');
    }

    public function homeDir(): string
    {
        return storage_path('app/pocketops/stub/home');
    }

    public function defaultRoots(): array
    {
        return [$this->homeDir()];
    }

    public function readProc(string $path): ?string
    {
        return match ($path) {
            '/proc/stat' => $this->stat(),
            '/proc/meminfo' => $this->meminfo(),
            '/proc/uptime' => $this->uptime(),
            default => null,
        };
    }

    public function glob(string $pattern): array
    {
        return [];
    }

    protected function executableExtensions(): array
    {
        // So `which('php')` finds php.exe when developing on Windows.
        return PHP_OS_FAMILY === 'Windows' ? ['.exe', '.bat', '.cmd', ''] : [''];
    }

    protected function isExecutable(string $path): bool
    {
        // is_executable() is unreliable on Windows for .bat/.cmd shims.
        return PHP_OS_FAMILY === 'Windows' ? is_file($path) : parent::isExecutable($path);
    }

    /**
     * Two reads a moment apart must differ, or the CPU collector would report
     * a flat zero. Jiffies advance with the wall clock plus a wandering busy
     * fraction so the dashboard looks alive.
     */
    private function stat(): string
    {
        $elapsed = microtime(true) - $this->bootTime();
        $totalJiffies = (int) ($elapsed * 100 * 4); // 4 cores at 100 Hz

        $busyFraction = 0.18 + 0.12 * sin($elapsed / 11) + 0.05 * sin($elapsed / 3);
        $busy = (int) ($totalJiffies * max(0.02, $busyFraction));

        $user = (int) ($busy * 0.65);
        $system = $busy - $user;
        $idle = $totalJiffies - $busy;

        $lines = ["cpu  {$user} 0 {$system} {$idle} 0 0 0 0 0 0"];

        for ($core = 0; $core < 4; $core++) {
            $lines[] = sprintf(
                'cpu%d %d 0 %d %d 0 0 0 0 0 0',
                $core,
                intdiv($user, 4),
                intdiv($system, 4),
                intdiv($idle, 4),
            );
        }

        return implode("\n", $lines)."\n";
    }

    private function meminfo(): string
    {
        $totalKb = 3_886_080; // ~3.7 GiB, a plausible old handset
        $drift = (int) (250_000 * sin((microtime(true) - $this->bootTime()) / 17));
        $availableKb = 1_450_000 + $drift;

        return implode("\n", [
            "MemTotal:       {$totalKb} kB",
            'MemFree:         '.($availableKb - 320_000).' kB',
            "MemAvailable:    {$availableKb} kB",
            'Buffers:           64000 kB',
            'Cached:           256000 kB',
            'SwapTotal:       1048576 kB',
            'SwapFree:         900000 kB',
        ])."\n";
    }

    private function uptime(): string
    {
        $seconds = microtime(true) - $this->bootTime();

        return sprintf("%.2f %.2f\n", $seconds, $seconds * 3.4);
    }

    /**
     * A fixed pretend boot time, so uptime climbs steadily across requests
     * instead of resetting on every page load.
     */
    private function bootTime(): float
    {
        static $boot = null;

        return $boot ??= (float) (time() - 4 * 3600 - 1337);
    }
}

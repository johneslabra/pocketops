<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Enums\Capability;

/**
 * A generic, non-Termux Linux host.
 *
 * Useful on its own (PocketOps runs fine on a Raspberry Pi) and as the parent
 * of TermuxDriver, which differs mainly in prefix, roots and the sensors it can
 * reach.
 */
class LinuxDriver extends AbstractPlatformDriver
{
    public function name(): string
    {
        return 'linux';
    }

    public function description(): string
    {
        return 'Generic Linux host';
    }

    public function supports(Capability $capability): bool
    {
        return match ($capability) {
            Capability::ProcStat => $this->readProc('/proc/stat') !== null,
            Capability::ProcMeminfo => $this->readProc('/proc/meminfo') !== null,
            Capability::ProcUptime => $this->readProc('/proc/uptime') !== null,
            Capability::Storage => true,
            Capability::Thermal => $this->glob(config('pocketops.metrics.thermal_zones')) !== [],
            Capability::NetworkInterfaces => $this->which('ip') !== null,
            Capability::ProcessList => $this->which('ps') !== null,
            Capability::Signals => function_exists('posix_kill'),
            Capability::PackageManager => $this->which('apt') !== null || $this->which('pkg') !== null,
            Capability::Battery, Capability::Wifi, Capability::TermuxApi => false,
        };
    }

    public function prefix(): string
    {
        return (string) (getenv('PREFIX') ?: '/usr');
    }

    public function homeDir(): string
    {
        $home = getenv('HOME');

        return is_string($home) && $home !== '' ? $home : sys_get_temp_dir();
    }

    public function defaultRoots(): array
    {
        return [$this->homeDir()];
    }
}

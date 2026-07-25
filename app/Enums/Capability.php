<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Things a host may or may not be able to tell us.
 *
 * Every collector declares the capability it needs. When the active driver does
 * not support it the UI renders "unknown" with an actionable hint — it never
 * invents a plausible number.
 */
enum Capability: string
{
    case ProcStat = 'proc_stat';
    case ProcMeminfo = 'proc_meminfo';
    case ProcUptime = 'proc_uptime';
    case Storage = 'storage';
    case Battery = 'battery';
    case Wifi = 'wifi';
    case Thermal = 'thermal';
    case NetworkInterfaces = 'network_interfaces';
    case ProcessList = 'process_list';
    case Signals = 'signals';
    case PackageManager = 'package_manager';
    case TermuxApi = 'termux_api';

    public function label(): string
    {
        return match ($this) {
            self::ProcStat => 'CPU statistics',
            self::ProcMeminfo => 'Memory statistics',
            self::ProcUptime => 'Uptime',
            self::Storage => 'Storage usage',
            self::Battery => 'Battery status',
            self::Wifi => 'WiFi connection info',
            self::Thermal => 'Temperature sensors',
            self::NetworkInterfaces => 'Network interfaces',
            self::ProcessList => 'Process list',
            self::Signals => 'Process signalling',
            self::PackageManager => 'Package manager',
            self::TermuxApi => 'Termux:API bridge',
        };
    }

    /**
     * What the operator should do when this capability is missing.
     */
    public function remediation(): ?string
    {
        return match ($this) {
            self::Battery, self::Wifi, self::TermuxApi => 'Install the Termux:API app from F-Droid, then run: pkg install termux-api',
            self::Thermal => 'This Android kernel restricts /sys/class/thermal. Battery temperature will be used instead.',
            self::Signals => 'PHP ext-posix is unavailable. Install it with: pkg install php',
            self::PackageManager => 'No pkg or apt binary found on PATH.',
            default => null,
        };
    }
}

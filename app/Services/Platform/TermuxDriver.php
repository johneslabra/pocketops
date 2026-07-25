<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Enums\Capability;

/**
 * Termux on Android — the target platform.
 *
 * Differences from a normal Linux host that matter here:
 *
 *  - Everything lives under $PREFIX (/data/data/com.termux/files/usr), and /etc,
 *    /var and /usr do not exist.
 *  - Battery, WiFi and sensor data come from the Termux:API companion app via
 *    termux-* helper binaries, not from /sys.
 *  - /sys/class/thermal is unreadable on most stock Android kernels.
 *  - ~/storage/* only exists after `termux-setup-storage` has been run and the
 *    user has granted the permission.
 */
class TermuxDriver extends LinuxDriver
{
    public function name(): string
    {
        return 'termux';
    }

    public function description(): string
    {
        $version = getenv('TERMUX_VERSION');

        return 'Termux on Android'.(is_string($version) && $version !== '' ? " (v{$version})" : '');
    }

    public function supports(Capability $capability): bool
    {
        return match ($capability) {
            // Present only when both the Termux:API app and its companion
            // package are installed. Either one alone is not enough, and the
            // failure mode of the app being absent is a hang — which is why
            // BatteryCollector always runs these behind a short timeout.
            Capability::TermuxApi => $this->which('termux-battery-status') !== null,
            Capability::Battery => $this->which('termux-battery-status') !== null,
            Capability::Wifi => $this->which('termux-wifi-connectioninfo') !== null,

            // Android usually denies this; the battery sensor is the fallback.
            Capability::Thermal => $this->glob(config('pocketops.metrics.thermal_zones')) !== [],

            Capability::PackageManager => $this->which('pkg') !== null,

            default => parent::supports($capability),
        };
    }

    public function prefix(): string
    {
        $prefix = getenv('PREFIX');

        return is_string($prefix) && $prefix !== ''
            ? $prefix
            : '/data/data/com.termux/files/usr';
    }

    public function homeDir(): string
    {
        $home = getenv('HOME');

        return is_string($home) && $home !== ''
            ? $home
            : '/data/data/com.termux/files/home';
    }

    public function defaultRoots(): array
    {
        $roots = [$this->homeDir()];

        // Only offered once termux-setup-storage has actually been run.
        $shared = $this->homeDir().'/storage';

        if (is_dir($shared)) {
            $roots[] = $shared;
        }

        return $roots;
    }

    /**
     * True when this Termux install has been granted shared storage access.
     */
    public function hasSharedStorage(): bool
    {
        return is_dir($this->homeDir().'/storage/shared');
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Contracts\PlatformDriver;
use InvalidArgumentException;

class DriverFactory
{
    public function make(string $driver = 'auto'): PlatformDriver
    {
        return match ($driver) {
            'auto' => $this->detect(),
            'termux' => new TermuxDriver,
            'linux' => new LinuxDriver,
            'stub' => new StubDriver,
            default => throw new InvalidArgumentException(
                "Unknown platform driver [{$driver}]. Expected auto, termux, linux or stub."
            ),
        };
    }

    /**
     * Termux first, then any host that exposes a readable /proc, then the stub.
     *
     * TERMUX_VERSION alone is not trusted — it survives into subshells that are
     * no longer Termux — so the prefix path is confirmed as well.
     */
    public function detect(): PlatformDriver
    {
        if ($this->looksLikeTermux()) {
            return new TermuxDriver;
        }

        if (PHP_OS_FAMILY === 'Linux' && is_readable('/proc/stat')) {
            return new LinuxDriver;
        }

        return new StubDriver;
    }

    private function looksLikeTermux(): bool
    {
        if (is_dir('/data/data/com.termux/files/usr')) {
            return true;
        }

        $prefix = getenv('PREFIX');

        return is_string($prefix)
            && str_contains($prefix, 'com.termux')
            && is_dir($prefix);
    }
}

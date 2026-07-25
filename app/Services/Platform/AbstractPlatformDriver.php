<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Contracts\PlatformDriver;
use App\Enums\Capability;

abstract class AbstractPlatformDriver implements PlatformDriver
{
    /** @var array<string, string|null> */
    private array $whichCache = [];

    /**
     * @return array<string, bool>
     */
    public function capabilities(): array
    {
        $map = [];

        foreach (Capability::cases() as $capability) {
            $map[$capability->value] = $this->supports($capability);
        }

        return $map;
    }

    public function which(string $binary): ?string
    {
        // Guard the lookup itself: this value reaches an executable path.
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $binary)) {
            return null;
        }

        return $this->whichCache[$binary] ??= $this->locate($binary);
    }

    public function readProc(string $path): ?string
    {
        // Android restricts large parts of /proc and /sys. Silence is expected,
        // so warnings are suppressed and the miss is reported as null.
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $contents = @file_get_contents($path);

        return $contents === false ? null : $contents;
    }

    public function glob(string $pattern): array
    {
        $matches = @glob($pattern);

        return $matches === false ? [] : array_values($matches);
    }

    /**
     * @return list<string>
     */
    protected function searchPaths(): array
    {
        $path = getenv('PATH');

        if (! is_string($path) || $path === '') {
            return [$this->prefix().'/bin'];
        }

        return array_values(array_filter(explode(PATH_SEPARATOR, $path)));
    }

    /**
     * PATH resolution done in PHP rather than by shelling out to `which`,
     * because resolving a binary must not itself require executing one.
     */
    protected function locate(string $binary): ?string
    {
        foreach ($this->executableExtensions() as $extension) {
            foreach ($this->searchPaths() as $directory) {
                $candidate = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$binary.$extension;

                if (is_file($candidate) && $this->isExecutable($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    protected function executableExtensions(): array
    {
        return [''];
    }

    protected function isExecutable(string $path): bool
    {
        return is_executable($path);
    }
}

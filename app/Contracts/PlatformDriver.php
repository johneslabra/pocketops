<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\Capability;

/**
 * The seam between PocketOps and the host it is inspecting.
 *
 * Termux is not a normal Linux box: there is no /etc, no systemd, no root, and
 * binaries live under $PREFIX rather than /usr. Rather than scatter those
 * assumptions through the services, everything host-shaped is asked for here.
 *
 * A driver answers questions about the host. It does not execute work on the
 * host — that stays behind CommandRunner.
 */
interface PlatformDriver
{
    /**
     * Stable identifier: "termux", "linux" or "stub".
     */
    public function name(): string;

    /**
     * Human-facing description, shown by pocketops:doctor and the Settings page.
     */
    public function description(): string;

    public function supports(Capability $capability): bool;

    /**
     * @return array<string, bool> every capability keyed by value
     */
    public function capabilities(): array;

    /**
     * Installation prefix. $PREFIX under Termux, /usr on a normal Linux host.
     */
    public function prefix(): string;

    public function homeDir(): string;

    /**
     * Directories the file manager may touch by default. PathGuard narrows
     * these further using config; it never widens them.
     *
     * @return list<string>
     */
    public function defaultRoots(): array;

    /**
     * Absolute path to a binary on PATH, or null when it is not installed.
     * Results are memoised for the request — this is called constantly.
     */
    public function which(string $binary): ?string;

    /**
     * Read a pseudo-file, returning null when it is absent or unreadable.
     * Unreadable is a normal outcome on Android, not an error.
     */
    public function readProc(string $path): ?string;

    /**
     * Expand a glob, returning an empty list when the path is restricted.
     *
     * @return list<string>
     */
    public function glob(string $pattern): array;
}

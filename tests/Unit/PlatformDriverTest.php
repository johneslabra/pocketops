<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\PlatformDriver;
use App\Enums\Capability;
use App\Services\Platform\DriverFactory;
use App\Services\Platform\LinuxDriver;
use App\Services\Platform\StubDriver;
use App\Services\Platform\TermuxDriver;
use InvalidArgumentException;
use Tests\TestCase;

class PlatformDriverTest extends TestCase
{
    public function test_the_factory_builds_each_named_driver(): void
    {
        $factory = new DriverFactory;

        $this->assertInstanceOf(TermuxDriver::class, $factory->make('termux'));
        $this->assertInstanceOf(LinuxDriver::class, $factory->make('linux'));
        $this->assertInstanceOf(StubDriver::class, $factory->make('stub'));
    }

    public function test_an_unknown_driver_name_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DriverFactory)->make('android-magic');
    }

    public function test_the_configured_driver_is_bound_to_the_contract(): void
    {
        // phpunit.xml pins POCKETOPS_DRIVER=stub for determinism.
        $this->assertSame('stub', app(PlatformDriver::class)->name());
    }

    public function test_every_capability_is_answered(): void
    {
        $capabilities = app(PlatformDriver::class)->capabilities();

        foreach (Capability::cases() as $capability) {
            $this->assertArrayHasKey($capability->value, $capabilities);
            $this->assertIsBool($capabilities[$capability->value]);
        }
    }

    public function test_which_refuses_binary_names_that_could_escape_the_lookup(): void
    {
        $driver = new StubDriver;

        foreach (['../../bin/sh', 'git; rm -rf /', 'git rm', '/usr/bin/git', 'a b', ''] as $candidate) {
            $this->assertNull($driver->which($candidate), "which() accepted [{$candidate}]");
        }
    }

    public function test_the_stub_synthesises_proc_files_the_collectors_can_parse(): void
    {
        $driver = new StubDriver;

        $stat = $driver->readProc('/proc/stat');
        $this->assertNotNull($stat);
        $this->assertMatchesRegularExpression('/^cpu\s+(\d+\s+){9}\d+/', $stat);

        $meminfo = $driver->readProc('/proc/meminfo');
        $this->assertNotNull($meminfo);
        $this->assertStringContainsString('MemTotal:', $meminfo);
        $this->assertStringContainsString('MemAvailable:', $meminfo);

        $uptime = $driver->readProc('/proc/uptime');
        $this->assertNotNull($uptime);
        $this->assertMatchesRegularExpression('/^\d+\.\d+ \d+\.\d+/', $uptime);
    }

    public function test_the_stub_reports_nothing_for_paths_it_does_not_synthesise(): void
    {
        $this->assertNull((new StubDriver)->readProc('/proc/cpuinfo'));
    }

    public function test_reading_an_unreadable_proc_path_returns_null_rather_than_erroring(): void
    {
        $this->assertNull((new LinuxDriver)->readProc('/proc/definitely-not-here'));
    }

    public function test_termux_reports_a_prefix_and_home_that_the_path_guard_can_anchor_to(): void
    {
        $driver = new TermuxDriver;

        // $PREFIX and $HOME are inherited when this runs under Termux and fall
        // back to the standard install paths anywhere else, so the assertion is
        // on the shape rather than the literal value.
        $this->assertNotSame('', $driver->prefix());
        $this->assertNotSame('', $driver->homeDir());
        $this->assertContains($driver->homeDir(), $driver->defaultRoots());

        if (getenv('PREFIX') === false) {
            $this->assertStringContainsString('com.termux', $driver->prefix());
        }
    }
}

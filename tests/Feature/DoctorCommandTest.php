<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class DoctorCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_doctor_reports_the_active_driver_and_capabilities(): void
    {
        $this->artisan('pocketops:doctor')
            ->expectsOutputToContain('PocketOps')
            ->expectsOutputToContain('stub')
            ->assertExitCode(0);
    }

    public function test_the_json_report_is_machine_readable(): void
    {
        Artisan::call('pocketops:doctor', ['--json' => true]);

        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('stub', $report['platform']['driver']);
        $this->assertArrayHasKey('battery', $report['capabilities']);
        $this->assertArrayHasKey('git', $report['binaries']);
        $this->assertSame('yes', $report['database']['connected']);
        $this->assertIsArray($report['warnings']);
        $this->assertIsArray($report['failures']);
    }

    public function test_enabling_the_terminal_is_reported_as_a_warning(): void
    {
        config()->set('pocketops.terminal.enabled', true);

        Artisan::call('pocketops:doctor', ['--json' => true]);

        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertNotEmpty(array_filter(
            $report['warnings'],
            fn (string $warning) => str_contains($warning, 'terminal is ENABLED'),
        ));
    }

    public function test_a_database_on_android_shared_storage_is_a_hard_failure(): void
    {
        // WAL locking is unreliable on the FUSE mount Android exposes as shared
        // storage; silently corrupting the panel's own database is worse than
        // refusing to start.
        config()->set('database.connections.sqlite.database', '/data/data/com.termux/files/home/storage/shared/pocketops.sqlite');

        $exitCode = Artisan::call('pocketops:doctor', ['--json' => true]);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $exitCode);
        $this->assertNotEmpty(array_filter(
            $report['failures'],
            fn (string $failure) => str_contains($failure, 'shared storage'),
        ));
    }
}

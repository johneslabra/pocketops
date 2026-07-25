<?php

declare(strict_types=1);

namespace App\Livewire\Dashboard;

use App\Contracts\PlatformDriver;
use App\Enums\Capability;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Phase 1: reports what PocketOps can see on this host.
 *
 * The metric tiles arrive in Phase 3 once the collectors exist; until then this
 * shows the platform detection result, because a panel that displays empty
 * gauges is less useful than one that explains why they are empty.
 */
#[Layout('components.layout.app')]
#[Title('Dashboard')]
class Overview extends Component
{
    public function render()
    {
        $driver = app(PlatformDriver::class);

        $capabilities = collect(Capability::cases())
            ->map(fn (Capability $capability) => [
                'key' => $capability->value,
                'label' => $capability->label(),
                'supported' => $driver->supports($capability),
                'remediation' => $capability->remediation(),
            ])
            ->values();

        return view('livewire.dashboard.overview', [
            'driver' => $driver,
            'capabilities' => $capabilities,
            'available' => $capabilities->where('supported', true)->count(),
            'binaries' => collect(['git', 'php', 'node', 'python', 'pm2', 'sshd'])
                ->mapWithKeys(fn (string $binary) => [$binary => $driver->which($binary)]),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * First-run setup: creates the operator account.
 *
 * Safe to re-run — it will not silently overwrite an existing account.
 */
class PocketOpsInstall extends Command
{
    protected $signature = 'pocketops:install
                            {--name= : Display name for the operator account}
                            {--email= : Login email}
                            {--generate-password : Generate a random password and print it once}';

    protected $description = 'Create the PocketOps operator account and prepare runtime directories';

    public function handle(): int
    {
        $this->newLine();
        $this->line('  <fg=cyan;options=bold>PocketOps installer</>');
        $this->newLine();

        if (User::query()->exists()) {
            $this->warn('  An account already exists. Use `php artisan pocketops:password` to change its password.');

            if (! confirm('Create an additional account anyway?', default: false)) {
                return self::SUCCESS;
            }
        }

        $name = $this->option('name') ?: text(
            label: 'Operator name',
            default: 'Admin',
            required: true,
        );

        $email = $this->option('email') ?: text(
            label: 'Login email',
            placeholder: 'you@example.com',
            required: true,
            validate: fn (string $value) => match (true) {
                ! filter_var($value, FILTER_VALIDATE_EMAIL) => 'That is not a valid email address.',
                User::query()->where('email', $value)->exists() => 'An account with that email already exists.',
                default => null,
            },
        );

        $generated = (bool) $this->option('generate-password');
        $plain = $generated ? Str::password(20) : password(
            label: 'Password',
            required: true,
            validate: fn (string $value) => strlen($value) < 12
                ? 'Use at least 12 characters — this panel can execute code on your device.'
                : null,
        );

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $plain,
            'must_change_password' => $generated,
        ]);

        $this->prepareDirectories();

        $this->newLine();
        $this->line('  <fg=black;bg=green> OK </> Account created for <options=bold>'.$user->email.'</>');

        if ($generated) {
            $this->newLine();
            $this->line('  Generated password: <fg=yellow;options=bold>'.$plain.'</>');
            $this->line('  <fg=gray>This is shown once. Change it after your first login.</>');
        }

        $this->newLine();
        $this->line('  Next: <options=bold>php artisan pocketops:doctor</> to check this device.');
        $this->newLine();

        return self::SUCCESS;
    }

    private function prepareDirectories(): void
    {
        foreach ([
            config('pocketops.processes.run_path'),
            config('pocketops.processes.log_path'),
            storage_path('app/pocketops/backups'),
        ] as $path) {
            if (! is_dir((string) $path)) {
                mkdir((string) $path, 0700, true);
            }
        }
    }
}

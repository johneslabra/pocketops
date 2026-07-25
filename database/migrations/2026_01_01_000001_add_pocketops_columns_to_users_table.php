<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Set by pocketops:install when it generates a password for the
            // operator; the UI nags until it has been changed.
            $table->boolean('must_change_password')->default(false)->after('password');

            // Reserved for the TOTP work in the security phase. Encrypted at
            // rest via the model cast, never exposed by any endpoint.
            $table->text('two_factor_secret')->nullable()->after('must_change_password');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');

            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'must_change_password',
                'two_factor_secret',
                'two_factor_confirmed_at',
                'last_login_at',
                'last_login_ip',
            ]);
        });
    }
};

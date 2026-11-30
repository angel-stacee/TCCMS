<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Predictable demo accounts must not be installed in production.
 * Existing user records are preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Intentionally no-op. Provision the first administrator securely.
    }

    public function down(): void
    {
        // Intentionally no-op. Never delete clinic users on rollback.
    }
};

<?php

use App\Services\Auth\SuperAdminProvisioner;
use Illuminate\Database\Migrations\Migration;

/**
 * Idempotent: verified super_admin role for the existing primary operator.
 * Subscription columns are left untouched. Rollback does not revoke the role.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(SuperAdminProvisioner::class)->provisionExisting();
    }

    public function down(): void
    {
        // Intentionally empty — do not revoke the production super admin on rollback.
    }
};

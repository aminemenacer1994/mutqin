<?php

namespace App\Services\Auth;

use App\Support\AdminEmails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Marks the existing primary operator as super admin.
 * Does not create an account and does not change subscription rows.
 */
final class SuperAdminProvisioner
{
    public const EMAIL = 'menacer72@gmail.com';

    public function provisionExisting(): int
    {
        if (! Schema::hasTable('users')) {
            return 0;
        }

        $rows = DB::table('users')
            ->whereRaw('LOWER(email) = ?', [self::EMAIL])
            ->get(['id', 'email_verified_at', 'is_admin']);

        $updated = 0;
        $now = now();

        foreach ($rows as $row) {
            $changes = [];
            if (! (bool) $row->is_admin) {
                $changes['is_admin'] = true;
            }
            if ($row->email_verified_at === null) {
                $changes['email_verified_at'] = $now;
            }

            if ($changes === []) {
                continue;
            }

            DB::table('users')->where('id', $row->id)->update($changes);
            $updated++;

            Log::info('auth.security.super_admin_provisioned', [
                'user_id' => $row->id,
                'email_hash' => hash('sha256', AdminEmails::normalize(self::EMAIL)),
                'role' => 'super_admin',
            ]);
        }

        return $updated;
    }
}

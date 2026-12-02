<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** US-702 §4.2 — block / unblock accounts. */
class AccountModeration
{
    public function block(User $user, string $reason, ?User $admin = null): void
    {
        if ($user->isAdmin()) {
            throw new \DomainException('Un administrateur ne peut pas être bloqué ici.');
        }

        DB::transaction(function () use ($user, $reason, $admin) {
            $user->forceFill(['is_active' => false])->save();
            // Immediate logout: revoke every API token.
            $user->tokens()->delete();
            $user->driverProfile?->update(['is_online' => false]);
            AuditLog::record('user.blocked', $user, ['is_active' => true], ['is_active' => false, 'reason' => $reason], $admin);
        });
    }

    public function unblock(User $user, ?User $admin = null): void
    {
        $user->forceFill(['is_active' => true])->save();
        AuditLog::record('user.unblocked', $user, ['is_active' => false], ['is_active' => true], $admin);
    }
}

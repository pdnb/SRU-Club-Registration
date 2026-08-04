<?php

namespace App\Support;

use App\Models\User;

class StaffPostLoginRedirect
{
    public static function destination(User $user): string
    {
        if (! $user->canAccessStaffConsole()) {
            return route('auth.pending');
        }

        if ($user->hasPermission('metrics.view')) {
            return route('staff.dashboard');
        }

        if ($user->hasPermission('rounds.manage')
            || $user->hasPermission('clubs.manage')
            || $user->hasPermission('quotas.manage')
        ) {
            return route('staff.rounds');
        }

        if ($user->canAccessOfficerTools()) {
            return route('staff.roster');
        }

        return route('staff.dashboard');
    }
}

<?php

namespace App\Policies;

use App\Models\IncidentGroup;
use App\Models\User;

class IncidentGroupPolicy
{
    public const VIEW_ROLES = ['system_admin', 'exam_admin', 'reviewer', 'invigilator', 'auditor'];

    public const REVIEW_ROLES = ['reviewer', 'system_admin', 'exam_admin'];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::VIEW_ROLES);
    }

    public function view(User $user, IncidentGroup $incidentGroup): bool
    {
        return $user->hasAnyRole(self::VIEW_ROLES);
    }

    public function reviewIncidents(User $user): bool
    {
        return $user->hasAnyRole(self::REVIEW_ROLES);
    }

    public function review(User $user, IncidentGroup $incidentGroup): bool
    {
        return $user->hasAnyRole(self::REVIEW_ROLES);
    }
}

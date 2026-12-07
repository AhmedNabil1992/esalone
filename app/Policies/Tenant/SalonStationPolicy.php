<?php

declare(strict_types=1);

namespace App\Policies\Tenant;

use App\Models\Tenant\SalonStation;
use App\Models\Tenant\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class SalonStationPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->isAdminOrHas($user, 'ViewAny:SalonStation');
    }

    public function view(User $user, SalonStation $salonStation): bool
    {
        return $this->isAdminOrHas($user, 'View:SalonStation') && $this->canAccessBranch($user, (int) $salonStation->branch_id);
    }

    public function create(User $user): bool
    {
        return $this->isAdminOrHas($user, 'Create:SalonStation');
    }

    public function update(User $user, SalonStation $salonStation): bool
    {
        return $this->isAdminOrHas($user, 'Update:SalonStation') && $this->canAccessBranch($user, (int) $salonStation->branch_id);
    }

    public function delete(User $user, SalonStation $salonStation): bool
    {
        return $this->isAdminOrHas($user, 'Delete:SalonStation') && $this->canAccessBranch($user, (int) $salonStation->branch_id);
    }

    public function deleteAny(User $user): bool
    {
        return $this->isAdminOrHas($user, 'DeleteAny:SalonStation');
    }

    private function isAdminOrHas(User $user, string $permission): bool
    {
        return $user->hasAnyRole(['owner', 'super_admin', 'Admin']) || $user->can($permission);
    }

    private function canAccessBranch(User $user, int $branchId): bool
    {
        return $user->hasAnyRole(['owner', 'super_admin', 'Admin'])
            || in_array($branchId, $user->assignedBranchIds(), true);
    }
}

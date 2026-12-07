<?php

declare(strict_types=1);

namespace App\Policies\Tenant;

use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class SalonPackagePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->isAdminOrHas($user, 'ViewAny:SalonPackage');
    }

    public function view(User $user, SalonPackage $salonPackage): bool
    {
        return $this->isAdminOrHas($user, 'View:SalonPackage') && $this->canAccessBranch($user, (int) $salonPackage->branch_id);
    }

    public function create(User $user): bool
    {
        return $this->isAdminOrHas($user, 'Create:SalonPackage');
    }

    public function update(User $user, SalonPackage $salonPackage): bool
    {
        return $this->isAdminOrHas($user, 'Update:SalonPackage') && $this->canAccessBranch($user, (int) $salonPackage->branch_id);
    }

    public function delete(User $user, SalonPackage $salonPackage): bool
    {
        return $this->isAdminOrHas($user, 'Delete:SalonPackage') && $this->canAccessBranch($user, (int) $salonPackage->branch_id);
    }

    public function deleteAny(User $user): bool
    {
        return $this->isAdminOrHas($user, 'DeleteAny:SalonPackage');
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

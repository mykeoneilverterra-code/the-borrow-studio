<?php
namespace App\Policies;
use App\Models\Dress;
use App\Models\User;
class DressPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->is_admin && (bool) $user->borrow_active && in_array($user->borrow_role, ['owner','manager','staff'], true);
    }
    public function create(User $user): bool
    {
        return $this->viewAny($user) && in_array($user->borrow_role, ['owner','manager'], true);
    }
    public function update(User $user, Dress $dress): bool { return $this->create($user); }
    public function delete(User $user, Dress $dress): bool { return $this->create($user); }
}

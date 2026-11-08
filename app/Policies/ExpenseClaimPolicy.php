<?php

namespace App\Policies;

use App\Enums\ClaimStatus;
use App\Enums\Permission;
use App\Models\ExpenseClaim;
use App\Models\User;

class ExpenseClaimPolicy
{
    public function view(User $user, ExpenseClaim $claim): bool
    {
        return $user->runsInstalls() || $claim->user_id === $user->id;
    }

    /** Engineers claim their own costs; managers can enter a claim for an engineer. */
    public function create(User $user): bool
    {
        return $user->runsInstalls() || $user->isEngineer();
    }

    /** A claim can be withdrawn only before anyone has looked at it. */
    public function delete(User $user, ExpenseClaim $claim): bool
    {
        return $user->hasPermission(Permission::EditPayments)
            || ($claim->user_id === $user->id && $claim->status === ClaimStatus::Submitted);
    }

    /** Nobody approves or pays their own claim. */
    public function review(User $user, ExpenseClaim $claim): bool
    {
        return $user->runsInstalls() && $claim->user_id !== $user->id;
    }
}

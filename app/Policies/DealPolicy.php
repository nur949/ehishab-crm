<?php

namespace App\Policies;

use App\Enums\DealStatus;
use App\Enums\Permission;
use App\Models\Deal;
use App\Models\User;

class DealPolicy
{
    public function view(User $user, Deal $deal): bool
    {
        return $user->isManager()
            || $deal->sold_by === $user->id
            || $deal->engineer_id === $user->id
            || ($user->isEngineer() && $deal->isOfferedTo($user));
    }

    public function create(User $user): bool
    {
        return $user->isManager() || $user->isSales();
    }

    public function update(User $user, Deal $deal): bool
    {
        return $user->isManager() || ($user->isSales() && $deal->sold_by === $user->id);
    }

    public function delete(User $user, Deal $deal): bool
    {
        return $user->hasPermission(Permission::DeleteSales);
    }

    /**
     * Engineers start their own installs (the client's review finishes them,
     * see ReviewController); sales staff handle their own clients before
     * installation, the head of sales everyone's; whoever runs installs can
     * do anything.
     */
    public function changeStatus(User $user, Deal $deal, DealStatus $to): bool
    {
        if ($user->runsInstalls()) {
            return true;
        }
        if ($user->isEngineer()) {
            if ($deal->engineer_id !== $user->id || ! in_array($deal->status, [DealStatus::Pending, DealStatus::Scheduled, DealStatus::InProgress], true)) {
                return false;
            }

            // Reopened after the client's review: that review still finishes it.
            return $to === DealStatus::InProgress
                || ($to === DealStatus::Installed && $deal->status === DealStatus::InProgress && $deal->review()->whereNotNull('submitted_at')->exists());
        }

        return ($user->isManager() || $deal->sold_by === $user->id)
            && $deal->status !== DealStatus::Installed
            && in_array($to, [DealStatus::Pending, DealStatus::Scheduled, DealStatus::OnHold, DealStatus::Cancelled], true);
    }

    /**
     * The engineer an install is offered to answers it; the office can record
     * the answer an engineer gave on the phone.
     */
    public function respondToAssignment(User $user, Deal $deal): bool
    {
        return $deal->isOfferedTo($user) || ($user->runsInstalls() && $deal->isOffered());
    }

    public function followUp(User $user, Deal $deal): bool
    {
        return $this->view($user, $deal);
    }

    public function recordPayment(User $user, Deal $deal): bool
    {
        return $user->isManager() || ($user->isSales() && $deal->sold_by === $user->id);
    }
}

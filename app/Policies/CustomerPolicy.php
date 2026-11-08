<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;

class CustomerPolicy
{
    public function view(User $user, Customer $customer): bool
    {
        return $user->isManager()
            || Deal::where('customer_id', $customer->id)->visibleTo($user)->exists();
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->isManager()
            || ($user->isSales() && Deal::where('customer_id', $customer->id)->where('sold_by', $user->id)->exists());
    }
}

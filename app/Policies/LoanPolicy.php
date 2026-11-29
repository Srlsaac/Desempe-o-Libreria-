<?php

namespace App\Policies;

use App\Models\Loan;
use App\Models\User;

class LoanPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Loan $loan): bool
    {
        return $user->isAdmin() || $loan->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function delete(User $user, Loan $loan): bool
    {
        return $user->isAdmin() || $loan->user_id === $user->id;
    }

    public function approve(User $user, Loan $loan): bool
    {
        return $user->isAdmin();
    }

    public function reject(User $user, Loan $loan): bool
    {
        return $user->isAdmin();
    }

    public function markReturned(User $user, Loan $loan): bool
    {
        return $user->isAdmin();
    }
}
<?php

namespace App\Services\Learner;

use App\Models\User;
use App\Services\Wallet\{StudentWalletService, WelcomeGift};

/**
 * D390 (4) TCH.1: a teacher outside every institution registers as a student does (name, own mobile with a code, password; nobody
 * approves). The account sits in the one platform institution of type `teachers` (teach.<base domain>) and has its own wallet, and
 * the opening balance when an offer is on, as soon as the code is right.
 */
class TeacherRegistrationService extends LearnerRegistrationService
{
    protected const TYPE = 'teachers';
    protected const NAME = 'Teachers';
    protected const ROLE = 'teacher';

    protected static function slug(): string { return (string) config('tenancy.teachers_slug', 'teach'); }

    protected function saved(User $user, array $in): void {}

    protected function opened(User $user): void
    {
        app(StudentWalletService::class)->wallet($user);
        app(WelcomeGift::class)->signedIn($user);
    }
}

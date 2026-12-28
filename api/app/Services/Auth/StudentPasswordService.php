<?php

namespace App\Services\Auth;

use App\Models\User;

// D381 STPW.1: the password the system makes for a student: 8 random digits, usable as it is. The hash works as for everyone; the readable
// copy is kept encrypted (users.issued_password) until the student sets an own password (User::booted empties it).
class StudentPasswordService
{
    public function generate(?string $username): string
    {
        do {
            $password = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (count(array_unique(str_split($password))) < 3 || str_contains((string) $username, $password));   // never 11111111 or a part of the ID
        return $password;
    }

    /** a new password for an account that exists */
    public function issue(User $user): string
    {
        $password = $this->generate($user->username);
        // the observer signs the student out everywhere; a lockout ends with the old password
        $user->forceFill(['password' => $password, 'issued_password' => $password, 'must_change_password' => false, 'failed_login_attempts' => 0, 'locked_until' => null])->save();
        return $password;
    }
}

<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\Auth\TeacherBetaAccountService;

trait CreatesBetaTeachers
{
    /**
     * @return array{user: User, password: string}
     */
    protected function betaTeacher(string $email, string $name = 'Teacher', string $password = 'Secret-pass-123', bool $withClassroom = true): array
    {
        $user = User::factory()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'email_verified_at' => now(),
            'password_set_at' => now(),
        ]);

        $accounts = app(TeacherBetaAccountService::class);
        $user = $accounts->ensureTeacherRole($user);
        if ($withClassroom) {
            $user = $accounts->ensurePersonalClassroom($user);
        }

        return ['user' => $user, 'password' => $password];
    }
}

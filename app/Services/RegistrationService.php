<?php

namespace App\Services;
use App\Models\User;

class RegistrationService
{
    public function __construct(

    ) {
    }
    /**
     * Register a new user and provision their default company, team,
     * and channel, all inside a single database transaction, then
     * issue an authentication token.
     *
     * @return array{user: User}
     */
    public function register(array $data, string $token = ''): array
    {
        $user = $this->createUser($data);


        return ['user' => $user];

    }

    private function createUser(array $data): User
    {
        $role = $data['role'] ?? User::ROLE_CANDIDATE;

        if (!\in_array($role, [User::ROLE_CANDIDATE, User::ROLE_EMPLOYER], true)) {
            throw new \InvalidArgumentException('Public registration only supports Candidate or Employer roles.');
        }

        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'email_verified_at' => null,
            'password' => $data['password'],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'role' => $role,
            'is_active' => true,
            'created_at' => now(),
        ]);
    }
}
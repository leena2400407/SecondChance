<?php

require_once __DIR__ . '/UserRepository.php';

final class CreateUserCommand
{
    private UserRepository $users;

    public function __construct(UserRepository $users)
    {
        $this->users = $users;
    }

    public function execute(
        string $fname,
        string $lname,
        string $email,
        ?string $phone,
        string $role,
        string $passwordHash
    ): int {
        return $this->users->create(
            $fname, $lname, $email, $phone, $role, $passwordHash
        );
    }
}
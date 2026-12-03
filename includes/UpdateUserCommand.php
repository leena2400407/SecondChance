<?php

require_once __DIR__ . '/UserRepository.php';

final class UpdateUserCommand
{
    private UserRepository $users;

    public function __construct(UserRepository $users)
    {
        $this->users = $users;
    }

    public function execute(
        int $id,
        string $fname,
        string $lname,
        string $email,
        ?string $phone,
        string $role,
        ?string $passwordHash
    ): bool {
        return $this->users->update(
            $id,
            $fname,
            $lname,
            $email,
            $phone,
            $role,
            $passwordHash
        );
    }
}
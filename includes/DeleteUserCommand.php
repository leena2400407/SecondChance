<?php

require_once __DIR__ . '/UserRepository.php';

final class DeleteUserCommand
{
    private UserRepository $users;

    public function __construct(UserRepository $users)
    {
        $this->users = $users;
    }

    public function execute(int $id): bool
    {
        return $this->users->deleteStandardUser($id);
    }
}
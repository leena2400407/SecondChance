<?php

function isValidAdminUserEmail(string $email): bool
{
    return strlen($email) <= 255
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}
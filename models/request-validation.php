<?php

function requestInteger($value, int $minimum): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }

    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
    return $number === false ? null : $number;
}

function hasValidChatFieldTypes(array $input, array $textFields, array $integerFields): bool
{
    foreach ($textFields as $field) {
        if (array_key_exists($field, $input) && !is_string($input[$field])) {
            return false;
        }
    }

    foreach ($integerFields as $field => $minimum) {
        if (array_key_exists($field, $input) && requestInteger($input[$field], $minimum) === null) {
            return false;
        }
    }

    return true;
}

<?php

final class UserRepository
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    public function findAll(): array
    {
        $result = $this->conn->query(
            'SELECT id, fname, lname, email, phone, role, created_at
             FROM users
             ORDER BY id DESC'
        );

        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function update(
        int $id,
        string $fname,
        string $lname,
        string $email,
        ?string $phone,
        string $role,
        ?string $passwordHash
    ): bool {
        $statement = $this->conn->prepare(
            "UPDATE users
             SET fname = ?, lname = ?, email = ?, phone = ?,
                 role = IF(role = 'admin', 'admin', ?),
                 password = COALESCE(?, password)
             WHERE id = ?"
        );

        $statement->bind_param(
            'ssssssi',
            $fname,
            $lname,
            $email,
            $phone,
            $role,
            $passwordHash,
            $id
        );

        $statement->execute();

        return $statement->affected_rows > 0;
    }
    public function create(
    string $fname,
    string $lname,
    string $email,
    ?string $phone,
    string $role,
    string $passwordHash
): int {
    $statement = $this->conn->prepare(
        'INSERT INTO users (fname, lname, email, phone, role, password)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $statement->bind_param(
        'ssssss', $fname, $lname, $email, $phone, $role, $passwordHash
    );
    $statement->execute();

    return (int) $this->conn->insert_id;
}

public function deleteStandardUser(int $id): bool
{
    $statement = $this->conn->prepare(
        "DELETE FROM users WHERE id = ? AND role = 'user'"
    );
    $statement->bind_param('i', $id);
    $statement->execute();

    return $statement->affected_rows === 1;
}
    
    public function lockExisting(int $id): bool
    {
        $check = $this->conn->prepare(
            'SELECT id FROM users WHERE id = ? FOR UPDATE'
        );
        $check->bind_param('i', $id);
        $check->execute();
        $existing = $check->get_result()->fetch_assoc();
        $check->close();
        return $existing !== null && $existing !== false;
    }
}

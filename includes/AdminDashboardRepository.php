<?php

final class AdminDashboardRepository
{
    public function __construct(private mysqli $conn)
    {
    }

    public function findListings(): array
    {
        return $this->conn->query(
            "SELECT p.id, p.title, p.description, p.price, p.item_condition,
                    p.status, p.admin_hidden, p.accepts_cash, p.created_at,
                    COALESCE(c.name, 'Uncategorized') AS category,
                    CONCAT(u.fname, ' ', u.lname) AS seller
             FROM products AS p
             INNER JOIN users AS u ON u.id = p.seller_id
             LEFT JOIN categories AS c ON c.id = p.category_id
             ORDER BY p.id DESC"
        )->fetch_all(MYSQLI_ASSOC);
    }

    public function recordActivity(int $actorId, string $action, int $targetId): void
    {
        $statement = $this->conn->prepare(
            'INSERT INTO admin_activity (admin_id, action, target_id)
             VALUES (?, ?, ?)'
        );
        $statement->bind_param('isi', $actorId, $action, $targetId);
        $statement->execute();
    }
}

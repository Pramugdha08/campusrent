<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Database\Database;
use CampusRent\Models\Category;
use PDO;

/**
 * CategoryRepository — Member 2 (M3/M4 Categories).
 * SQL only. Implements the shared CategoryRepositoryInterface contract.
 */
class CategoryRepository implements CategoryRepositoryInterface
{
    private PDO $pdo;

    public function __construct(?Database $database = null)
    {
        $this->pdo = ($database ?? Database::getInstance())->getConnection();
    }

    /**
     * @return Category[]
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, name
             FROM categories
             ORDER BY name ASC, id ASC'
        );

        $categories = [];
        foreach ($stmt->fetchAll() as $row) {
            $categories[] = Category::fromArray($row);
        }

        return $categories;
    }

    public function findById(int $categoryId): ?Category
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name
             FROM categories
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $categoryId]);
        $row = $stmt->fetch();

        return $row !== false ? Category::fromArray($row) : null;
    }
}

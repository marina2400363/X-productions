<?php
namespace XP\Repositories;

trait Queries
{
    private function run(string $sql, array $values): \PDOStatement
    {
        $query = $this->pdo->prepare($sql);
        $query->execute($values);
        return $query;
    }
}

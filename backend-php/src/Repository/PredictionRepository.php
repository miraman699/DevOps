<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class PredictionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, int|float> $features
     * @param array<string, mixed> $response
     */
    public function save(int $userId, ?int $recordId, array $features, array $response): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO predictions (user_id, record_id, predicted_class, class_name, confidence, features, response)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $recordId,
            (int) ($response['predicted_class'] ?? 0),
            (string) ($response['class_name'] ?? ''),
            (float) ($response['confidence'] ?? 0),
            json_encode($features),
            json_encode($response),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.record_id, p.predicted_class, p.class_name, p.confidence, p.created_at, r.cover_type AS true_class
             FROM predictions p LEFT JOIN records r ON r.id = p.record_id
             WHERE p.user_id = ? ORDER BY p.id DESC LIMIT ' . $limit
        );
        $stmt->execute([$userId]);

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'record_id' => $row['record_id'] === null ? null : (int) $row['record_id'],
                'predicted_class' => (int) $row['predicted_class'],
                'class_name' => $row['class_name'],
                'confidence' => (float) $row['confidence'],
                'true_class' => $row['true_class'] === null ? null : (int) $row['true_class'],
                'correct' => $row['true_class'] === null ? null : ((int) $row['true_class'] === (int) $row['predicted_class']),
                'created_at' => $row['created_at'],
            ];
        }, $stmt->fetchAll());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM predictions WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'record_id' => $row['record_id'] === null ? null : (int) $row['record_id'],
            'features' => json_decode((string) $row['features'], true),
            'result' => json_decode((string) $row['response'], true),
            'created_at' => $row['created_at'],
        ];
    }

    public function total(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM predictions')->fetchColumn();
    }
}

<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\FeatureSchema;
use PDO;
use RuntimeException;

/**
 * Catalog of labelled forest plots taken from the UCI Covertype test split.
 */
final class RecordRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function count(?int $coverType = null): int
    {
        if ($coverType === null) {
            return (int) $this->pdo->query('SELECT COUNT(*) FROM records')->fetchColumn();
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM records WHERE cover_type = ?');
        $stmt->execute([$coverType]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(int $page, int $limit, ?int $coverType = null): array
    {
        $offset = ($page - 1) * $limit;
        $sql = 'SELECT id, wilderness_area, soil_type, elevation, cover_type FROM records';
        $params = [];
        if ($coverType !== null) {
            $sql .= ' WHERE cover_type = ?';
            $params[] = $coverType;
        }
        $sql .= ' ORDER BY id LIMIT ' . $limit . ' OFFSET ' . $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map([$this, 'present'], $stmt->fetchAll());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM records WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $record = $this->present($row);
        $record['features'] = json_decode((string) $row['features'], true);

        return $record;
    }

    /**
     * Load the seed CSV (54 features + Cover_Type + source row id) when the table is empty.
     */
    public function seedFromCsv(string $csvPath): int
    {
        if ($this->count() > 0 || !is_file($csvPath)) {
            return 0;
        }
        $handle = fopen($csvPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Cannot open $csvPath");
        }
        $header = fgetcsv($handle, escape: '\\');
        if (!is_array($header)) {
            fclose($handle);

            return 0;
        }
        $insert = $this->pdo->prepare(
            'INSERT INTO records (id, wilderness_area, soil_type, elevation, cover_type, features) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $n = 0;
        $this->pdo->beginTransaction();
        while (($line = fgetcsv($handle, escape: '\\')) !== false) {
            $row = array_combine($header, $line);
            $features = [];
            foreach (FeatureSchema::all() as $name) {
                $features[$name] = (int) $row[$name];
            }
            $wilderness = (int) array_search(1, array_values(array_intersect_key($features, array_flip(FeatureSchema::wilderness()))), true) + 1;
            $soil = (int) array_search(1, array_values(array_intersect_key($features, array_flip(FeatureSchema::soil()))), true) + 1;
            $insert->execute([(int) $row['Row_Id'], $wilderness, $soil, $features['Elevation'], (int) $row['Cover_Type'], json_encode($features)]);
            $n++;
        }
        $this->pdo->commit();
        fclose($handle);

        return $n;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        $cover = (int) $row['cover_type'];
        $wild = (int) $row['wilderness_area'];

        return [
            'id' => (int) $row['id'],
            'elevation' => (int) $row['elevation'],
            'wilderness_area' => $wild,
            'wilderness_name' => FeatureSchema::WILDERNESS_NAMES[$wild] ?? 'Unknown',
            'soil_type' => (int) $row['soil_type'],
            'cover_type' => $cover,
            'cover_name' => FeatureSchema::CLASS_NAMES[$cover] ?? 'Unknown',
        ];
    }
}

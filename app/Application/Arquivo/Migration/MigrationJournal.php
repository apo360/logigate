<?php

namespace App\Application\Arquivo\Migration;

use Generator;
use PDO;

final class MigrationJournal
{
    private PDO $pdo;

    public function __construct(string $path)
    {
        $this->pdo = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('PRAGMA synchronous = FULL');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS meta (name TEXT PRIMARY KEY, payload TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS objects (object_key TEXT PRIMARY KEY, payload TEXT NOT NULL, sha256 TEXT)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS refs (ref_id TEXT PRIMARY KEY, payload TEXT NOT NULL)');
    }

    public function get(string $name): mixed
    {
        $query = $this->pdo->prepare('SELECT payload FROM meta WHERE name = ?');
        $query->execute([$name]);
        $value = $query->fetchColumn();

        return $value === false ? null : json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }

    public function set(string $name, mixed $value): void
    {
        $this->pdo->prepare('INSERT OR REPLACE INTO meta (name, payload) VALUES (?, ?)')->execute([$name, json_encode($value, JSON_THROW_ON_ERROR)]);
    }

    public function addObject(array $object): void
    {
        $this->pdo->prepare('INSERT INTO objects (object_key, payload) VALUES (?, ?)')->execute([$object['key'], json_encode($object, JSON_THROW_ON_ERROR)]);
    }

    public function object(string $key): ?array
    {
        $query = $this->pdo->prepare('SELECT payload, sha256 FROM objects WHERE object_key = ?');
        $query->execute([$key]);
        $row = $query->fetch(PDO::FETCH_ASSOC);

        return $row ? json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR) + ['sha256' => $row['sha256']] : null;
    }

    public function objects(): Generator
    {
        $query = $this->pdo->query('SELECT payload, sha256 FROM objects ORDER BY object_key');
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            yield json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR) + ['sha256' => $row['sha256']];
        }
    }

    public function verified(string $key, string $hash): void
    {
        $this->pdo->prepare('UPDATE objects SET sha256 = ? WHERE object_key = ?')->execute([$hash, $key]);
    }

    public function addReference(array $reference): void
    {
        $id = $reference['table'].':'.$reference['id'].':'.$reference['column'];
        $this->pdo->prepare('INSERT INTO refs (ref_id, payload) VALUES (?, ?)')->execute([$id, json_encode($reference, JSON_THROW_ON_ERROR)]);
    }

    public function references(): array
    {
        return array_map(static fn ($value) => json_decode($value, true, 512, JSON_THROW_ON_ERROR),
            $this->pdo->query('SELECT payload FROM refs ORDER BY ref_id')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM objects')->fetchColumn();
    }

    public function export(string $path): void
    {
        $file = fopen($path, 'wb');
        if ($file === false) {
            throw new MigrationFailure('Não foi possível criar o relatório privado.');
        }
        try {
            $write = static function (array $record) use ($file): void {
                $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
                if (fwrite($file, $line) !== strlen($line)) {
                    throw new MigrationFailure('Falha ao gravar o relatório privado.');
                }
            };
            $write(['type' => 'summary', 'status' => $this->get('status'), 'binding' => $this->get('binding'),
                'objects' => $this->count(), 'bytes' => $this->get('bytes'), 'last_error' => $this->get('last_error'),
                'current_key' => $this->get('current_key')]);
            foreach ($this->objects() as $object) {
                $write(['type' => 'object'] + $object);
            }
            foreach ($this->references() as $ref) {
                $write(['type' => 'reference'] + $ref);
            }
        } finally {
            fclose($file);
        }
    }
}

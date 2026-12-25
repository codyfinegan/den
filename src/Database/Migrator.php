<?php

declare(strict_types=1);

namespace Den\Database;

use Psr\Clock\ClockInterface;
use Throwable;

final class Migrator
{
    public function __construct(
        private Database $db,
        private ClockInterface $clock,
    ) {
    }

    public function enableWal(): void
    {
        $mode = $this->db->query('PRAGMA journal_mode = WAL')->fetchColumn();
        if ($mode !== 'wal') {
            throw new \RuntimeException('Failed to enable WAL (journal_mode=' . $mode . ')');
        }
    }

    /**
     * Applies each source's unapplied `.sql` files, in order, one transaction per file.
     *
     * @param array<string, string> $sources source name => directory
     * @return list<string> the files applied, as "source/file"
     * @throws Throwable
     */
    public function migrate(array $sources): array
    {
        $this->createMigrationsTable();
        $applied = [];

        foreach ($sources as $sourceName => $source) {
            if (!is_dir($source)) {
                throw new \InvalidArgumentException(
                    sprintf('Migration source "%s" is not a directory: %s', $sourceName, $source)
                );
            }
            $glob = glob($source . '/*.sql') ?: [];
            foreach ($glob as $file) {
                $baseFile = basename($file);
                $ran = $this->db->transaction(function () use ($sourceName, $file, $baseFile): bool {
                    if ($this->migrationExists($sourceName, $baseFile)) {
                        return false;
                    }
                    $contents = trim((string)file_get_contents($file));
                    if ($contents === '') {
                        throw new \InvalidArgumentException(
                            sprintf('Migration "%s/%s" is empty or unreadable', $sourceName, $baseFile)
                        );
                    }
                    try {
                        $this->db->exec($contents);
                        $this->createMigration($sourceName, $baseFile);
                    } catch (\PDOException $e) {
                        throw new \RuntimeException("Migration failed in $sourceName/$baseFile", previous: $e);
                    }

                    return true;
                });
                if ($ran) {
                    $applied[] = $sourceName . '/' . $baseFile;
                }
            }
        }

        return $applied;
    }

    private function createMigrationsTable(): void
    {
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS migrations (
                    source TEXT NOT NULL, 
                    name TEXT NOT NULL, 
                    applied_at INTEGER NOT NULL, 
                    PRIMARY KEY (source, name)
                  ) STRICT"
        );
    }

    private function migrationExists(string $source, string $name): bool
    {
        $statement = $this->db->prepare(
            "SELECT EXISTS (SELECT 1 FROM migrations WHERE source = :source AND name = :name)"
        );
        $statement->execute(['source' => $source, 'name' => $name]);
        return (bool)$statement->fetchColumn();
    }

    private function createMigration(string $source, string $name): void
    {
        $statement = $this->db->prepare(
            "INSERT INTO migrations (source, name, applied_at) VALUES (:source, :name, :applied_at)"
        );
        $statement->execute([
            'source' => $source,
            'name' => $name,
            'applied_at' => $this->clock->now()->getTimestamp()
        ]);
    }
}

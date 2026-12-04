<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Database;

use SweetnLeo\Den\Console\Command;
use SweetnLeo\Den\Console\Output;

/**
 * `migrate`: switches the database to WAL, then applies the `den.migrations` sources in order and
 * the app's own migrations directory last. A failing migration propagates; the runner reports it.
 */
final readonly class MigrateCommand implements Command
{
    /**
     * @param array<string, string> $sources source name => directory, from `den.migrations`
     * @param string $appDir the app's migrations directory, `<base dir>/migrations` by default
     * @param string $appSource the source name the app's directory is recorded under
     */
    public function __construct(
        private Migrator $migrator,
        private array $sources,
        private string $appDir,
        private string $appSource = 'app',
    ) {
    }

    public static function name(): string
    {
        return 'migrate';
    }

    public static function description(): string
    {
        return "Apply Den's and the app's database migrations";
    }

    public function run(array $args, Output $output): int
    {
        if ($args !== []) {
            $output->error('migrate takes no arguments');

            return self::FAILURE;
        }

        try {
            $this->migrator->enableWal();
        } catch (\RuntimeException $e) {
            $output->error($e->getMessage());

            return self::FAILURE;
        }

        $sources = $this->sources;
        // An app with no migrations folder is fine; added after the list, so it always runs last.
        if (is_dir($this->appDir)) {
            unset($sources[$this->appSource]);
            $sources[$this->appSource] = $this->appDir;
        } else {
            $output->line(sprintf('No app migrations at %s, skipping.', $this->appDir));
        }

        $applied = $this->migrator->migrate($sources);

        if ($applied === []) {
            $output->line('Nothing to migrate.');
        }
        foreach ($applied as $file) {
            $output->line('Applied ' . $file);
        }

        return self::SUCCESS;
    }
}

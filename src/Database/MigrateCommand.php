<?php

declare(strict_types=1);

namespace Den\Database;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `migrate`: switches the database to WAL, then applies the `den.migrations` sources in order and
 * the app's own migrations directory last. A failing migration propagates; the console application reports it.
 */
#[AsCommand(name: 'migrate', description: 'Apply Den\'s and the app\'s database migrations')]
final class MigrateCommand extends Command
{
    /**
     * @param array<string, string> $sources source name => directory, from `den.migrations`
     * @param string $appDir the app's migrations directory, `<base dir>/migrations` by default
     * @param string $appSource the source name the app's directory is recorded under
     */
    public function __construct(
        private readonly Migrator $migrator,
        private readonly array $sources,
        private readonly string $appDir,
        private readonly string $appSource = 'app',
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->migrator->enableWal();
        $sources = $this->sources;
        // An app with no migrations folder is fine; added after the list, so it always runs last.
        if (is_dir($this->appDir)) {
            unset($sources[$this->appSource]);
            $sources[$this->appSource] = $this->appDir;
        } else {
            $output->writeln(sprintf('No app migrations at %s, skipping.', $this->appDir));
        }

        $applied = $this->migrator->migrate($sources);

        if ($applied === []) {
            $output->writeln('Nothing to migrate.');
        }
        foreach ($applied as $file) {
            $output->writeln('Applied ' . $file);
        }

        return self::SUCCESS;
    }
}

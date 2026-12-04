<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Console;

use LogicException;
use Psr\Container\ContainerInterface;

/**
 * Picks a command by the first argument and runs it. Commands come from the `den.commands`
 * container entry, which apps extend with \DI\add(); only the one being run is built.
 */
final readonly class Runner
{
    private const string NAME_PATTERN = '/^[a-z][a-z0-9-]*(:[a-z][a-z0-9-]*)*$/';

    /** @var array<string, class-string<Command>> command name => class, sorted by name */
    private array $map;

    /**
     * @param list<class-string<Command>> $commands
     */
    public function __construct(
        private ContainerInterface $container,
        array $commands,
    ) {
        $map = [];
        foreach ($commands as $class) {
            if (!is_subclass_of($class, Command::class)) {
                throw new LogicException(sprintf('%s does not implement %s', $class, Command::class));
            }
            $name = $class::name();
            if (preg_match(self::NAME_PATTERN, $name) !== 1) {
                throw new LogicException(sprintf('%s has an invalid command name "%s"', $class, $name));
            }
            if (isset($map[$name])) {
                throw new LogicException(sprintf('%s and %s are both named "%s"', $map[$name], $class, $name));
            }
            $map[$name] = $class;
        }
        ksort($map);
        $this->map = $map;
    }

    /**
     * @param list<string> $args the arguments after the script name
     */
    public function run(array $args, Output $output): int
    {
        $name = $args[0] ?? null;

        if ($name === null) {
            $this->listCommands($output);

            return Command::FAILURE;
        }

        $class = $this->map[$name] ?? null;
        if ($class === null) {
            $output->error(sprintf('Unknown command "%s"', $name));
            $output->error('');
            $this->listCommands($output);

            return Command::FAILURE;
        }

        try {
            /** @var Command $command */
            $command = $this->container->get($class);
            $code = $command->run(array_slice($args, 1), $output);
        } catch (\Throwable $e) {
            $output->error(sprintf(
                '%s failed: %s: %s (%s:%d)',
                $name,
                $e::class,
                $e->getMessage(),
                $e->getFile(),
                $e->getLine(),
            ));

            return Command::FAILURE;
        }

        // The shell only sees the low 8 bits: 256 would read as success.
        if ($code < 0 || $code > 255) {
            $output->error(sprintf('%s returned exit code %d, which is out of range', $name, $code));

            return Command::FAILURE;
        }

        return $code;
    }

    private function listCommands(Output $output): void
    {
        $output->line('Usage: bin/console.php <command> [arguments]');
        $output->line('');

        if ($this->map === []) {
            $output->line('No commands are registered.');

            return;
        }

        $output->line('Commands:');
        $width = max(array_map(strlen(...), array_keys($this->map)));
        foreach ($this->map as $name => $class) {
            $output->line('  ' . str_pad($name, $width) . '  ' . $class::description());
        }
    }
}

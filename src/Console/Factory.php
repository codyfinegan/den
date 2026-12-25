<?php

declare(strict_types=1);

namespace Den\Console;

use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;

final class Factory
{
    /**
     * @param list<class-string<Command>> $commands
     */
    public static function create(ContainerInterface $container, array $commands): Application
    {
        $classed = [];
        $factories = [];

        foreach ($commands as $command) {
            if (!is_subclass_of($command, Command::class)) {
                throw new \LogicException("Command `{$command}` must extend Command.");
            }

            $reflection = new \ReflectionClass($command);
            $asCommand = $reflection->getAttributes(AsCommand::class);
            if (empty($asCommand)) {
                throw new \LogicException("Command `{$command}` is missing #[AsCommand].");
            }

            /** @var AsCommand $commandInstance */
            $commandInstance = $asCommand[0]->newInstance();
            $name = $commandInstance->name;

            if (isset($classed[$name])) {
                throw new \LogicException("Command `{$name}` already exists, in {$command} and {$classed[$name]}.");
            }
            $classed[$name] = $command;
            $factories[$name] = fn () => new LazyCommand(
                $name,
                [],
                $commandInstance->description ?? '',
                false,
                fn () => $container->get($command)
            );
        }

        $application = new Application();
        $application->setCommandLoader(new FactoryCommandLoader($factories));

        return $application;
    }
}

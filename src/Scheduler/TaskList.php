<?php

declare(strict_types=1);

namespace Den\Scheduler;

use LogicException;

/**
 * The `den.tasks` entry, checked once: every class is a Task, names follow the
 * rule (lowercase words of letters, digits and dashes, separated by :) and
 * are unique. Keeps registration order, which is the order tasks run in.
 */
final readonly class TaskList
{
    private const string NAME_PATTERN = '/^[a-z][a-z0-9-]*(:[a-z][a-z0-9-]*)*$/';

    /** @var array<string, class-string<Task>> task name => class */
    private array $tasks;

    /**
     * @param list<class-string<Task>> $tasks
     */
    public function __construct(array $tasks)
    {
        $byName = [];
        foreach ($tasks as $class) {
            if (!is_subclass_of($class, Task::class)) {
                throw new LogicException(sprintf('%s does not implement %s', $class, Task::class));
            }
            $name = $class::name();
            if (preg_match(self::NAME_PATTERN, $name) !== 1) {
                throw new LogicException(sprintf('%s has an invalid task name "%s"', $class, $name));
            }
            if (isset($byName[$name])) {
                throw new LogicException(sprintf('%s and %s are both named "%s"', $byName[$name], $class, $name));
            }
            $byName[$name] = $class;
        }
        $this->tasks = $byName;
    }

    /**
     * @return array<string, class-string<Task>> task name => class, in registration order
     */
    public function all(): array
    {
        return $this->tasks;
    }
}

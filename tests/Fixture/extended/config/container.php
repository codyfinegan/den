<?php

use Tests\Support\Commands\EchoCommand;
use Tests\Support\Tasks\HourlyTask;

return [
    'pages.title' => 'App title',
    'den.commands' => \DI\add([EchoCommand::class]),
    'den.tasks' => \DI\add([HourlyTask::class]),
];

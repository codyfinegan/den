<?php

use Tests\Support\Pages\CountCommand;
use Tests\Support\Pages\PageController;
use Tests\Support\Pages\TidyTask;
use Tests\Support\Pages\TitleMiddleware;

return [
    // The fixture app overrides the title and leaves the footer alone.
    'pages.title' => 'Extension title',
    'pages.footer' => 'Extension footer',
    PageController::class => \DI\autowire()->constructorParameter('footer', \DI\get('pages.footer')),
    TitleMiddleware::class => \DI\autowire()->constructorParameter('title', \DI\get('pages.title')),

    // \DI\add() matters: a plain array would replace Den's own commands, tasks and migrations.
    'den.commands' => \DI\add([CountCommand::class]),
    'den.tasks' => \DI\add([TidyTask::class]),
    'den.migrations' => \DI\add(['pages' => __DIR__ . '/../migrations']),
];

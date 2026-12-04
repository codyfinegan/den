<?php

use SweetnLeo\Den\Security\Http\SignedLinkMiddleware;
use Tests\Support\Commands\EchoCommand;
use Tests\Support\Commands\ExitCodeCommand;
use Tests\Support\Commands\ExplodingCommand;
use Tests\Support\Commands\UnbuildableCommand;

// Den's own bindings apply (IdentitySessionResponder included). TestCase binds SubjectKeys.
return [
    // One named middleware per signed-link scope; routes use these names with lazyMiddleware().
    'signed-link.feed' => \DI\autowire(SignedLinkMiddleware::class)
        ->constructorParameter('scope', 'feed'),
    'signed-link.rsvp' => \DI\autowire(SignedLinkMiddleware::class)
        ->constructorParameter('scope', 'rsvp:session:')
        ->constructorParameter('prefix', true),

    // Added to Den's den.commands list, the way an app registers its own commands.
    'den.commands' => \DI\add([
        EchoCommand::class,
        ExitCodeCommand::class,
        ExplodingCommand::class,
        UnbuildableCommand::class,
    ]),
];

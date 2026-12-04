<?php

use SweetnLeo\Den\Security\Http\SignedLinkMiddleware;

// Den's own bindings apply (IdentitySessionResponder included). TestCase binds SubjectKeys.
return [
    // One named middleware per signed-link scope; routes use these names with lazyMiddleware().
    'signed-link.feed' => \DI\autowire(SignedLinkMiddleware::class)
        ->constructorParameter('scope', 'feed'),
    'signed-link.rsvp' => \DI\autowire(SignedLinkMiddleware::class)
        ->constructorParameter('scope', 'rsvp:session:')
        ->constructorParameter('prefix', true),
];

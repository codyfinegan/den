<?php

declare(strict_types=1);

// Auth, Mail, Storage and Security are optional: an app should be able to use Den's core without them.
arch('Den core does not depend on Den auth, mail, storage or security')
    ->expect([
        'Den\App',
        'Den\Config',
        'Den\Env',
        'Den\Kernel',
        'Den\Database',
        'Den\Http',
        'Den\Clock',
        'Den\Console',
        'Den\Scheduler',
    ])
    ->not->toUse(['Den\Auth', 'Den\Mail', 'Den\Security', 'Den\Storage']);

arch('Runtime code does not use testing helpers')
    ->expect(['Den\*'])
    ->not->toUse('Den\Testing');

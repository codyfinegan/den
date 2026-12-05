<?php

declare(strict_types=1);

// Auth, Mail and Security are optional: an app should be able to use Den's core without them.
arch('Den core does not depend on Den auth, mail or security')
    ->expect([
        'SweetnLeo\Den\App',
        'SweetnLeo\Den\Config',
        'SweetnLeo\Den\Env',
        'SweetnLeo\Den\Kernel',
        'SweetnLeo\Den\Database',
        'SweetnLeo\Den\Http',
        'SweetnLeo\Den\Clock',
        'SweetnLeo\Den\Console',
        'SweetnLeo\Den\Scheduler',
    ])
    ->not->toUse(['SweetnLeo\Den\Auth', 'SweetnLeo\Den\Mail', 'SweetnLeo\Den\Security']);

arch('Runtime code does not use testing helpers')
    ->expect(['SweetnLeo\Den\*'])
    ->not->toUse('SweetnLeo\Den\Testing');

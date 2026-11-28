<?php

declare(strict_types=1);

// Auth is optional: an app should be able to use Den's core without it.
arch('Den core does not depend on Den auth')
    ->expect([
        'SweetnLeo\Den\App',
        'SweetnLeo\Den\Config',
        'SweetnLeo\Den\Env',
        'SweetnLeo\Den\Kernel',
        'SweetnLeo\Den\Database',
        'SweetnLeo\Den\Http',
    ])
    ->not->toUse('SweetnLeo\Den\Auth');

arch('Runtime code does not use testing helpers')
    ->expect(['SweetnLeo\Den\*'])
    ->not->toUse('SweetnLeo\Den\Testing');

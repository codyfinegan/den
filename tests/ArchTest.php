<?php

declare(strict_types=1);

// Auth & Mail are optional: an app should be able to use Den's core without them.
arch('Den core does not depend on Den auth or mail')
    ->expect([
        'SweetnLeo\Den\App',
        'SweetnLeo\Den\Config',
        'SweetnLeo\Den\Env',
        'SweetnLeo\Den\Kernel',
        'SweetnLeo\Den\Database',
        'SweetnLeo\Den\Http',
        'SweetnLeo\Den\Clock',
    ])
    ->not->toUse(['SweetnLeo\Den\Auth', 'SweetnLeo\Den\Mail']);

arch('Runtime code does not use testing helpers')
    ->expect(['SweetnLeo\Den\*'])
    ->not->toUse('SweetnLeo\Den\Testing');

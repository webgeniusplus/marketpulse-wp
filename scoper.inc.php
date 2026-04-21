<?php

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

return [
    'prefix' => 'BizGrowHubVendor',

    'finders' => [
        Finder::create()
            ->files()
            ->in('vendor')
            ->name('*.php')
            ->exclude(['Tests', 'tests', 'docs', 'doc', 'examples']),
    ],

    'patchers' => [],

    'exclude-namespaces' => ['BizGrowHub'],

    'expose-global-constants' => true,
    'expose-global-functions' => true,
    'expose-global-classes'   => true,
];

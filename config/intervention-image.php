<?php

use Intervention\Image\Drivers\Gd\Driver;

return [
    // GD ya está disponible en PHP local; la librería centraliza su manejo.
    'driver' => Driver::class,

    'options' => [
        'autoOrientation' => true,
        'decodeAnimation' => false,
        'backgroundColor' => 'ffffff',
        'strip' => true,
    ],
];

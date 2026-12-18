<?php
declare(strict_types=1);

return [
    'saisons' => [
        ['coeff' => 150, 'ranges' => [['07-15', '09-15'], ['12-15', '12-31'], ['01-01', '01-05']]],
        ['coeff' => 120, 'ranges' => [['05-01', '07-14'], ['09-16', '11-30']]],
        ['coeff' => 100, 'ranges' => [['01-06', '04-30'], ['12-01', '12-14']]],
    ],
    'weekend' => [
        'jours' => [5, 6],
        'coeff' => 120,
        'defaut' => 100,
    ],
    'sejour_min' => [
        'fetes_ranges' => [['12-24', '12-31'], ['01-01', '01-01']],
        'fetes_nuits' => 5,
        'haute_saison_nuits' => 3,
        'defaut_nuits' => 1,
    ],
];
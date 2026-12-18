<?php
declare(strict_types=1);

namespace Bungalows;

final class TarifNuits
{
    private static ?array $config = null;

    private static function config(): array
    {
        if (self::$config === null) {
            self::$config = require __DIR__ . '/../config/tarifs.php';
        }
        return self::$config;
    }

    public static function coeffSaison(string $nuit): int
    {
        $mj = substr($nuit, 5); // "MM-JJ"

        foreach (self::config()['saisons'] as $saison) {
            foreach ($saison['ranges'] as [$debut, $fin]) {
                if ($mj >= $debut && $mj <= $fin) {
                    return (int) $saison['coeff'];
                }
            }
        }

        return 100;
    }
}
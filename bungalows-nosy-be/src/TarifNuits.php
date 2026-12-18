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

    public static function coeffWeekend(string $nuit): int
    {
        $cfg = self::config()['weekend'];
        $jourSemaine = (int) Dates::lire($nuit)->format('N');

        return in_array($jourSemaine, $cfg['jours'], true)
            ? (int) $cfg['coeff']
            : (int) $cfg['defaut'];
    }

    public static function prixNuit(int $prixBase, string $nuit): int
    {
        $saison = self::coeffSaison($nuit);
        $weekend = self::coeffWeekend($nuit);

        return intdiv($prixBase * $saison * $weekend + 5000, 10000);
    }

    public static function detailNuits(int $prixBase, string $arrivee, string $depart): array
    {
        $detail = [];
        foreach (Dates::nuits($arrivee, $depart) as $nuit) {
            $detail[] = [
                'nuit' => $nuit,
                'prix' => self::prixNuit($prixBase, $nuit),
            ];
        }
        return $detail;
    }
}
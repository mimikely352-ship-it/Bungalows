<?php
declare(strict_types=1);

namespace Bungalows;

final class ValidateurDemande
{
    public static function validerR1(string $arrivee, string $depart, string $dateDuJour): array
    {
        if (!self::estDate($arrivee) || !self::estDate($depart)) {
            return ['Dates invalides (format AAAA-MM-JJ attendu).'];
        }

        $erreurs = [];
        if ($arrivee < $dateDuJour) {
            $erreurs[] = 'Arrivée dans le passé.';
        }
        if ($depart <= $arrivee) {
            $erreurs[] = 'Départ pas après l\'arrivée.';
        }

        return $erreurs;
    }

    public static function estDate(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }


    public static function validerR3(int $adultes, int $enfants, int $capacite): array
    {
        $places = $adultes + intdiv($enfants + 1, 2);

        if ($places > $capacite) {
            return ["Capacité dépassée ($places places pour $capacite)."];
        }

        return [];
    }

    public static function validerR4(int $adultes, int $nbNuits): array
    {
        $erreurs = [];

        if ($adultes < 1) {
            $erreurs[] = 'Il faut au moins un adulte.';
        }

        if ($nbNuits > 30) {
            $erreurs[] = 'Un séjour dure 30 nuits au plus.';
        }

        return $erreurs;
    }
}
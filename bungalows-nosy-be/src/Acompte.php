<?php
declare(strict_types=1);

namespace Bungalows;

final class Acompte
{
    private const POURCENTAGE = 30;
    private const ARRONDI = 1000;
    private const JOURS_AVANT_NET_ENTIER = 7;

    public static function calculAcompte(int $net, string $arrivee, string $jour): int
    {
        if (Dates::ecartJours($jour, $arrivee) < self::JOURS_AVANT_NET_ENTIER) {
            return $net;
        }

        $diviseur = 100 * self::ARRONDI; // = 100 000
        $acompte = intdiv($net * self::POURCENTAGE + $diviseur - 1, $diviseur) * self::ARRONDI;

        return min($acompte, $net);
    }
}
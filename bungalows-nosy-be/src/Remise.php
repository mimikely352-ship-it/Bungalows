<?php
declare(strict_types=1);

namespace Bungalows;

final class Remises
{
    public static function calculNuits(string $arrivee, string $depart): int
    {
        return count(Dates::nuits($arrivee, $depart));
    }

    public static function getRemise(string $arrivee, string $depart): int
    {
        $nuits = self::calculNuits($arrivee, $depart);

        if ($nuits >= 14) {
            return 15;
        }
        if ($nuits >= 7) {
            return 10;
        }
        return 0;
    }
}
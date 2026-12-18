<?php
declare(strict_types=1);

namespace Bungalows;

final class Remises
{
    /** Nombre de nuits d'un séjour : le jour du départ n'est pas une nuit. */
    public static function calculNuits(string $arrivee, string $depart): int
    {
        return count(Dates::nuits($arrivee, $depart));
    }

    /** R8 : pourcentage de remise de longue durée d'un séjour. */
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
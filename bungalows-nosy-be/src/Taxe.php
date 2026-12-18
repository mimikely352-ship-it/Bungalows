<?php
declare(strict_types=1);

namespace Bungalows;

final class Taxe
{
    private const TAXE_PAR_ADULTE_ET_NUIT = 2000;
    private const NUITS_TAXABLES_MAX = 7;

    public static function calculTaxe(string $arrivee, string $depart, int $adultes): int
    {
        $nbNuits = Remises::calculNuits($arrivee, $depart);
        $nuitsTaxables = min($nbNuits, self::NUITS_TAXABLES_MAX);

        return self::TAXE_PAR_ADULTE_ET_NUIT * $adultes * $nuitsTaxables;
    }
}
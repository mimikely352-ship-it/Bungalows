<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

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

    public static function sejoursTermines(PDO $db, string $email, string $jour): int
    {
        $st = $db->prepare(
            "SELECT COUNT(*) FROM reservation
             WHERE LOWER(TRIM(email)) = :email
               AND statut = 'CONFIRMEE'
               AND depart <= :jour"
        );
        $st->execute([
            ':email' => strtolower(trim($email)),
            ':jour' => $jour,
        ]);
        return (int) $st->fetchColumn();
    }

    public static function contientHauteSaison(string $arrivee, string $depart): bool
    {
        foreach (Dates::nuits($arrivee, $depart) as $nuit) {
            if (TarifNuits::aHauteSaison([$nuit])) {
                return true;
            }
        }
        return false;
    }

    public static function getRemiseFidelite(PDO $db, string $email, string $arrivee, string $depart, string $jour): int
    {
        if (self::contientHauteSaison($arrivee, $depart)) {
            return 0;
        }

        $termines = self::sejoursTermines($db, $email, $jour);
        if ($termines >= 5) {
            return 8;
        }
        if ($termines >= 2) {
            return 5;
        }
        return 0;
    }

    public static function choisirRemise(PDO $db, string $email, string $arrivee, string $depart, string $jour): array
    {
        $duree = self::getRemise($arrivee, $depart);
        $fidelite = self::getRemiseFidelite($db, $email, $arrivee, $depart, $jour);

        if ($duree === 0 && $fidelite === 0) {
            return ['type' => 'aucune', 'pourcentage' => 0];
        }
        if ($duree >= $fidelite) {
            return ['type' => 'longue durée', 'pourcentage' => $duree];
        }
        return ['type' => 'fidélité', 'pourcentage' => $fidelite];
    }

    public static function montantRemise(int $sousTotal, int $pourcentage): int
    {
        return intdiv($sousTotal * $pourcentage + 50, 100);
    }
}

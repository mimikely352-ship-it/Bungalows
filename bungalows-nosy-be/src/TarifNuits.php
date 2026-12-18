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


    private static function dansPlages(string $mj, array $ranges): bool
    {
        foreach ($ranges as [$debut, $fin]) {
            if ($mj >= $debut && $mj <= $fin) {
                return true;
            }
        }
        return false;
    }

    public static function aHauteSaison(array $nuits): bool
    {
        foreach ($nuits as $nuit) {
            if (self::coeffSaison($nuit) === 150) {
                return true;
            }
        }
        return false;
    }

    public static function validerR7(string $arrivee, string $depart): array
    {
        $cfg = self::config()['sejour_min'];
        $nuits = Dates::nuits($arrivee, $depart);
        $nbNuits = count($nuits);
        $min = (int) $cfg['defaut_nuits'];

        foreach ($nuits as $nuit) {
            $mj = substr($nuit, 5);
            if (self::dansPlages($mj, $cfg['fetes_ranges'])) {
                $min = (int) $cfg['fetes_nuits'];
                break;
            }
            if (self::coeffSaison($nuit) === 150) {
                $min = max($min, (int) $cfg['haute_saison_nuits']);
            }
        }

        if ($nbNuits < $min) {
            return ["Séjour minimal non respecté ($min nuits minimum pour cette période)."];
        }
        return [];
    }

    public static function calculerAnnulation(
        int $net,
        int $verse,
        string $arrivee,
        string $depart,
        string $dateAnnulation
    ): array {
        $joursAvant = Dates::ecartJours($dateAnnulation, $arrivee);
        $joursAvantDepart = Dates::ecartJours($dateAnnulation, $depart);

        if ($joursAvantDepart <= 0) {
            return ['ok' => false, 'erreur' => 'Annulation refusée : séjour déjà terminé.'];
        }

        $hauteArrivee = self::coeffSaison($arrivee) === 150;
        $facteur = $hauteArrivee ? 2 : 1;

        $taux = 100;
        foreach (self::config()['r13']['paliers'] as $palier) {
            $seuil = (int) $palier['min_jours'] * $facteur;
            if ($joursAvant >= $seuil) {
                $taux = (int) ($hauteArrivee ? $palier['haute_pct'] : $palier['normal_pct']);
                break;
            }
        }

        $penalite = intdiv($net * $taux + 50, 100);
        $remboursement = max(0, $verse - $penalite);
        $resteDu = max(0, $penalite - $verse);

        return [
            'ok' => true,
            'jours_avant' => $joursAvant,
            'haute_saison' => $hauteArrivee,
            'taux_pct' => $taux,
            'penalite' => $penalite,
            'remboursement' => $remboursement,
            'reste_du' => $resteDu,
        ];
    }
}
<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

/**
 * Devis complet d'un séjour (R5 à R12). Suppose que la demande est déjà valide,
 * disponible et conforme au séjour minimal (contrôles faits avant, dans la route).
 */
final class Devis
{
    /**
     * Calcule le devis.
     * $demande : tableau renvoyé par demande() dans public/index.php.
     * Ordre de calcul : nuits -> prix de chaque nuit -> sous-total -> remise -> net -> taxe -> total -> acompte.
     */
    public static function calculer(PDO $db, array $demande, int $prixBase, string $jour): array
    {
        $arrivee = $demande['arrivee'];
        $depart = $demande['depart'];

        // Prix de chaque nuit (R5, R6 : travail de A) et sous-total
        $detail = [];
        $sousTotal = 0;
        foreach (TarifNuits::detailNuits($prixBase, $arrivee, $depart) as $nuit) {
            $detail[] = [$nuit['nuit'], $nuit['prix']];   // paires [nuit, prix] attendues par la page
            $sousTotal += $nuit['prix'];
        }

        // Remise : la plus forte entre durée (R8) et fidélité (R9), sans cumul (R10)
        $remise = Remises::choisirRemise($db, $demande['email'], $arrivee, $depart, $jour);
        $montantRemise = Remises::montantRemise($sousTotal, $remise['pourcentage']);

        $net = $sousTotal - $montantRemise;
        $taxe = Taxe::calculTaxe($arrivee, $depart, (int) $demande['adultes']);   // R11
        $acompte = Acompte::calculAcompte($net, $arrivee, $jour);                 // R12

        return [
            'nuits' => count($detail),
            'sousTotal' => $sousTotal,
            'remiseType' => $remise['type'],
            'remisePourcentage' => $remise['pourcentage'],
            'remiseMontant' => $montantRemise,
            'net' => $net,
            'taxe' => $taxe,
            'total' => $net + $taxe,
            'acompte' => $acompte,
            'detail' => $detail,
        ];
    }

    /**
     * Lignes [libellé, valeur] affichées par la page.
     * Les montants sont des entiers (la page ajoute « Ar »), le reste est du texte.
     */
    public static function lignes(array $d): array
    {
        $libelleRemise = $d['remisePourcentage'] > 0
            ? 'Remise : ' . $d['remiseType'] . ' ' . $d['remisePourcentage'] . ' %'
            : 'Remise';

        return [
            ['Nombre de nuits', (string) $d['nuits']],
            ['Sous-total des nuits', $d['sousTotal']],
            [$libelleRemise, $d['remisePourcentage'] > 0 ? $d['remiseMontant'] : 'aucune'],
            ['Net (nuits après remise)', $d['net']],
            ['Taxe de séjour (payée sur place)', $d['taxe']],
            ['Total (net + taxe)', $d['total']],
            ['Acompte (payé en ligne)', $d['acompte']],
        ];
    }
}
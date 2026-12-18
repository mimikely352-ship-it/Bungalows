<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

/**
 * Devis complet d'un séjour (R5 à R12).
 */
final class Devis
{
    public static function calculer(PDO $db, array $demande, int $prixBase, string $jour): array
    {
        $arrivee = $demande['arrivee'];
        $depart = $demande['depart'];

        $detail = [];
        $sousTotal = 0;
        foreach (TarifNuits::detailNuits($prixBase, $arrivee, $depart) as $nuit) {
            $detail[] = [$nuit['nuit'], $nuit['prix']];
            $sousTotal += $nuit['prix'];
        }

        $remise = Remises::choisirRemise($db, $demande['email'], $arrivee, $depart, $jour);
        $montantRemise = Remises::montantRemise($sousTotal, $remise['pourcentage']);

        $net = $sousTotal - $montantRemise;
        $taxe = Taxe::calculTaxe($arrivee, $depart, (int) $demande['adultes']);
        $acompte = Acompte::calculAcompte($net, $arrivee, $jour);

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

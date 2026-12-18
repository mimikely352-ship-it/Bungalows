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

    /**
     * R9 : compte en base le nombre de séjours terminés du client
     * à partir de son courriel et de la date du jour.
     */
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
```[cite: 7]

---

### 2. `src/Devis.php`

```php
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

        // Prix de chaque nuit (R5, R6) et sous-total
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
```[cite: 5]

---

### 3. À brancher dans `public/index.php` (route du devis)

```php
$devis = \Bungalows\Devis::calculer($db, $demande, (int) $bungalow['prix_base'], $jour);
$lignes = \Bungalows\Devis::lignes($devis);
$detail = $devis['detail'];

Flight::render('accueil', [
    // ... tes autres variables existantes (bungalows, demande, erreurs, etc.)
    'devis' => $devis,
    'lignes' => $lignes,
    'detail' => $detail,
]);
<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;
use PDOException;

final class Reservation
{
    /**
     * @param array  $saisie ['id_bungalow','nom_client','email','arrivee','depart','adultes','enfants']
     * @param string $jour   date du jour (AAAA-MM-JJ), passée en paramètre
     * @return array ['ok' => bool, 'erreurs' => string[], 'id' => ?int, 'devis' => ?array]
     */
    public static function reserver(PDO $db, array $saisie, string $jour): array
    {
               $erreurs = ValidateurDemande::validerR1($saisie['arrivee'], $saisie['depart'], $jour);
        if ($erreurs !== []) {
            return self::refus($erreurs);
        }

        $st = $db->prepare('SELECT * FROM bungalow WHERE id = :id');
        $st->execute([':id' => $saisie['id_bungalow']]);
        $bungalow = $st->fetch();
        if (!$bungalow) {
            return self::refus(['Bungalow inexistant.']);
        }

        $nbNuits = Dates::ecartJours($saisie['arrivee'], $saisie['depart']);
        $erreurs = array_merge(
            ValidateurDemande::validerR4($saisie['adultes'], $nbNuits),
            ValidateurDemande::validerR3($saisie['adultes'], $saisie['enfants'], (int) $bungalow['capacite']),
            TarifNuits::validerR7($saisie['arrivee'], $saisie['depart'])
        );
        if ($erreurs !== []) {
            return self::refus($erreurs);
        }

        try {
            $db->exec('BEGIN IMMEDIATE');
        } catch (PDOException $e) {
            if (self::estVerrouille($e)) {
                return self::refus(['Une autre réservation est en cours d\'enregistrement. Réessayez dans un instant.']);
            }
            throw $e;
        }

        
        $valide = false;
        try {
            if (!(new Disponibilite($db))->__EstLibre($saisie['id_bungalow'], $saisie['arrivee'], $saisie['depart'])) {
                return self::refus(['Bungalow indisponible sur cette période.']);
            }

            $devis = Devis::calculer($db, $saisie, (int) $bungalow['prix_base'], $jour);

            $ins = $db->prepare(
                "INSERT INTO reservation
                   (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants,
                    statut, net, taxe, verse, cree_le)
                 VALUES
                   (:b, :nom, :email, :arrivee, :depart, :adultes, :enfants,
                    'CONFIRMEE', :net, :taxe, :verse, :cree)"
            );
            $ins->execute([
                ':b' => $saisie['id_bungalow'],
                ':nom' => $saisie['nom_client'],
                ':email' => $saisie['email'],
                ':arrivee' => $saisie['arrivee'],
                ':depart' => $saisie['depart'],
                ':adultes' => $saisie['adultes'],
                ':enfants' => $saisie['enfants'],
                ':net' => $devis['net'],
                ':taxe' => $devis['taxe'],
                ':verse' => $devis['acompte'],   // l'acompte est la somme versée
                ':cree' => $jour,
            ]);
            $id = (int) $db->lastInsertId();

            $db->exec('COMMIT');
            $valide = true;

            return ['ok' => true, 'erreurs' => [], 'id' => $id, 'devis' => $devis];
        } finally {
            if (!$valide) {
                $db->exec('ROLLBACK');
            }
        }
    }

    private static function refus(array $erreurs): array
    {
        return ['ok' => false, 'erreurs' => $erreurs, 'id' => null, 'devis' => null];
    }

    private static function estVerrouille(PDOException $e): bool
    {
        $code = $e->errorInfo[1] ?? null;
        return $code === 5 || $code === 6 || stripos($e->getMessage(), 'locked') !== false;
    }
}
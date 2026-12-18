<?php
declare(strict_types=1);

// Lancer : php -S localhost:8000 -t public   (depuis le dossier du projet)
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Dates;
use Bungalows\Devis;
use Bungalows\Disponibilite;
use Bungalows\TarifNuits;
use Bungalows\ValidateurDemande;


Flight::set('flight.views.path', __DIR__ . '/../app/views');

/**
 * Affiche la page. Variables transmises à la vue (toutes facultatives) :
 *   saisie    : tableau des champs du formulaire, pour les réafficher
 *   resultat  : ['erreurs' => [textes], 'lignes' => [[libellé, valeur], ...],
 *                'detail' => [[nuit, prix], ...], 'reservable' => true|false]
 *   message   : ['type' => 'ok' | 'erreur', 'texte' => '...']
 */
function page(array $extra = []): void
{
    $db = Base::ouvrir();
    Flight::render('accueil', $extra + [
        'bungalows' => $db->query('SELECT * FROM bungalow ORDER BY id')->fetchAll(),
        'reservations' => $db->query('SELECT r.*, b.nom AS bungalow FROM reservation r JOIN bungalow b ON b.id = r.id_bungalow ORDER BY r.arrivee, r.id')->fetchAll(),
        'jour' => jourDuFormulaire(),
        'saisie' => [],
        'resultat' => null,
        'message' => null,
    ]);
}

/** Lit les champs du formulaire de demande de séjour. */
function demande(): array
{
    $d = Flight::request()->data;
    return [
        'id_bungalow' => (int) $d->id_bungalow,
        'nom_client' => trim((string) $d->nom_client),
        'email' => trim((string) $d->email),
        'arrivee' => (string) $d->arrivee,
        'depart' => (string) $d->depart,
        'adultes' => (int) $d->adultes,
        'enfants' => (int) $d->enfants,
    ];
}

/** Date du jour du formulaire (simulation). Par défaut : la vraie date du jour. */
function jourDuFormulaire(): string
{
    $jour = (string) (Flight::request()->data->jour ?: Flight::request()->query->jour);
    return $jour !== '' ? $jour : date('Y-m-d');
}

Flight::route('GET /', fn () => page());

// À AJOUTER PAR VOUS (voir tp-etudiant.md) :
//   POST /devis          calcule et affiche le devis, ou les refus
//   POST /reserver       enregistre la réservation
//   POST /annuler/@id    annule une réservation

Flight::route('POST /devis', function () {
    $saisie = demande();
    $jour = jourDuFormulaire();

    $erreurs = ValidateurDemande::validerR1($saisie['arrivee'], $saisie['depart'], $jour);
    if ($erreurs !== []) {
        page([
            'saisie' => $saisie,
            'resultat' => ['erreurs' => $erreurs, 'reservable' => false],
            'message' => ['type' => 'erreur', 'texte' => 'Demande refusée.'],
        ]);
        return;
    }

    $db = Base::ouvrir();
    $st = $db->prepare('SELECT * FROM bungalow WHERE id = :id');
    $st->execute([':id' => $saisie['id_bungalow']]);
    $bungalow = $st->fetch();

    if (!$bungalow) {
        page([
            'saisie' => $saisie,
            'resultat' => ['erreurs' => ['Bungalow inexistant.'], 'reservable' => false],
            'message' => ['type' => 'erreur', 'texte' => 'Demande refusée.'],
        ]);
        return;
    }

    $nbNuits = Dates::ecartJours($saisie['arrivee'], $saisie['depart']);
    $erreurs = array_merge(
        ValidateurDemande::validerR4($saisie['adultes'], $nbNuits),
        ValidateurDemande::validerR3($saisie['adultes'], $saisie['enfants'], (int) $bungalow['capacite'])
    );

    if ($erreurs !== []) {
        page([
            'saisie' => $saisie,
            'resultat' => ['erreurs' => $erreurs, 'reservable' => false],
            'message' => ['type' => 'erreur', 'texte' => 'Demande refusée.'],
        ]);
        return;
    }

    // Séjour minimal (R7) et disponibilité (R2) : les deux refus peuvent s'afficher ensemble
    $erreurs = TarifNuits::validerR7($saisie['arrivee'], $saisie['depart']);
    $dispo = new Disponibilite($db);
    if (!$dispo->__EstLibre($saisie['id_bungalow'], $saisie['arrivee'], $saisie['depart'])) {
        $erreurs[] = 'Bungalow indisponible sur cette période.';
    }
    if ($erreurs !== []) {
        page([
            'saisie' => $saisie,
            'resultat' => ['erreurs' => $erreurs, 'reservable' => false],
            'message' => ['type' => 'erreur', 'texte' => 'Demande refusée.'],
        ]);
        return;
    }

    // Devis complet (R5 à R12) : nuits, sous-total, remise, net, taxe, total, acompte, détail
    $devis = Devis::calculer($db, $saisie, (int) $bungalow['prix_base'], $jour);

    page([
        'saisie' => $saisie,
        'resultat' => [
            'erreurs' => [],
            'lignes' => Devis::lignes($devis),
            'detail' => $devis['detail'],
            'reservable' => true,
        ],
        'message' => ['type' => 'ok', 'texte' => 'Demande acceptable.'],
    ]);
});


Flight::route('POST /annuler/@id', function (string $id) {
    $idInt = (int) $id;
    $dateAnnulation = trim((string) (Flight::request()->data->date_annulation ?: Flight::request()->data->jour ?: date('Y-m-d')));

    $db = Base::ouvrir();
    $enTransaction = false;

    try {
        $db->exec('BEGIN IMMEDIATE');
        $enTransaction = true;

        $stmt = $db->prepare('SELECT * FROM reservation WHERE id = :id');
        $stmt->execute([':id' => $idInt]);
        $resa = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$resa) {
            $db->exec('ROLLBACK');
            page(['message' => ['type' => 'erreur', 'texte' => 'Réservation introuvable.']]);
            return;
        }

        if (($resa['statut'] ?? '') === 'annulee') {
            $db->exec('ROLLBACK');
            page(['message' => ['type' => 'erreur', 'texte' => 'Réservation déjà annulée.']]);
            return;
        }

        $calcul = TarifNuits::calculerAnnulation(
            (int) ($resa['montant_net'] ?? $resa['net'] ?? 0),
            (int) ($resa['montant_verse'] ?? $resa['verse'] ?? 0),
            (string) ($resa['arrivee'] ?? $resa['date_arrivee']),
            (string) ($resa['depart'] ?? $resa['date_depart']),
            $dateAnnulation
        );

        if (!($calcul['ok'] ?? false)) {
            $db->exec('ROLLBACK');
            page(['message' => ['type' => 'erreur', 'texte' => $calcul['erreur'] ?? 'Annulation refusée.']]);
            return;
        }

        $update = $db->prepare(
            'UPDATE reservation
             SET statut = :statut,
                 date_annulation = :date_annulation,
                 penalite = :penalite,
                 remboursement = :remboursement,
                 reste_du = :reste_du
             WHERE id = :id'
        );
        $update->execute([
            ':statut' => 'annulee',
            ':date_annulation' => $dateAnnulation,
            ':penalite' => $calcul['penalite'],
            ':remboursement' => $calcul['remboursement'],
            ':reste_du' => $calcul['reste_du'],
            ':id' => $idInt,
        ]);

        $db->exec('COMMIT');
        $enTransaction = false;

        page([
            'message' => [
                'type' => 'ok',
                'texte' => sprintf(
                    'Réservation #%d annulée (pénalité %d, remboursement %d, reste dû %d).',
                    $idInt,
                    $calcul['penalite'],
                    $calcul['remboursement'],
                    $calcul['reste_du']
                ),
            ],
        ]);
    } catch (\Throwable $e) {
        if ($enTransaction) {
            try {
                $db->exec('ROLLBACK');
            } catch (\Throwable $ignored) {
            }
        }
        page(['message' => ['type' => 'erreur', 'texte' => 'Erreur lors de l\'annulation.']]);
    }
});
Flight::start();
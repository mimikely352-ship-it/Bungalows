<?php
declare(strict_types=1);

// Lancer : php -S localhost:8000 -t public   (depuis le dossier du projet)
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Dates;
use Bungalows\Devis;
use Bungalows\Disponibilite;
use Bungalows\Reservation;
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
Flight::route('POST /reserver', function () {
    $saisie = demande();
    $jour = jourDuFormulaire();

    // Tous les contrôles, le devis et l'enregistrement sont dans Reservation::reserver (R15).
    $res = Reservation::reserver(Base::ouvrir(), $saisie, $jour);

    if (!$res['ok']) {
        page([
            'saisie' => $saisie,
            'resultat' => ['erreurs' => $res['erreurs'], 'reservable' => false],
            'message' => ['type' => 'erreur', 'texte' => 'Réservation refusée.'],
        ]);
        return;
    }

    page([
        'message' => ['type' => 'ok', 'texte' => 'Réservation n° ' . $res['id'] . ' enregistrée. Acompte versé : '
            . number_format($res['devis']['acompte'], 0, ',', ' ') . ' Ar.'],
    ]);
});

/** Pénalité d'annulation en % (R13). En haute saison, les seuils de jours sont doublés (R14). */
function pourcentageAnnulation(int $joursAvant, bool $hauteSaison): int
{
    $facteur = $hauteSaison ? 2 : 1;
    foreach ([[14, 0], [7, 30], [2, 70]] as [$seuil, $pourcentage]) {
        if ($joursAvant >= $seuil * $facteur) {
            return $pourcentage;
        }
    }
    return 100;
}

Flight::route('POST /annuler/@id', function ($id) {
    $id = (int) $id;
    $jour = jourDuFormulaire();   // la « date du jour » du formulaire est la date d'annulation
    $refus = fn (string $texte) => page(['message' => ['type' => 'erreur', 'texte' => 'Annulation refusée : ' . $texte]]);

    if (!ValidateurDemande::estDate($jour)) {
        $refus('date d\'annulation invalide.');
        return;
    }

    $db = Base::ouvrir();
    $db->exec('BEGIN IMMEDIATE');   // verrou dès le début : pas de double annulation simultanée
    $valide = false;
    try {
        $st = $db->prepare('SELECT * FROM reservation WHERE id = :id');
        $st->execute([':id' => $id]);
        $r = $st->fetch();

        if (!$r) {
            $refus('réservation inconnue.');
            return;
        }
        if ($r['statut'] === 'ANNULEE') {
            $refus('réservation déjà annulée.');
            return;
        }
        if ($jour >= $r['depart']) {
            $refus('séjour terminé.');
            return;
        }

        $joursAvant = Dates::ecartJours($jour, $r['arrivee']);
        $hauteSaison = TarifNuits::aHauteSaison([$r['arrivee']]);   // R14 : seule la nuit d'arrivée compte
        $pourcentage = pourcentageAnnulation($joursAvant, $hauteSaison);

        $penalite = intdiv((int) $r['net'] * $pourcentage + 50, 100);   // arrondi à l'ariary, 0,5 vers le haut
        $remboursement = max(0, (int) $r['verse'] - $penalite);
        $resteDu = max(0, $penalite - (int) $r['verse']);

        $up = $db->prepare("UPDATE reservation
                               SET statut = 'ANNULEE', penalite = :p, remboursement = :r, annulee_le = :j
                             WHERE id = :id");
        $up->execute([':p' => $penalite, ':r' => $remboursement, ':j' => $jour, ':id' => $id]);

        $db->exec('COMMIT');
        $valide = true;
    } finally {
        if (!$valide) {
            $db->exec('ROLLBACK');
        }
    }

    $ar = fn (int $n): string => number_format($n, 0, ',', ' ') . ' Ar';
    page(['message' => ['type' => 'ok', 'texte' => "Réservation n° $id annulée ($pourcentage %). Pénalité : " . $ar($penalite)
        . ', remboursement : ' . $ar($remboursement) . ', reste dû : ' . $ar($resteDu) . '.']]);
});

Flight::start();
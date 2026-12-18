<?php
declare(strict_types=1);
// Preuve de concurrence (R15) : php concurrence.php   (depuis le dossier du projet)
namespace Bungalows;

require __DIR__ . '/vendor/autoload.php';

use PDO;

const ARRIVEE = '2027-05-10';
const DEPART = '2027-05-12';
const JOUR = '2026-12-18';

/** Nouvelle connexion SQLite sur le fichier. busy_timeout = 0 : on échoue tout de suite si le verrou est pris. */
function connexion(string $chemin): PDO
{
    $db = new PDO('sqlite:' . $chemin);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec('PRAGMA busy_timeout = 0');
    return $db;
}

/** Fichier SQLite neuf (schéma + données de démonstration). */
function baseNeuve(): string
{
    $chemin = sys_get_temp_dir() . '/concurrence-' . uniqid() . '.sqlite';
    $db = connexion($chemin);
    $db->exec(file_get_contents(__DIR__ . '/schema.sql'));
    $db->exec(file_get_contents(__DIR__ . '/seed.sql'));
    return $chemin;
}

function insererBrut(PDO $db, string $client): void
{
    $db->prepare(
        "INSERT INTO reservation (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants, statut, net, taxe, verse, cree_le)
         VALUES (1, :c, :e, :a, :d, 2, 0, 'CONFIRMEE', 240000, 8000, 72000, :j)"
    )->execute([':c' => $client, ':e' => strtolower($client) . '@exemple.mg', ':a' => ARRIVEE, ':d' => DEPART, ':j' => JOUR]);
}

function nbReservations(PDO $db): int
{
    $st = $db->prepare("SELECT COUNT(*) FROM reservation
                        WHERE id_bungalow = 1 AND statut = 'CONFIRMEE' AND arrivee < :d AND depart > :a");
    $st->execute([':a' => ARRIVEE, ':d' => DEPART]);
    return (int) $st->fetchColumn();
}

function saisie(string $client): array
{
    return ['id_bungalow' => 1, 'nom_client' => $client, 'email' => strtolower($client) . '@exemple.mg',
        'arrivee' => ARRIVEE, 'depart' => DEPART, 'adultes' => 2, 'enfants' => 0];
}

// ---------------------------------------------------------------------------
echo "(a) SANS verrou : vérifier puis insérer, deux clients qui se croisent\n";
$chemin = baseNeuve();
$A = connexion($chemin);
$B = connexion($chemin);

$libreA = (new Disponibilite($A))->__EstLibre(1, ARRIVEE, DEPART);   // A vérifie : libre
$libreB = (new Disponibilite($B))->__EstLibre(1, ARRIVEE, DEPART);   // B vérifie : libre aussi (A n'a rien écrit)
echo "  A voit le bungalow libre : ", var_export($libreA, true), "\n";
echo "  B voit le bungalow libre : ", var_export($libreB, true), "\n";
if ($libreA) { insererBrut($A, 'ClientA'); }
if ($libreB) { insererBrut($B, 'ClientB'); }
$n = nbReservations($A);
echo "  Réservations confirmées sur le même séjour : $n  ", $n > 1 ? "=> DOUBLE RÉSERVATION\n" : "\n";

// ---------------------------------------------------------------------------
echo "\n(b) AVEC BEGIN IMMEDIATE : Reservation::reserver()\n";
$chemin = baseNeuve();
$A = connexion($chemin);
$B = connexion($chemin);

// A démarre sa réservation et prend le verrou, sans avoir fini.
$A->exec('BEGIN IMMEDIATE');
echo "  A : BEGIN IMMEDIATE, vérification : ",
    (new Disponibilite($A))->__EstLibre(1, ARRIVEE, DEPART) ? "libre" : "occupé", "\n";

// B arrive pendant que A n'a pas terminé.
$r = Reservation::reserver($B, saisie('ClientB'), JOUR);
echo "  B (pendant A) : ", $r['ok'] ? 'ACCEPTÉ' : 'refusé - ' . implode(' ', $r['erreurs']), "\n";

// A termine.
insererBrut($A, 'ClientA');
$A->exec('COMMIT');
echo "  A : INSERT + COMMIT\n";

// B réessaie après A.
$r = Reservation::reserver($B, saisie('ClientB'), JOUR);
echo "  B (après A)   : ", $r['ok'] ? 'ACCEPTÉ' : 'refusé - ' . implode(' ', $r['erreurs']), "\n";

$n = nbReservations($A);
echo "  Réservations confirmées sur le même séjour : $n  ", $n === 1 ? "=> OK, une seule\n" : "=> PROBLÈME\n";
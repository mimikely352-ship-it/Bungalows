<?php
declare(strict_types=1);
// Test des règles R8 et R9 : php essai-r8-r9.php   (depuis le dossier du projet)
namespace Bungalows;

require __DIR__ . '/src/Base.php';
require __DIR__ . '/src/Dates.php';
require __DIR__ . '/src/Remises.php';

// ---- Doublure TEMPORAIRE de Tarif (le vrai code est celui de A) ----
// Si A a déjà écrit src/Tarif.php, on le charge à la place.
if (is_file(__DIR__ . '/src/Tarif.php')) {
    require __DIR__ . '/src/Tarif.php';
} else {
    final class Tarif
    {
        public static function estHauteSaison(string $nuit): bool
        {
            $md = substr($nuit, 5);
            return ($md >= '07-15' && $md <= '09-15') || $md >= '12-15' || $md <= '01-05';
        }
    }
}

$erreurs = 0;
function verifier(string $libelle, mixed $obtenu, mixed $attendu): void
{
    global $erreurs;
    $ok = $obtenu === $attendu;
    if (!$ok) {
        $erreurs++;
    }
    printf("  %-5s %-52s obtenu %s", $ok ? 'OK' : 'ERREUR', $libelle, var_export($obtenu, true));
    echo $ok ? "\n" : "  (attendu " . var_export($attendu, true) . ")\n";
}

$db = Base::enMemoire();
$db->exec(file_get_contents(__DIR__ . '/seed.sql'));
$jour = '2026-12-18';

echo "R8 : nombre de nuits\n";
verifier('10 -> 12 janvier = 2 nuits', Remises::calculNuits('2027-01-10', '2027-01-12'), 2);
verifier('départ le lendemain = 1 nuit', Remises::calculNuits('2027-01-10', '2027-01-11'), 1);
verifier('28 février -> 2 mars 2027 = 2 nuits', Remises::calculNuits('2027-02-28', '2027-03-02'), 2);

echo "\nR8 : remise de longue durée\n";
verifier('1 nuit -> 0 %', Remises::getRemise('2027-02-01', '2027-02-02'), 0);
verifier('6 nuits -> 0 %', Remises::getRemise('2027-02-01', '2027-02-07'), 0);
verifier('7 nuits -> 10 %', Remises::getRemise('2027-02-01', '2027-02-08'), 10);
verifier('13 nuits -> 10 %', Remises::getRemise('2027-02-01', '2027-02-14'), 10);
verifier('14 nuits -> 15 %', Remises::getRemise('2027-02-01', '2027-02-15'), 15);
verifier('30 nuits -> 15 %', Remises::getRemise('2027-02-01', '2027-03-03'), 15);
verifier('exemple B : 8 -> 15 février (7 nuits) -> 10 %', Remises::getRemise('2027-02-08', '2027-02-15'), 10);
verifier('exemple F : 1er -> 15 mars (14 nuits) -> 15 %', Remises::getRemise('2027-03-01', '2027-03-15'), 15);

echo "\nR9 : séjours terminés (au 2026-12-18)\n";
verifier('Rakoto (2 terminés, le séjour de 2027 est futur)', Remises::sejoursTermines($db, 'rakoto@exemple.mg', $jour), 2);
verifier('Faly (5 terminés, celui de février 2027 est futur)', Remises::sejoursTermines($db, 'faly@exemple.mg', $jour), 5);
verifier('Rasoa (0 terminé)', Remises::sejoursTermines($db, 'rasoa@exemple.mg', $jour), 0);
verifier('client inconnu', Remises::sejoursTermines($db, 'inconnu@exemple.mg', $jour), 0);
verifier('majuscules et espaces ignorés', Remises::sejoursTermines($db, '  FALY@Exemple.MG ', $jour), 5);
verifier('Rakoto au 2027-01-14 (départ le jour même : compté)', Remises::sejoursTermines($db, 'rakoto@exemple.mg', '2027-01-14'), 3);
verifier('Rakoto au 2027-01-13 (départ pas encore passé)', Remises::sejoursTermines($db, 'rakoto@exemple.mg', '2027-01-13'), 2);

// Un séjour annulé ne compte pas
$db->exec("UPDATE reservation SET statut = 'ANNULEE' WHERE email = 'rakoto@exemple.mg' AND arrivee = '2026-03-02'");
verifier('Rakoto après annulation d\'un séjour', Remises::sejoursTermines($db, 'rakoto@exemple.mg', $jour), 1);
$db->exec("UPDATE reservation SET statut = 'CONFIRMEE' WHERE email = 'rakoto@exemple.mg' AND arrivee = '2026-03-02'");

echo "\nR9 : haute saison\n";
verifier('13 -> 15 juillet : la nuit du 14 est moyenne', Remises::contientHauteSaison('2027-07-13', '2027-07-15'), false);
verifier('14 -> 16 juillet : la nuit du 15 est haute', Remises::contientHauteSaison('2027-07-14', '2027-07-16'), true);
verifier('8 -> 13 février : basse saison', Remises::contientHauteSaison('2027-02-08', '2027-02-13'), false);
verifier('4 -> 6 janvier : la nuit du 5 est haute (borne)', Remises::contientHauteSaison('2027-01-04', '2027-01-06'), true);
verifier('5 -> 7 janvier : la nuit du 5 est haute', Remises::contientHauteSaison('2027-01-05', '2027-01-07'), true);
verifier('6 -> 8 janvier : plus de haute saison', Remises::contientHauteSaison('2027-01-06', '2027-01-08'), false);

echo "\nR9 : remise de fidélité\n";
verifier('exemple D : Faly, février -> 8 %', Remises::getRemiseFidelite($db, 'faly@exemple.mg', '2027-02-08', '2027-02-13', $jour), 8);
verifier('exemple D2 : Rakoto, février -> 5 %', Remises::getRemiseFidelite($db, 'rakoto@exemple.mg', '2027-02-08', '2027-02-13', $jour), 5);
verifier('exemple E : Faly, 13 -> 18 juillet -> 0 %', Remises::getRemiseFidelite($db, 'faly@exemple.mg', '2027-07-13', '2027-07-18', $jour), 0);
verifier('exemple C : Faly, 8 -> 15 février -> 8 % (écartée ensuite par R10)', Remises::getRemiseFidelite($db, 'faly@exemple.mg', '2027-02-08', '2027-02-15', $jour), 8);
verifier('client inconnu -> 0 %', Remises::getRemiseFidelite($db, 'x@exemple.mg', '2027-02-08', '2027-02-13', $jour), 0);
verifier('Rasoa (0 terminé) -> 0 %', Remises::getRemiseFidelite($db, 'rasoa@exemple.mg', '2027-02-08', '2027-02-13', $jour), 0);
verifier('courriel avec majuscules -> 8 %', Remises::getRemiseFidelite($db, ' FALY@Exemple.mg ', '2027-02-08', '2027-02-13', $jour), 8);

echo $erreurs === 0 ? "\nTous les essais passent.\n" : "\n$erreurs essai(s) en erreur.\n";
exit($erreurs === 0 ? 0 : 1);

echo "\nR10 : choix de la remise\n";
$r = Remises::choisirRemise($db, 'faly@exemple.mg', '2027-02-08', '2027-02-15', $jour);
verifier('exemple C : type', $r['type'], 'longue durée');
verifier('exemple C : pourcentage', $r['pourcentage'], 10);
verifier('exemple C : montant', Remises::montantRemise(1332000, $r['pourcentage']), 133200);

$r = Remises::choisirRemise($db, 'faly@exemple.mg', '2027-02-08', '2027-02-13', $jour);
verifier('exemple D : type', $r['type'], 'fidélité');
verifier('exemple D : montant', Remises::montantRemise(936000, $r['pourcentage']), 74880);

$r = Remises::choisirRemise($db, 'faly@exemple.mg', '2027-07-13', '2027-07-18', $jour);
verifier('exemple E : aucune remise', $r['type'], 'aucune');
verifier('arrondi 100 050 x 5 %', Remises::montantRemise(100050, 5), 5003);
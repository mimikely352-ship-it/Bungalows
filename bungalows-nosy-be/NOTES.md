# Notes du binôme

**Binôme :** RAZAFIMAHEFA Mihamintsoa Iraka (A) et RASOLOFOMANANTSOA Sariakamanjaka Omega (B)
**Groupe / classe :**

## Répartition du travail

| Niveau | Personne A | Personne B |
|---|---|---|
| 1 |R1,R3,R4 |R2|
| 2 |R5,R6,R7 | R8,R9,R10,R11,12|
| 3 | | |

## Architecture choisie

Classes créées dans `src/` et rôle de chacune (une ligne par classe).
- src/Dates.php : parsing des dates et generation des etats nuits / ecarts de jours utilisees par les controles de sejour et tarifs.

- src/Validateur.php : validation des entrees, coherence des dates/capacites et regles de refus en amont du devis.

- src/Disponibilite.php : verification des fermetures et chevauchements de reservations sur la periode demandee.

- config/tarifs.php : configuration des regles tarifaires pilotees par config 

- src/TarifNuits.php : coefficients de saison/week-end, calcul entier du prix par nuit, detail des nuits et validation du sejour minimal (R5, R6, R7).

- `src/Remises.php` : nombre de nuits d'un séjour, remise de longue durée (R8), nombre de séjours terminés et remise de fidélité (R9), choix de la plus forte remise et montant arrondi en entiers (R10).
- `src/Taxe.php` : taxe de séjour, 2 000 Ar par adulte et par nuit sur les 7 premières nuits (R11).
- `src/Acompte.php` : acompte de 30 % du net arrondi au millier supérieur, ou net entier si l'arrivée est dans moins de 7 jours (R12).
- `src/Devis.php` : assemble les classes ci-dessus pour produire le devis complet (nuits, sous-total, remise, net, taxe, total, acompte, détail) et les lignes affichées (R5 à R12).
- `src/Reservation.php` : enregistrement d'une réservation (R15). Refait tous les contrôles, puis dans **une seule transaction** `BEGIN IMMEDIATE` vérifie la disponibilité, calcule le devis et insère la réservation (l'acompte est la somme versée). Un bloc `finally` fait `ROLLBACK` dans tous les cas où le `COMMIT` n'a pas eu lieu. Si le verrou est déjà pris par un autre client, la demande est refusée avec un message clair.
- `public/index.php` : routes courtes (`POST /devis`, `POST /reserver`) qui lisent le formulaire, appellent les classes de `src/` et affichent le résultat. Aucune règle de gestion n'y est écrite.
- `concurrence.php` : script de preuve de R15 avec deux connexions sur le même fichier SQLite. Il montre la double réservation sans verrou, puis le refus du second client avec `BEGIN IMMEDIATE`.




## Cas limites repérés (au moins 5)

| N° | Exigence | Cas limite | Décision prise | Comment vérifié |
|---|---|---|---|---|
| 1 | R6| Arrondi du prix de la nuit en ariary sans flottants| Calcul entier intdiv($prixBase * $saison * $weekend + 5000, 10000)| Comparaison jeudi / vendredi / samedi en basse et haute saison|
2| R5|Chevauchement annuel 12-15 → 01-05 (haute saison 150 %)|Plages MM-JJ explicites dans config/tarifs.php (12-15..12-31 + 01-01..01-05)| Contrôle sur 2027-12-31, 2027-01-01 et 2027-01-05
3|R1| depart <= arrivee ou écart nul|Rejet en amont ([] dans Dates::nuits, refus Validateur) | Requête POST /devis avec dates inversées ou identiques

| N° | Exigence | Cas limite | Décision prise | Comment vérifié |
|---|---|---|---|---|
| 1 | R2 | Arrivée le jour d'un départ (Ylang 16 → 18 janv. après Rasoa 14 → 16) | Accepté : comparaisons strictes `arrivee < :depart AND depart > :arrivee`, le jour du départ n'est pas une nuit | `essai.php`, section R2 : libre |
| 2 | R2 | Fermeture de Vanille (1er mars inclus, 8 mars exclu) : 27 févr. → 1er mars et 8 → 10 mars | Acceptés ; 2 → 4 mars refusé. La fermeture suit les mêmes bornes qu'une réservation | `essai.php`, section R2 |
| 3 | R2 | Réservation annulée, ou propre réservation d'un client qui modifie son séjour | Une réservation `ANNULEE` ne bloque pas ; le paramètre `idAIgnorer` exclut une réservation précise | `essai.php` (id 3 ignoré) ; essai avec statut `ANNULEE` |


## Table de décision de l'annulation

| Jours avant l'arrivée | Hors haute saison | Haute saison |
|---|---|---|
| | | |

## Réponses aux questions

**1. Quelle condition unique, avec deux comparaisons, couvre les quatre cas ?**
 
Deux séjours se chevauchent si et seulement si `arrivée1 < départ2 ET départ1 > arrivée2` : chaque séjour commence avant que l'autre ne finisse. Les comparaisons sont strictes, donc un départ et une arrivée le même jour ne se chevauchent pas.
 
| Période 1 | Période 2 | Chevauchement ? |
|---|---|---|
| 10 → 14 janvier | 14 → 16 janvier | non (14 < 14 est faux) |
| 10 → 14 janvier | 13 → 15 janvier | oui (la nuit du 13) |
| 10 → 20 janvier | 12 → 13 janvier | oui (la nuit du 12, incluse dans l'autre) |
| 10 → 12 janvier | 10 → 12 janvier | oui (séjours identiques) |
 
**2. Pourquoi la disponibilité doit-elle accepter une arrivée le jour d'un départ ?**
 
Le jour du départ n'est pas une nuit : le client part le matin, le bungalow est libéré, nettoyé, et un autre client peut arriver l'après-midi. Exemple réel : un hôtel où le départ est à 11 h et l'arrivée à 14 h. Si on refusait cette arrivée, chaque bungalow resterait vide une nuit entre deux séjours : la gérante perdrait de l'argent sans raison.
 
**3. Différence entre « non cumulable » (R10) et « non applicable » (R9).**
 
« Non applicable » : la remise de fidélité n'existe pas pour ce séjour, parce qu'une nuit est de haute saison (exemple E : aucune remise). « Non cumulable » : le client a droit à deux remises (exemple C : 10 % de longue durée et 8 % de fidélité), mais on n'en garde qu'une, la plus forte. Dans C, les 8 % existent, ils sont seulement écartés ; dans E, ils n'existent pas.
 
**4. Dans l'exemple F, pourquoi 28 000 Ar de taxe pour 14 nuits ?**
 
La taxe ne compte que les 7 premières nuits : 2 adultes × 7 nuits × 2 000 Ar = 28 000 Ar. Les nuits 8 à 14 ne sont pas taxées.

**5. Une arrivée le 14 juillet 2027 (saison moyenne) et une arrivée le 15 juillet 2027 (haute saison), annulées 13 jours avant, ont des pénalités différentes (30 % et 70 %). Pourquoi ?**
 
Ce qui change, c'est la saison de la **nuit d'arrivée**. Le 14 juillet est en saison moyenne (coefficient 120, période du 1er mai au 14 juillet). Le 15 juillet est le premier jour de la haute saison (coefficient 150, du 15 juillet au 15 septembre).
 
D'après R14, en haute saison les seuils de jours sont **doublés**. À 13 jours de l'arrivée :
 
| Arrivée | Saison | Tranche applicable | Pénalité |
|---|---|---|---|
| 14 juillet 2027 | hors haute saison | 7 à 13 jours | **30 %** |
| 15 juillet 2027 | haute saison | 4 à 13 jours | **70 %** |
 
À 13 jours, on est donc dans la tranche « 7 à 13 » hors haute saison, mais dans la tranche « 4 à 13 » en haute saison, car le palier des 30 % y commence à 14 jours.
 
La raison commerciale est celle de Mme Voahangy : en haute saison, elle ne peut plus revendre le bungalow à la dernière minute, donc elle est plus sévère. Une seule journée d'écart sur l'arrivée suffit à changer de régime, car seule la nuit d'arrivée compte, pas le reste du séjour.
 
**6. Pourquoi supprimer la ligne (`DELETE`) serait une erreur pour la gérante ? Citez deux informations perdues.**
 
Un `DELETE` effacerait la réservation de la base, alors que la gérante a besoin de garder une trace de l'annulation. Deux informations seraient perdues :
 
1. **La pénalité et le remboursement** (colonnes `penalite` et `remboursement`) : sans eux, elle ne peut plus justifier ce qu'elle a retenu ou rendu au client, ni calculer le « reste dû » si la pénalité dépasse le versé.
2. **La date d'annulation** (`annulee_le`) : c'est elle qui détermine le palier de pénalité, donc elle est nécessaire en cas de litige avec le client.
 
On perdrait aussi l'historique du client. Par exemple, la remise de fidélité (R9) compte les séjours passés de ce client, et les statistiques d'occupation et de chiffre d'affaires disparaîtraient avec les lignes supprimées.
 
Avec la suppression logique (statut `ANNULEE`), la ligne reste et ne bloque plus le bungalow, puisque la disponibilité ne regarde que les réservations `CONFIRMEE`.
 
**7. Entre « vérifier la disponibilité » et « insérer », deux clients peuvent se croiser. Dessinez la séquence d'événements qui produit une double réservation, puis expliquez en quoi `BEGIN IMMEDIATE` l'empêche.**
 
*Séquence qui produit la double réservation (sans verrou), pour le même bungalow et les mêmes dates :*
 
```
Client A                              Client B
────────                              ────────
1. Vérifie la disponibilité
   → "libre"
                                      2. Vérifie la disponibilité
                                         → "libre" (A n'a encore rien écrit)
3. INSERT de sa réservation
   → enregistrée
                                      4. INSERT de sa réservation
                                         → enregistrée aussi
         ⇒ deux réservations confirmées sur le même séjour
```
 
Le problème vient de ce que la vérification et l'insertion sont deux opérations séparées. Entre les deux, l'état de la base peut changer, et la réponse « libre » obtenue à l'étape 2 n'est plus vraie à l'étape 4.
 
*Comment `BEGIN IMMEDIATE` l'empêche :*
 
```
Client A                              Client B
────────                              ────────
1. BEGIN IMMEDIATE
   → prend le verrou d'écriture
2. Vérifie → "libre"
                                      3. BEGIN IMMEDIATE
                                         → refusé : la base est verrouillée
                                         (B attend ou reçoit "réessayez")
4. INSERT
5. COMMIT → verrou libéré
                                      6. BEGIN IMMEDIATE → accepté
                                      7. Vérifie → "occupé" (A est enregistré)
                                         → réservation refusée
```
 
`BEGIN IMMEDIATE` prend le verrou d'écriture **dès le début** de la transaction, avant même la vérification. Un seul client à la fois peut donc être dans la séquence « vérifier puis insérer ». Le second ne commence sa vérification qu'après le `COMMIT` du premier, et il voit alors le bungalow occupé. Un simple `BEGIN` ne suffirait pas : il ne verrouille qu'au premier `INSERT`, donc après la vérification, et les deux clients pourraient encore tous deux voir « libre ».
 


## Bogue le plus instructif

Cinq lignes : le symptôme, la cause, la correction.

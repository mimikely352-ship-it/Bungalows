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




## Cas limites repérés (au moins 5)

| N° | Exigence | Cas limite | Décision prise | Comment vérifié |
|---|---|---|---|---|
| 1 | R6| Arrondi du prix de la nuit en ariary sans flottants| Calcul entier intdiv($prixBase * $saison * $weekend + 5000, 10000)| Comparaison jeudi / vendredi / samedi en basse et haute saison|
2| R5|Chevauchement annuel 12-15 → 01-05 (haute saison 150 %)|Plages MM-JJ explicites dans config/tarifs.php (12-15..12-31 + 01-01..01-05)| Contrôle sur 2027-12-31, 2027-01-01 et 2027-01-05
3|R1| depart <= arrivee ou écart nul|Rejet en amont ([] dans Dates::nuits, refus Validateur) | Requête POST /devis avec dates inversées ou identiques

## Table de décision de l'annulation

| Jours avant l'arrivée | Hors haute saison | Haute saison |
|---|---|---|
| | | |

## Réponses aux questions

1. 
2. 

## Bogue le plus instructif

Cinq lignes : le symptôme, la cause, la correction.

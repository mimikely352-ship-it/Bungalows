# Journal de bord individuel

**Nom et prénom :** RAZAFIMAHEFA Mihamintsoa Iraka
**Numéro étudiant :** ETU004264
**Binôme avec :** RASOLOFOMANANTSOA Sariakamanjaka Omega (ETU004067)

## Mode d'emploi

1. Copiez ce modèle sous le nom `journal-ETU` suivi de **votre** numéro, par exemple `journal/journal-ETU1234.md`. Chaque personne du binôme tient **son propre** journal : deux fichiers, aucun conflit à la fusion.
2. Remplissez-le **au fil du travail**, une ligne par commit important (au moins un par tâche, et un par relecture croisée).
3. Le hash s'obtient avec `git log --oneline` : recopiez les 7 premiers caractères du commit qui contient le travail décrit. Il n'est connu qu'après le commit : ajoutez-le au journal, puis validez le journal dans le commit suivant.
4. Validez et poussez le fichier avec le reste (`git push`) : il fait partie du dépôt public.

Messages de commit : une phrase courte en français, à l'infinitif ou au nom. Exemple : `Ajout du contrôle de capacité`.

## Journal

| N° | Date et heure | Niveau | Tâche réalisée | Hash du commit | Jeu d'essai vérifié | Remarque |
|---|---|---|---|---|---|---|
| 0 | *(exemple)* 18/12 10h50 | 1 | Contrôle de capacité (R3) | `a1b2c3d` | Vanille 2/5 : refus | Oubli de l'arrondi supérieur, corrigé |
| 1 |18/12 11h44 |1|Mise en place de R1 |`f59856e`|Avec dateDuJour = 2026-12-18, validerR1('2027-02-30', '2027-03-04', '2026-12-18') doit renvoyer une erreur (le 30 février n'existe pas). | pas de remarque|
| 2 | 18/12 11h55|1 |Mise en place de R3 | `3220846`|teste Vanille (4 places) avec 2 adultes et 5 enfants : validerR3(2, 5, 4) doit renvoyer une erreur (2 + 3 = 5 places pour 4) | pas de remarque|
| 3 |12h10 |1 |Mise en place de R4 |`b9b0b2e` |Vanille, du 10 février au 13 mars 2027 (31 nuits), 2 adultes : validerR4(2, 31) doit renvoyer une erreur (plus de 30 nuits) | pas de remarque|
4| 12h55| 1| Push final du niveau 1| `cf92752`|curl -s -X POST http://localhost:8000/devis -d "id_bungalow=1&arrivee=2027-01-13&depart=2027-01-15&adultes=2&enfants=0&jour=2026-12-18" | grep -iE "indisponible|refus|acceptable"
| ca renvoie `Bungalow indisponible sur cette période.`
5|13h30|2|Mise en place du R5|`bee7712`| |
6|13h40|2|Mise en place du R6|`0c618e3`| |
7|13h54|2| Mise en place de R7| `31ff826`| Cas 2 : arrivée le 2027-07-15, départ le 2027-07-17, 2 nuits, haute saison (été), attendu : refusé (min 3)|pas de remarque
8| 14h46| 2|completion du Notes.md| `97e77cf`||
9|15h15|3|Mise en place de R13|`c3a09a9`||
10|15h16|3|Mise en place de R13+R14|`5f76fa7`||

## Relectures croisées

À la fin de chaque niveau, relisez le code de votre binôme et notez ici une remarque.

| Niveau | Hash relu | Remarque faite à l'autre | Suite donnée (hash) |
|---|---|---|---|
| 1 | 01c008c| Elle a oublie d'importer le namespace Bungalows| b8dabab|
| 2 | | | |
| 3 | | | |

## Étiquettes de fin de niveau posées par moi

| Niveau | Étiquette Git | Hash |
|---|---|---|
| 1 | `niveau-1` |adf8fd8 |
| 2 | `niveau-2` | 8165566|
| 3 | `niveau-3` | 6a6b8fb|

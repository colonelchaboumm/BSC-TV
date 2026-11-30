# Chaînes TV et tableau de bord · 1.32.0

Ouvrir **BSC TV → Tableau de bord · Chaînes**. Une carte distingue chaque antenne par son nom, son logo, sa couleur et son identifiant. World et France conservent leurs horloges, leurs bibliothèques, leurs réglages et les anciens liens d’administration.

Chaque carte donne le programme en cours, les sources du catalogue, les replays disponibles, les formats de trois minutes ou moins, les créneaux préparés et les clips prêts à diffuser. Un format court n’est pas nécessairement un Short vertical : YouTube ne fournit pas de drapeau public fiable pour cette distinction.

## Réglages et programmation

- **Programmation · 3 jours** : grille du jour et des deux jours suivants, déplacements et remplacements existants.
- **Lecteur et réglages** : activation, priorité des directs, rotation, répétitions, diversité des créateurs, filtre facultatif de durée et page du live.
- **Sources** : sélection manuelle des chaînes de créateurs, ou sélection automatique par langue. Cette sélection est maintenant disponible pour World aussi.
- **Musique et playlists** : bibliothèque propre à l’antenne, tranches horaires, catégories, imports de playlists, critères de diffusion, musique et remplacements fixes des transitions.
- **Identité et langue** : nom, logo depuis la médiathèque, page de lecture, couleur et langue. `all` accepte toutes les langues ; `fr`, `en`, `de`, etc. filtrent la sélection automatique. Une langue d’émission inconnue n’est pas inventée. Une sélection manuelle de sources conserve le filtre des langues explicitement renseignées sur les émissions.

Les changements d’identité ne remélangent pas une grille. Un changement de langue reconstruit les choix futurs de cette antenne sous le verrou de son horloge. Le catalogue, les fiches BSC BDD et les sources importées restent communs.

## Créer ou retirer une antenne

Le formulaire **Créer une chaîne TV** produit un identifiant stable à partir du nom, avec un suffixe si nécessaire. Une nouvelle chaîne démarre désactivée et avec une bibliothèque musicale vide. Configurer sa langue et ses sources, placer son widget Lecteur BSC TV dans une page, renseigner cette page puis activer le lecteur. Les pages WordPress ne sont pas créées automatiquement.

Les widgets Elementor de lecteur, de programme du jour et de pastille peuvent sélectionner cette nouvelle antenne. La pastille propose aussi « Toutes les chaînes » ; son choix World/France existant conserve seulement ces deux logos. La grille du jour possède **Toutes les chaînes · une ligne par chaîne**, en plus de World/France et du choix d’une seule antenne. Les liens et logos configurés dans la gestion des chaînes servent de valeurs par défaut ; les personnalisations explicites du widget restent utilisables.

**Retirer cette chaîne → Mettre à la corbeille** la retire des menus, des sélecteurs publics et des tâches de programmation. Les réglages, les clips, les médias et l’horloge sont conservés. **Restaurer** récupère le même identifiant. Les anciens widgets d’une antenne supprimée affichent son indisponibilité et ne basculent pas sur une autre chaîne. Il faut conserver au moins une antenne ; limite actuelle : 20 antennes, corbeille comprise.

## Animations BSC

Dans chaque carte, ouvrir **Transitions et animations BSC** :

1. Activer ou désactiver l’ensemble des transitions vidéo de cette antenne.
2. Cocher séparément Manège, Lune, Poussin et Chevalier.
3. Ajouter des vidéos avec le sélecteur WordPress ou retirer celles de la liste.
4. Enregistrer les transitions.

La suppression d’une animation de la sélection conserve son fichier dans la médiathèque. Une bibliothèque vide ne remet plus les quatre films fournis automatiquement. Le bouton principal désactive également les vidéos de chargement personnalisées des widgets, les remplacements fixes et la musique d’accompagnement des animations. Les réglages détaillés et les remplacements fixes d’entrée/sortie restent accessibles dans **Musique → Identité visuelle**.

Les futurs interludes sont recalculés avec les durées complètes des vidéos sélectionnées. Le programme en cours et les rendez-vous fixés restent protégés. Les animations d’attente d’un live respectent aussi la sélection ; sans vidéo sélectionnée, l’attente reste textuelle.

## Shorts et synchronisation

Les liens `/shorts/` sont reconnus et utilisent le même lecteur officiel YouTube que les émissions. La durée vient des métadonnées de la vidéo, sans arrondi à une minute ni durée minimale imposée par défaut sur World ou France. Une durée éditoriale renseignée manuellement reste prioritaire. Les restrictions de lecture et les exclusions sont conservées.

Le cadrage de l’image avant lecture est désormais **Afficher l’image entière** par défaut, avec des bandes si nécessaire. Le lecteur vidéo n’est ni agrandi ni décalé pour remplir l’écran. Dans Elementor, vérifier ce cadrage sur les widgets où un remplissage avait été choisi explicitement. Les effets CRT et les arrondis restent facultatifs.

La TV reste synchronisée : un visiteur arrivant dix secondes après le début rejoint la vidéo à dix secondes. Le programme conserve sa durée complète dans la grille ; il ne recommence pas pour chaque visiteur. Un rendez-vous fixe ou un véritable direct prioritaire peut interrompre un programme comme auparavant. [API du lecteur officiel YouTube](https://developers.google.com/youtube/iframe_api_reference).

## Import commun

**BSC TV → Import · Infomaniak** donne accès au pilotage serveur, aux liens confidentiels des tâches et aux bilans, même si World est dans la corbeille. L’import des émissions reste unique pour toutes les antennes et limité à une fois par jour. Une nouvelle antenne ne crée pas de nouvel import ou de tâche WP-Cron. L’historique complet continue de se reprendre sur plusieurs jours si nécessaire.

## Repères pour France

La sélection française accepte les langues de source `fr`, `fr-FR`, `fr_CA`, `Français`, `French`, `fra` et `fre`. Le pays seul ne suffit pas ; le plugin ne fait pas d’analyse audio. Une sélection manuelle vide reste vide. La bibliothèque musicale française garde ses catégories séparées et ses filtres initiaux rap français des années 1990, modifiables dans Musique.

Les vrais directs gardent la priorité sur leur propre antenne jusqu’à leur fin confirmée. La reprise rejoint l’heure prévue de la grille initiale, sans décaler les autres chaînes. Le catalogue reste borné et équilibré entre sources : [audit et plafonds](AUDIT_1.29.0.md). Le rattrapage historique et ses diagnostics sont décrits dans [Import complet](IMPORT_HISTORY.md).

# Télévision et programme multichaîne · 1.35.0

Dans Elementor, ajouter le nouveau widget **BSC TV — Télévision et programme multichaîne**. Aucun remplacement des widgets déjà présents sur les pages n’est nécessaire.

Le widget présente les logos des chaînes au-dessus d’un lecteur vidéo et du programme de la journée. Sur ordinateur, le lecteur est à gauche et le programme à droite ; sur tablette et mobile, le programme passe sous la vidéo par défaut. Les logos World et France sont fournis. Leur remplacement dans ce widget ne modifie pas les logos des autres widgets.

Depuis **1.34.2**, **Contenu → Chaînes et présentation → Texte à gauche des chaînes** affiche « Vos chaînes craft beer » en grand à gauche du sélecteur. Modifiez librement ce texte, avec des retours à la ligne si nécessaire, ou laissez-le vide pour masquer la zone. Dans **Style → Texte à gauche des chaînes**, réglez police, taille, graisse, couleur, largeur, alignement, marges et espace avec les logos, avec les réglages par taille d’écran. Sur mobile, le texte passe au-dessus des logos. Le texte reste présent lorsque le lecteur change de chaîne.

Depuis **1.35.0**, le bouton **CC** active les sous-titres du lecteur YouTube et propose les langues de la vidéo et ses traductions disponibles. Le choix est conservé lors d’un changement de chaîne. Les réglages initiaux et le style sont disponibles dans les contrôles Vidéo du widget. [Fonctionnement et disponibilité](CAPTIONS.md).

## Choisir les chaînes

Dans **Chaînes et présentation** :

1. Conserver la sélection World/France ou choisir les antennes voulues, dans l’ordre souhaité.
2. Choisir la chaîne ouverte au chargement. Si elle n’appartient pas à la sélection, la première chaîne sélectionnée est utilisée.
3. Ajouter, si nécessaire, un remplacement de nom ou de logo pour chaque chaîne dans **Personnaliser les logos et les noms**.
4. Choisir **Toutes les chaînes actives** pour inclure automatiquement celles ajoutées depuis la gestion des chaînes. Ici « actives » signifie qu’elles ne sont pas dans la corbeille ; un lecteur désactivé affiche son état habituel.

Le clic sur une chaîne actualise ensemble le lecteur et le programme du jour sans navigation vers une autre page. Un seul lecteur est monté dans chaque widget. Le précédent est détruit avant le démarrage du suivant, y compris ses animations et son accompagnement sonore. Le volume et le choix de couper le son sont conservés. Un changement raté garde la chaîne actuelle visible et permet de réessayer ; une réponse en retard ne remplace pas le dernier choix.

Les flèches gauche/droite, Début et Fin déplacent le focus entre les chaînes. Entrée ou Espace active la chaîne choisie. Le sélecteur dispose d’un état actif et d’un repère de focus personnalisables.

## Liens depuis la pastille LIVE

Depuis **1.34.1**, dans la pastille affichant les deux logos, **LIVE** et **World** ouvrent `https://brewerssocialclub.com/le-live/?bsc_tv_channel=main` et **France** ouvre `https://brewerssocialclub.com/le-live/?bsc_tv_channel=fr`. Les autres antennes conservent leur page propre, avec leur identifiant dans le paramètre, sauf destination commune personnalisée. La page de destination doit contenir le widget **Télévision et programme multichaîne**, avec les chaînes concernées dans sa sélection.

Le paramètre sélectionne dès le rendu WordPress le lecteur, le programme du jour et l’onglet correspondant. Le navigateur rétablit aussi cette sélection si le cache a renvoyé une autre chaîne. Les changements d’onglet actualisent le paramètre dans l’adresse partageable. Un identifiant invalide, une chaîne supprimée ou exclue du widget conserve le choix par défaut.

Dans **Pastille LIVE → Logos et pages des chaînes**, **Clic sur un logo** propose l’ouverture directe (par défaut) ou l’ancien programme déroulant. **Page du lecteur multichaîne** permet de choisir une autre destination commune. Les réglages de logos, tailles, couleurs et animation du point LIVE restent applicables. L’ouverture directe utilise des liens natifs, sans interroger la programmation depuis la pastille. Le mode une seule chaîne conserve sa présentation précédente.

```text
[bsc_tv format="badge" badge_stations="both"]
[bsc_tv format="badge" badge_stations="both" badge_click_action="programme"]
```

## Personnaliser avec Elementor

- **Disposition et conteneur** : une ou deux colonnes, largeur de la vidéo, espacements, inversion de l’ordre, fond, texte, contour, ombre, arrondis, marges et hauteur facultative du programme avec défilement. Chaque appareil peut utiliser ses propres dimensions.
- **Sélecteur de chaînes** : logos seuls ou avec le nom, taille et arrondis des logos, alignement, typographie, fonds, contours, ombres et couleurs normales, au survol et pour la chaîne sélectionnée.
- **Vidéo · …** : options du lecteur, démarrage automatique ou après clic, son initial, métadonnées, fiche BSC BDD, images, badges et date de parution, progression, boutons Lecture/Pause/Son/Plein écran, volume, lien et icône de plateforme, animations de chargement, habillage, verre bombé et filtre CRT.
- **Programme · …** : titre, nombre de programmes par chargement, émissions déjà diffusées ou à venir, musiques, horaires, vignettes, créateurs et fiches BSC BDD, textes des badges, couleurs, bordures, ombres, arrondis, typographies et bouton Afficher plus.

Les styles sont propres à cette instance du nouveau widget. Les réglages des anciens widgets restent inchangés. L’intérieur du lecteur officiel YouTube ou Twitch reste contrôlé par la plateforme.

Par défaut, le programme en cours est accompagné des **cinq prochains programmes de la journée**, avec **Afficher plus**. Changer de chaîne revient à la première page de sa programmation. Les clips et transitions suivent les réglages de l’antenne dans l’administration.

## Même horloge TV

Le widget utilise les horloges existantes. Un changement vers France rejoint son émission à la position où elle est déjà diffusée ; il ne redémarre pas la vidéo. Les priorités des véritables directs, les reprises après un direct, les Shorts et les durées de diffusion restent gérés par le moteur commun.

Le navigateur peut demander un clic avant d’autoriser le son automatique. Aucun changement de chaîne ne lance d’import de vidéos ou d’appel de recherche aux plateformes. Les tâches Infomaniak restent communes et inchangées.

Le shortcode `[bsc_tv_studio]` permet aussi d’utiliser ce nouvel ensemble. Exemple : `[bsc_tv_studio channels="main,fr" initial_station="fr"]`. Les réglages visuels détaillés se font dans Elementor.

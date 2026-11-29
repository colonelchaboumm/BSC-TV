# Grille du jour par chaîne · 1.30.2

Dans Elementor, ajouter **BSC TV — Grille du jour par chaîne**. Par défaut, le widget affiche une ligne **Brewers Television World** et une ligne **Brewers Television France**, leurs logos à gauche et leurs émissions sur un axe horaire commun. Le widget **Programme du jour** en liste reste disponible séparément.

La grille reprend les horloges de **BSC TV → 1 · Le live Monde** et **2 · Le live Français** : émissions, directs confirmés et interludes musicaux avec les animations comprises dans leur durée. Elle affiche tous les programmes connus du jour, sans limite de cinq résultats ni pagination. Les passages précédant la mise en route du plugin ne sont pas reconstitués. Une chaîne désactivée affiche son état sans exposer sa grille préparée.

## Affichage et navigation

- **Chaînes à afficher** : World et France, World seulement ou France seulement. Les lignes représentent les deux antennes BSC, pas les chaînes YouTube ou Twitch sources.
- Les flèches **Programmes précédents / Programmes suivants** font défiler la grille horizontalement d’un écran de programmes. Une barre horizontale permet aussi d’atteindre directement une autre heure ; sur mobile, utiliser le geste tactile. Les flèches se désactivent aux deux extrémités.
- **Maintenant** fait défiler la grille jusqu’à l’heure courante. Les logos restent visibles à gauche. Le clavier permet aussi de parcourir la grille.
- Depuis **1.30.2**, la grille garde sa largeur de journée complète même dans un conteneur Elementor étroit. Une heure occupe 720 pixels par défaut, ce qui réserve 360 pixels à une émission de trente minutes. Les cases suivent leurs horaires sans écraser toute la journée dans la largeur de la page.
- La journée va de minuit au minuit suivant dans le fuseau WordPress. Les changements d’heure donnent donc un axe de 23 ou 25 heures. Les horaires répétés portent une date et un fuseau dans leur infobulle.
- L’émission en cours est mise en évidence ; un vrai direct confirmé reçoit le badge LIVE. Sa fin reste inconnue tant qu’il est en direct. Les émissions suivantes gardent leurs horaires de grille et peuvent être interrompues jusqu’à sa fin.
- Les images disponibles et les créateurs sont affichés. Une fiche BSC BDD publique associée reste cliquable séparément du lien de lecture de l’émission.

## Personnalisation Elementor

Les réglages permettent de masquer les programmes déjà diffusés, la musique, les images, les créateurs, la date, le repère Maintenant ou les flèches de navigation. Changer les logos et les pages de lecture de chaque antenne ; choisir le lien des émissions vers la page du live, la plateforme d’origine ou aucun lien.

Dans **Style**, régler les couleurs des fonds, textes, horaires, contours, directs et musiques ; la largeur d’une heure (jusqu’à 1 440 pixels), la colonne des chaînes, les logos, la hauteur et l’espacement des lignes ; les arrondis, marges, bordures, ombres et typographies. Le bouton Maintenant et les flèches possèdent leurs couleurs, fonds, contours et états de survol, focus et désactivation. Les dimensions disposent de réglages par taille d’écran. Une largeur horaire déjà enregistrée dans Elementor conserve votre choix ; augmentez-la si vous souhaitez de plus grandes cases.

Hors Elementor :

```text
[bsc_tv_daily_grid]
[bsc_tv_daily_grid station="fr" show_past="no"]
[bsc_tv_daily_grid station="both" show_images="no" link_mode="source"]
```

## Rafraîchissement

La route publique de lecture `/bsc-tv/v1/daily-grid` fournit le même jour et les mêmes horloges que le rendu initial, sans clés privées. Elle ne collecte aucune émission et ne charge aucun lecteur vidéo ou SDK. Elle ne modifie pas la fréquence de l’import Infomaniak quotidien.

Le rafraîchissement s’arrête lorsque le widget est hors écran, l’onglet masqué ou le widget supprimé par Elementor. Les requêtes ont une limite de temps et ne se chevauchent pas. Si le contenu n’a pas changé, le DOM est conservé ; sinon la position horizontale est restaurée. Une mise à jour attend la sortie du focus du contenu avant de le remplacer. Le changement de jour est fourni par le serveur.

## Vérification

`tests/daily-grid-integration.php` vérifie les horloges World/France, le rendu public WordPress/Elementor, les options, les liens BSC BDD, la géométrie des changements d’heure, le schéma REST et l’absence de collecte. `tests/daily-grid-browser.mjs` vérifie le rafraîchissement et le cycle de vie dans un DOM simulé. Les tests réels Chrome sont réalisés sur une page locale et un profil isolé, sans action sur le site en production.

Validation 1.30.2 : 30 suites, 1 460 contrôles réussis, dont 66 pour l’intégration de cette grille et 42 pour son script ; syntaxe de 75 fichiers vérifiée. Chrome réel : 26 contrôles réussis à 390 et 1 280 pixels, incluant les flèches, la largeur des cases dans un conteneur Elementor, les logos fixes, le focus, l’actualisation et la suppression du widget. Environnement local : PHP 8.4.12, WordPress 7.1.4, Elementor 4.3.6, Node 24.22.3. Une dépréciation PHP 8.4 préexistante dans Elementor est indépendante du widget. L’installation de cette version sur le site de production reste à effectuer.

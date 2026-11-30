# Grille TV par chaîne · 1.34.0

Dans Elementor, ajouter **BSC TV — Grille TV par chaîne** (anciennement « Grille du jour par chaîne »). Le même widget affiche désormais **aujourd’hui et les trois journées suivantes**, en quatre grilles datées placées les unes sous les autres. Chaque journée comprend une ligne par antenne active : **Brewers Television World**, **Brewers Television France** et les antennes ajoutées dans l’administration BSC TV. Leurs logos restent à gauche, avec les programmes sur un axe horaire commun.

Le widget **Programme du jour** en liste et le widget **Télévision et programme multichaîne** restent disponibles séparément. Les réglages existants du widget grille sont conservés ; un choix de chaînes déjà enregistré continue de s’appliquer.

## Affichage et navigation

- **Chaînes à afficher** : toutes les antennes actives, World et France, ou une seule antenne. Les lignes représentent les antennes BSC, pas les chaînes YouTube ou Twitch sources.
- **Journées à afficher** : un à quatre jours, avec aujourd’hui comme première journée. Quatre par défaut.
- **Masquer les journées vides** : activé par défaut pour les journées futures. Aujourd’hui reste visible, y compris lorsqu’aucun programme n’est encore disponible.
- Chaque journée possède ses flèches **Programmes précédents / Programmes suivants**, sa barre horizontale et son défilement tactile ou clavier. Les flèches ne déplacent que la journée choisie et se désactivent aux extrémités.
- **Maintenant** rejoint l’heure courante dans la première grille. Les autres journées gardent leur position. Les logos restent fixes à gauche.
- Une heure occupe 720 pixels par défaut, soit 360 pixels pour une émission de trente minutes. Les cases suivent leurs horaires sans compacter la journée dans la largeur de la page, même dans un conteneur Elementor étroit.
- Chaque journée va de minuit au minuit suivant dans le fuseau WordPress. Les changements d’heure donnent un axe de 23 ou 25 heures. Une émission à cheval sur minuit apparaît sur chacune des deux dates, dans sa portion horaire correspondante.
- Seule la journée actuelle affiche le repère Maintenant et les programmes en cours. Un vrai direct confirmé reçoit le badge LIVE ; sa fin reste inconnue tant qu’il est en direct. Les émissions suivantes gardent leurs horaires et peuvent être interrompues jusqu’à sa fin.
- Les images disponibles, créateurs et fiches BSC BDD publiques associées restent affichés selon les options choisies. Les clips musicaux utilisent les créneaux déjà enregistrés, animations comprises.

## Personnalisation Elementor

Dans **Contenu**, régler les chaînes, le nombre de jours, les journées vides et les éléments visibles : émissions passées, musique, images, créateurs, dates, repère Maintenant et flèches. Les logos et pages de lecture peuvent être modifiés. Les liens des émissions peuvent ouvrir la page du live, la plateforme d’origine ou être désactivés.

Dans **Style**, régler les couleurs des fonds, textes, horaires, contours, directs et musiques ; la largeur d’une heure, la colonne des chaînes, les logos, la hauteur et l’espacement des lignes ; les arrondis, marges, bordures, ombres et typographies. Les titres quotidiens ont leurs réglages de typographie et couleur, ainsi qu’un espacement entre journées. Le bouton Maintenant et les flèches conservent leurs couleurs, fonds, contours et états de survol, focus et désactivation. Les dimensions disposent de réglages par taille d’écran.

Hors Elementor :

```text
[bsc_tv_daily_grid]
[bsc_tv_daily_grid station="fr" days="4" show_past="no"]
[bsc_tv_daily_grid station="all" days="2" show_images="no" link_mode="source"]
[bsc_tv_daily_grid station="both" days="1"]
```

## Préparation et rafraîchissement

La programmation automatique couvre la fin du quatrième jour local. Les programmes en cours et les horaires enregistrés sont conservés lors de cette extension, y compris pendant un direct prolongé. La consultation des dates futures lit la grille préparée à partir de l’heure réelle : elle ne simule jamais une visite à une date future sur l’horloge partagée du lecteur. L’éditeur administratif conserve ses trois journées et sa fenêtre de déplacement de 72 heures.

La file reste limitée à **2 000 créneaux par antenne**, afin de borner le travail. Un catalogue composé exclusivement de très courtes vidéos ou des contraintes de disponibilité peuvent laisser une journée partiellement préparée ; le widget signale la limite atteinte et ne fabrique pas d’émissions. Les passages précédant la mise en route du plugin ne sont pas reconstitués. Une antenne désactivée n’expose pas sa grille préparée.

La route publique `/bsc-tv/v1/daily-grid` fournit les mêmes dates et horloges que le rendu initial, sans clés privées. Elle ne collecte aucune émission, ne charge aucun lecteur vidéo ni SDK et ne modifie pas la fréquence de l’import Infomaniak quotidien.

Le rafraîchissement s’arrête lorsque le widget est hors écran, l’onglet masqué ou le widget supprimé par Elementor. Les requêtes ont une limite de temps et ne se chevauchent pas. Si le contenu change, chaque position horizontale est restaurée selon sa date. Une mise à jour attend la sortie du focus avant de remplacer le contenu. Le changement de jour est fourni par le serveur.

## Vérification

`tests/daily-grid-integration.php` conserve les contrôles WordPress/Elementor de la vue sur une journée. `tests/four-day-grid.php` couvre les quatre dates, les deux antennes, la préparation réelle, l’absence d’avancement du lecteur, les changements d’heure, les journées vides, les options Elementor et le schéma REST. `tests/daily-grid-browser.mjs` vérifie le rafraîchissement et le cycle de vie dans un DOM simulé. Les contrôles Chrome réels utilisent une page locale et un profil isolé, sans action sur le site en production.

Validation 1.34.0 : 32 suites, 2 177 contrôles réussis ; syntaxe de 86 fichiers vérifiée. Chrome réel : 34 contrôles à 390 et 1 280 pixels, incluant les quatre journées, les flèches indépendantes, les logos fixes, le focus, la conservation des positions et la suppression du widget.

Environnement local : PHP 8.4.12, WordPress 7.1.4, Elementor 4.3.6, Node 24.22.3. Une dépréciation PHP 8.4 préexistante dans Elementor est indépendante du widget. L’installation de cette version sur le site de production reste à effectuer.

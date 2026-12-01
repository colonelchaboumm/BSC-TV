# Widget TV pour l’accueil

Dans Elementor, chercher **BSC TV — Accueil · En cours et à suivre**. Il s’agit d’un nouveau widget indépendant des lecteurs, pastilles, listes et grilles existants.

Chaque chaîne occupe une ligne :

- À gauche : son grand logo, son nom et un bouton pour regarder la chaîne.
- À droite : le programme en cours et le programme suivant, avec leur image, créateur, horaires et badges.
- Les autres chaînes se placent en dessous, dans l’ordre choisi.

La présentation reprend les repères du [widget BSC News](https://github.com/colonelchaboumm/BSC-News/blob/995acb3d165f3135e5967492eb1f7a0d192f9e78/assets/css/bsc-news.css) : grandes capitales, typographie très grasse, cartes avec image et voile sombre, angles droits, accents turquoise et magenta. Le plugin BSC News n’est pas requis et ses styles ne sont pas modifiés.

## Choisir les chaînes

Dans **Chaînes sur l’accueil → Lignes des chaînes**, ajouter une ligne, sélectionner World, France, Asie ou une autre antenne active, puis déplacer la ligne pour changer l’ordre. Une chaîne ne s’affiche qu’une seule fois. La sélection par défaut comprend World, France et Asie lorsqu’elles existent.

Le mode **Toutes les chaînes actives** inclut automatiquement les nouvelles antennes. Une chaîne archivée disparaît de l’affichage. Une chaîne active sans programme ou momentanément désactivée garde une carte explicite, sans inventer d’émission.

Les logos et noms viennent du tableau de bord BSC TV. Chaque ligne peut recevoir un remplacement propre à ce widget. Les chaînes et réglages de diffusion restent gérés dans l’administration BSC TV.

## Liens

Par défaut, le logo, le bouton et les titres ouvrent la page du live avec l’onglet correspondant : World, France ou Asie. Les antennes personnalisées utilisent leur page configurée. Le champ **Page du live commune** permet de choisir une autre destination pour toutes les lignes ; le paramètre de chaîne est ajouté en conservant les autres paramètres et l’ancre.

Les titres peuvent aussi ouvrir la plateforme du créateur dans un nouvel onglet ou être affichés sans lien. Un créateur associé à BSC BDD reste cliquable vers sa fiche, indépendamment du lien de l’émission.

## Programme et actualisation

Le widget lit les mêmes horloges que le lecteur et le programme du jour. Il affiche la diffusion réelle : rediffusion, direct confirmé, clip musical ou attente d’un direct. Le point rouge clignotant et le badge LIVE sont réservés aux vrais directs.

L’interlude suivant peut apparaître dans **À suivre** ; désactiver **Inclure les interludes dans le programme suivant** pour rechercher la prochaine émission dans les prévisions du lecteur. Pendant un vrai direct, l’horaire du programme suivant est indiqué comme prévisionnel. Un début situé un autre jour porte aussi sa date. Les dates suivent le fuseau WordPress. Les formats de moins d’une minute et les clips musicaux affichent leurs secondes par défaut ; le contrôle **Précision des horaires** permet aussi de choisir minutes ou secondes pour tous les programmes.

Une actualisation regroupe toutes les chaînes du widget dans une seule requête locale, toutes les 5 à 60 secondes selon la prochaine limite de diffusion. Elle s’arrête quand le widget est hors écran ou l’onglet masqué. Les logos restent en place lors d’un changement de programme, les éléments inchangés sont conservés et les liens ayant le focus clavier ne sont pas remplacés avant la sortie du focus. Une erreur réseau conserve les programmes visibles.

L’accueil n’embarque aucun lecteur YouTube/Twitch, ne lance aucune recherche de vidéo et n’ajoute aucune tâche d’import ou WP-Cron. L’import quotidien Infomaniak existant alimente toujours les programmes.

## Personnalisation Elementor

Les options de contenu permettent de masquer le titre général, le nom des chaînes, le bouton, la carte suivante, les images, les horaires, les créateurs et leurs liens. Les libellés, messages d’attente et textes des boutons sont modifiables.

Les onglets de style règlent la taille du logo, les espacements, la hauteur des cartes, les marges, arrondis, contours, ombres, fonds, voile sur les images, badges, couleurs des liens et du LIVE, typographies, couleurs et états des boutons, ainsi que l’icône de flèche. Les dimensions et typographies disposent des réglages responsive Elementor.

Sur petit écran, le logo et les liens forment l’en-tête de chaque chaîne, puis les cartes se placent en dessous. Dans une colonne étroite sur ordinateur, les deux programmes s’empilent à droite du logo.

## Shortcode

`[bsc_tv_home]` utilise la sélection de départ.

`[bsc_tv_home stations="main,fr,asia" title="Vos chaînes craft beer"]` choisit l’ordre des lignes.

`[bsc_tv_home channel_mode="all" show_images="no"]` suit toutes les antennes actives sans images de programmes.

## Vérification

La suite `tests/home-integration.php` utilise le véritable WordPress et Elementor sur une base jetable : titres comparés aux horloges, identités et liens, antennes archivées ou vides, LIVE, endpoint public borné, échappement, contrôles et génération du CSS Elementor. L’affichage, l’actualisation, la conservation du focus et les cycles Elementor sont également vérifiés dans un navigateur isolé.

La publication sur Git et le ZIP ne modifient pas le site WordPress. Installer la version 1.37.0 puis ajouter ce nouveau widget à la page d’accueil.

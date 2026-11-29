# Historique YouTube et Shorts · 1.31.0

Dans **BSC TV → 1 · Le live Monde → Import quotidien · Infomaniak**, choisir **Tout l’historique public · vidéos et Shorts**. Ce mode est sélectionné par défaut. Le même catalogue alimente World et France ; aucun second import n’est nécessaire.

La tâche Infomaniak reste quotidienne. La mise à jour ne lance pas une collecte pendant une visite ou une sauvegarde, et ne contourne pas un passage déjà effectué le même jour. Le prochain passage programmé commence ou poursuit le rattrapage.

## Ce qui est récupéré

Le plugin utilise la playlist officielle des publications de chaque chaîne, par pages de 50, avec les métadonnées et la durée officielle de chaque vidéo. Les Shorts et les émissions longues suivent le même parcours. Les liens `/shorts/`, `/watch`, `/live`, `/embed` et `youtu.be` renvoient au même identifiant vidéo pour le rapprochement des fiches.

En mode complet, il n’existe plus de coupure à deux ou douze mois et les mots-clés de titre ne limitent pas la récupération d’une chaîne suivie. La propriété de la vidéo est toujours vérifiée. Les fiches existantes, titres éditoriaux, images, profils BSC BDD et exclusions sont conservés. Un Short déjà saisi ne doit pas être recréé sous son lien `watch`.

Les vidéos privées, supprimées, inaccessibles ou techniquement exclues du lecteur sont ignorées et les comptes rendus indiquent les entrées non importables. Le plugin ne récupère pas le fichier vidéo : il conserve les références et métadonnées des plateformes. Une durée courte ne suffit pas à certifier qu’une vidéo est un Short officiel ; le compteur « formats de trois minutes ou moins » décrit sa durée, sans prétendre fournir une classification YouTube.

Références de la méthode : [playlist officielle des publications](https://developers.google.com/youtube/data/sample_requests#uploaded-videos-and-system-generated-playlists), [pagination des éléments d’une playlist](https://developers.google.com/youtube/data/reference/rest/v3/playlistItems/list) et [métadonnées et durées vidéo](https://developers.google.com/youtube/data/reference/rest/v3/videos).

## Reprise sur plusieurs jours

- Chaque source YouTube garde un point de reprise historique indépendant. Les pages parcourues et la fin effective du catalogue sont enregistrées après traitement de la page.
- Chaque jour, le début de la chaîne est vérifié pour récupérer les nouveautés. Une recherche récente encore inachevée reprend également son ancien curseur ; elle n’est pas remplacée par un redémarrage permanent à la première page.
- Le rattrapage historique poursuit ensuite ses anciennes pages. La limite de 100 pages par source et par passage est une pause jusqu’au lendemain. Elle ne supprime ni le curseur ni la chaîne de la progression restante.
- Une page sans vidéo récupérable n’est pas une fin si l’API fournit une page suivante. Une pagination répétée, une erreur d’API ou un échec d’enregistrement conserve un bilan incomplet. Un curseur périmé peut être redémarré sans recréer les vidéos déjà connues.
- Une chaîne n’est indiquée comme terminée qu’à la véritable fin de sa pagination. La durée nécessaire dépend du nombre de sources, du volume des archives, du budget du passage et des réponses des plateformes.

Les bilans montrent les entrées parcourues, ajoutées, actualisées, inchangées ou ignorées, les formats courts traités et les sources à poursuivre. Dans **Résultats par chaîne**, chaque source YouTube indique les pages historiques parcourues et son état. Les compteurs de traitement peuvent inclure des références relues ; ils ne constituent pas un nombre de vidéos uniques.

L’option **Deux derniers mois, enrichissement optionnel jusqu’à douze mois** conserve le mode limité précédent et ses filtres par mots-clés. Changer de mode conserve les points de reprise de l’historique complet. Twitch continue à récupérer ses archives disponibles dans sa période habituelle ; des VOD expirées chez la plateforme ne peuvent pas être reconstituées.

## Diffusion sur France

Dans **2 · Le live Français → Formats courts et Shorts dans la rotation**, le choix **Mélanger les formats courts et les émissions longues** est actif par défaut. Il met le minimum automatique à zéro et retire la préférence pour les émissions longues, y compris si des valeurs de durée avaient été enregistrées auparavant. Les Shorts importés participent donc à la rotation française.

Le choix **Appliquer le minimum et la préférence de durée** permet de réactiver volontairement un filtre. L’import du catalogue reste complet quel que soit ce choix de diffusion.

Le programme en cours et les horaires manuels sont conservés. Le changement de formats renouvelle la partie automatique de la grille. Pendant un direct confirmé ou son attente, cette recomposition est différée afin de préserver la reprise initiale. Les rafraîchissements suivants ne remélangent pas sans cesse la programmation.

Le catalogue WordPress reçoit toutes les références accessibles au parcours. Le moteur de lecture conserve ses plafonds de sélection et de scan locaux ; ces plafonds limitent sa rotation active, pas le nombre de fiches importées.

## Vérification

`tests/player-history.php` utilise une base WordPress jetable et des réponses YouTube simulées pour vérifier les URL Shorts, la durée intégrale, les archives de plusieurs années, les pages vides, les tokens opaques, les doublons, les nouveautés pendant une reprise, la limite de cent pages, les erreurs, les curseurs périmés et la persistance des points de reprise. Les tests de durée gardent les filtres facultatifs et vérifient le passage à la rotation mixte sans couper un programme ou un direct.

Validation 1.31.0 : **30 suites et 1 511 contrôles réussis**, dont 48 pour le nouvel import complet et trois régressions supplémentaires de rotation mixte. Syntaxe de 77 fichiers vérifiée. Environnement local : PHP 8.4.12, WordPress 7.1.4, Elementor 4.3.6 et Node 24.22.3. La dépréciation PHP 8.4 préexistante d’Elementor reste indépendante de ces changements. Ces résultats portent sur une base jetable et des API simulées ; l’installation et le parcours effectif des chaînes de production restent à effectuer.

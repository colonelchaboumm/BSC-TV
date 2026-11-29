# BSC TV · audit et corrections 1.29.0

Audit du 29 novembre 2026, sur la version 1.28.1 fusionnée dans le dépôt. Les corrections portent sur le catalogue, la programmation des deux antennes, les imports, les contrôles de direct et les widgets. La présentation LIVE + logos World et France au clic est conservée.

## Observations sur le site

Les lectures publiques sans authentification ont confirmé les fichiers 1.28.1 et deux lecteurs activés. La réponse France annonçait un prochain programme plusieurs heures après l'émission courante. La liste du jour, interrogée avec les programmes passés, renvoyait 501 entrées et encore des résultats à charger ; World en renvoyait 199. Ces observations décrivent un instant et ne donnent pas accès aux réglages privés ni aux bilans Infomaniak.

Un test reproduit une cause possible du trou France : une grille de 500 créneaux empêchait d'insérer une émission dans les trous proches, car tout le budget était réservé aux anciennes lignes. La reproduction démontre le défaut du moteur ; elle ne prouve pas à elle seule toute la succession des événements sur le site.

## Corrections

| Domaine | Défaut ou coût identifié | Comportement corrigé |
| --- | --- | --- |
| Continuité | Une grille pleine empêchait de réparer les trous proches | Les créneaux fixes restent réservés ; les trous proches sont comblés avant de conserver la partie automatique distante, dans la limite de 500 créneaux. |
| Catalogue World / France | Le filtrage français intervenait après une sélection globale de 1 000 fiches récentes | Lecture locale paginée et bornée, sélection équilibrée par source et conservation des références protégées. Les petites sources ne sont plus automatiquement évincées par un gros catalogue World. |
| Lecture d'un ancien créneau | Une publication future ou une durée raccourcie pouvait rendre le créneau inutilisable | Revalidation lors de la reprise à l'heure courante et continuité jusqu'aux horaires conservés. |
| Formats courts | Les courtes vidéos pouvaient occuper une grande partie de la rotation | Préférence désactivable pour les émissions disponibles de cinq minutes ou plus, après les choix manuels et la garde d'alternance des sources. |
| Disponibilité YouTube | Une vidéo devenue absente ou privée pouvait conserver son ancien état de lecture | L'absence autoritaire est mémorisée ; la fiche est conservée mais la vidéo quitte le lecteur. Une réponse publique complète permet son retour. |
| Panne API | Une réponse erronée ou incomplète pouvait être confondue avec une fin ou une autorisation | Les états fiables sont conservés sans renouveler artificiellement la confirmation du live ni lever une exclusion. |
| Découverte des directs | Un nouveau live YouTube découvert quotidiennement restait seulement dans l'agenda | La confirmation du live est immédiatement enregistrée avec ses métadonnées fraîches. |
| Coût des imports | Les replays inchangés étaient réécrits à chaque passage | Les écritures de fiches et d'états identiques sont évitées ; un compteur « inchangées » est distinct des mises à jour. |
| Diagnostic Infomaniak | « Terminé » dépendait de la présence d'identifiants API | Le bilan indique les contrôles réellement tentés et les erreurs. Un état interrompu n'est pas présenté indéfiniment comme en cours. |
| Playlist musicale | Une référence importée pendant une panne gardait une durée nulle lors d'un nouvel import réussi | Les métadonnées techniques sont complétées sans doublon ni perte des titres, artistes, validations ou réglages éditoriaux. |
| Requêtes des widgets | Une requête bloquée pouvait arrêter les rafraîchissements ou « Afficher plus » | Délai de 12 secondes, reprise possible et conservation du dernier affichage valide. |
| Elementor et visibilité | Des widgets retirés pouvaient garder leurs timers, une réponse tardive pouvait créer un lecteur masqué | Nettoyage des instances et de l'autoplay, réponses tardives ignorées après retrait, chargements différés en onglet masqué. |
| Grille de programmes | Rafraîchissements inutiles hors écran et initialisation Elementor tardive | Suspension hors écran, prise en charge des ajouts Elementor et conservation du focus, du défilement et des journées développées. |

## Réglages et garanties conservés

- Un seul import lourd par jour, piloté par les tâches Infomaniak existantes. Aucun nouvel import déclenché par un visiteur et aucune tâche serveur supplémentaire à créer.
- Contrôles légers des directs distincts de l'import. Ils restent nécessaires pour connaître le début et la fin effectifs d'un stream.
- Vrai live confirmé prioritaire, même s'il dépasse son estimation. À sa fin, reprise de la grille initiale à l'heure courante. Attente d'un live absent limitée à 20 minutes, puis au plus un clip dans un budget de cinq minutes. Confirmation périmée après 40 minutes sans renouvellement.
- Horloges, sélections françaises et bibliothèques musicales distinctes ; liens BSC BDD et pages de lecture conservés.
- Formats courts conservés dans le catalogue. Les choix manuels restent prioritaires et le réglage de maximum de programmes consécutifs reste appliqué. La valeur zéro conserve le choix explicite de séries sans limite.
- Brouillons, exclusions du lecteur et restrictions des plateformes restent respectés. Les validations musicales ne sont pas accordées automatiquement.

## Validation et limites

La campagne finale passe **28 suites, soit 1 312 contrôles** : 1 018 PHP/WordPress et 294 JavaScript. Les trois suites de base reprises par un test plus large ne sont pas exécutées séparément une seconde fois. Les **67 fichiers PHP et JavaScript** contrôlés ne présentent pas d'erreur de syntaxe.

Les tests utilisent des copies SQLite jetables et des lecteurs/API simulés. Une validation Chrome avec profil de test neuf ajoute **13 contrôles** : affichage à 390 et 1 280 pixels, clics sur chaque chaîne, panneau dans l'écran, Échap et focus, vrai rafraîchissement Ajax indépendant et absence de nouvelles requêtes après suppression des widgets. Aucun identifiant du site n'est utilisé. Les éventuelles injections du logiciel de protection local sont distinguées des requêtes du plugin.

La fixture de 1 013 émissions vérifie qu'un gros catalogue World ne masque pas les trois émissions françaises plus anciennes, que le pool reste borné, qu'un second accès utilise le cache et qu'une restriction atteint une ancienne référence protégée sur chaque antenne. Dans la campagne locale, le scénario de lecture/réconciliation de ce catalogue prend environ 0,25 seconde après construction de la fixture, avec environ 6,3 Mio de mémoire supplémentaire et des requêtes de 500 fiches au maximum. Ce relevé n'est pas une mesure de vitesse du site en production.

Environnement local : PHP 8.4.12, WordPress 7.1.4, Elementor 4.3.6 et Node 24.22.3. L'avertissement de dépréciation préexistant d'Elementor apparaît dans la base de test. Cette campagne ne constitue pas une exécution sur toutes les versions minimales annoncées par le plugin.

Le catalogue conserve un plafond de 1 000 vidéos sélectionnées, après un scan local de 10 000 fiches au maximum ; les références protégées sont traitées séparément. Les agendas ICS doivent continuer à fournir leurs occurrences : le plugin n'étend pas les récurrences RRULE/RDATE. La disponibilité régionale, l'autoplay et les règles d'intégration restent sous le contrôle des plateformes et du navigateur.

Les lectures publiques ne permettent pas de confirmer l'exécution des tâches Infomaniak, les quotas ou les accès API privés du site. L'installation du ZIP et un contrôle des deux bilans sur le WordPress réel restent nécessaires pour appliquer et vérifier ces corrections en production.

Références techniques : [YouTube videos.list](https://developers.google.com/youtube/data/reference/rest/v3/videos/list), [API Twitch](https://dev.twitch.tv/docs/api/reference/), [écritures WordPress wp_update_post](https://developer.wordpress.org/reference/functions/wp_update_post/).

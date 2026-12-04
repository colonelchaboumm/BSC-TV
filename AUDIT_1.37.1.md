# Audit BSC TV 1.37.1

## Corrections

- **Programme du jour** : une réponse arrivée pendant que le clavier se trouve sur un lien est conservée. Elle est affichée dès que le focus quitte la liste, sans attendre une nouvelle requête. Le contenu consulté ne disparaît pas sous le focus.
- **Grille des programmes** : même comportement pour les liens et les en-têtes de date, y compris si le serveur renvoie une grille vide. Les dates déployées et la position horizontale sont conservées lors du remplacement.
- **Horaires des Shorts** : les éléments de moins d'une minute montrent heures, minutes et secondes dans le programme du jour et la grille TV. La durée réelle, la place dans la grille et l'horloge commune des chaînes restent identiques. Dans la liste du jour, le choix explicite « minutes » dans Elementor reste prioritaire.

## Périmètre contrôlé

La suite locale couvre le lecteur et son horloge, la priorité et la reprise des directs, les trois chaînes, les transitions, la musique, l'import historique et quotidien, les routes serveur, les widgets Elementor et leur comportement côté navigateur. Les nouvelles régressions vérifient en particulier les mises à jour différées au clavier et les horaires courts lors des journées de 23 et 25 heures.

Résultat après correction : **36 suites, 2 525 vérifications, aucun échec** et **97 fichiers PHP/JavaScript sans erreur de syntaxe**. Les tests de navigateur de cette suite exécutent le code JavaScript dans un environnement DOM simulé. Le contrôle complémentaire dans Chrome natif n'a pas pu aboutir : la connexion locale au protocole DevTools se ferme avant de répondre. Il ne valide donc aucun parcours supplémentaire.

L'exécution locale ne prouve pas l'état des identifiants YouTube/Twitch, des tâches Infomaniak ni des médias hébergés sur le site. Ces points nécessitent une vérification sur l'installation WordPress après mise à jour. Aucun réglage d'import ou de programmation n'est changé dans cette version corrective.

# Sous-titres YouTube · 1.35.0

Le **Live Player 24/7** et le widget **Télévision et programme multichaîne** proposent maintenant un bouton **CC** à côté des commandes de lecture. Il apparaît une fois le lecteur YouTube prêt. Cliquer sur CC active les sous-titres puis affiche le choix de langue ; un second clic les désactive.

Le menu distingue les **langues de la vidéo**, y compris les pistes générées automatiquement, et la **traduction automatique YouTube** lorsque le lecteur la propose pour cette piste. Les langues et leurs noms proviennent du lecteur courant. Aucune langue n’est ajoutée artificiellement à la liste. Une vidéo sans piste exploitable garde CC désactivé. Twitch et les animations BSC ne montrent pas cette commande YouTube.

## Elementor

Dans les réglages du lecteur (ou **Vidéo · BSC TV 24/7** du widget multichaîne) :

- **Bouton CC et langues YouTube** : afficher ou masquer les commandes.
- **Activer les sous-titres au démarrage** : désactivé par défaut pour conserver le comportement précédent.
- **Langue de sous-titres souhaitée** : `auto` utilise la langue d’origine ; saisir par exemple `fr`, `en`, `de` ou `pt-BR`. Si cette langue n’est pas proposée, le lecteur garde la langue d’origine pour cette vidéo.

Dans **Style**, le bouton CC dispose des mêmes couleurs, contours, fonds, tailles et états que les autres boutons. **Langues des sous-titres** permet de personnaliser le libellé et le menu : couleurs, fond, contour, largeur, arrondis et typographie. Les réglages du lecteur autonome et ceux du widget multichaîne possèdent leurs identifiants indépendants.

Le choix du visiteur prend ensuite le pas sur le réglage initial pendant la vie du widget. Il est conservé entre les programmes et transmis lors d’un changement World/France dans le widget multichaîne. Il n’est pas enregistré dans WordPress, partagé avec les autres visiteurs ni conservé après une navigation complète.

## Lecture et disponibilité

Le lecteur officiel YouTube continue d’afficher les sous-titres dans son image. BSC TV ne télécharge ni fichier de sous-titres ni vidéo et ne traduit pas le texte lui-même. Les options CC ne changent pas la grille, l’import quotidien, la position synchronisée de la vidéo, le son ou la vitesse de lecture. Les paramètres `controls=0` et `disablekb=1` restent appliqués.

La découverte s’appuie sur `onApiChange` et les options que le lecteur expose effectivement pour son module `captions`. La sélection utilise `track`, `tracklist` et, si présente, `translationLanguages`. Ces options de pistes ne sont pas garanties dans la référence publique de l’IFrame API, qui documente surtout `fontSize` et `reload` : elles sont donc détectées à l’exécution, sans supposer leur présence. Si YouTube ne les fournit pas ou si une piste devient indisponible, CC reste désactivé et le lien vers la plateforme reste accessible. Les paramètres initiaux `cc_load_policy` et `cc_lang_pref` sont documentés par YouTube.

Sources : [référence de l’IFrame API](https://developers.google.com/youtube/iframe_api_reference#Events), [paramètres du lecteur YouTube](https://developers.google.com/youtube/player_parameters#cc_lang_pref).

## Vérification

Les contrôles couvrent l’activation/désactivation, les langues de la vidéo, les pistes automatiques, la traduction, l’absence de pistes, les erreurs SDK et la destruction d’un lecteur. L’intégration WordPress vérifie les réglages Elementor autonomes et multichaînes, ainsi que leur conservation dans les réponses de changement de chaîne.

Un test local avec le vrai lecteur YouTube sur la vidéo de démonstration Google `M7lc1UVf-VE` a confirmé l’activation CC, la sélection de la traduction française, la désactivation, le maintien de la position de diffusion et l’absence de barre d’avance. Les contrôles Chrome du changement de chaîne et de la mise en page utilisent aussi un SDK simulé. Aucun de ces tests ne modifie le site en production.

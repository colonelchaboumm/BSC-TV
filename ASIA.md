# Brewers Television Asia

La version 1.36.0 prépare une troisième antenne `asia` lors de la première visite d’un administrateur après la mise à jour. Elle apparaît dans **BSC TV → Tableau de bord · Chaînes**, puis dans ses propres menus **Programmation** et **Musique**. Aucun accès aux plateformes n’est effectué pendant cette préparation.

La chaîne possède ses propres sources, horloge synchronisée, bibliothèque musicale, catégories horaires et transitions BSC. Les réglages et grilles enregistrés de World et France sont conservés. Une chaîne `asia` déjà créée ou archivée n’est jamais remplacée ni restaurée automatiquement. L’opération reprend après un échec partiel sans recréer les sources ou les clips déjà préparés.

## Émissions craft beer

Sélection vérifiée le **1er décembre 2026**. Il s’agit de sources vidéo consacrées à la bière artisanale asiatique ; leur présence ne garantit pas une annonce de direct à venir.

| Source | Zone / langues | Chaîne vidéo | Référence |
| --- | --- | --- | --- |
| YONA YONA ALE · Yo-Ho Brewing | Japon / japonais | [YouTube](https://www.youtube.com/channel/UCO1WDLOiH8paCIcImR7sDYg) | [Brasserie](https://yohobrewing.com/) |
| ISEKADO · なりぴーちゃんねる | Japon / japonais | [YouTube](https://www.youtube.com/channel/UCvfIrI7tHaE26bfUJ3h9e5w) | [Annonce officielle de la chaîne](https://www.biyagura.jp/blog/you-tube-2/) |
| Asia Brewers Network | Asie / anglais | [YouTube](https://www.youtube.com/channel/UCvOQ3LvjZJT0qJ56y_DLoMg) | [Webcasts et entretiens](https://asiabrewersnetwork.com/insights) |
| Heart of Darkness | Vietnam / anglais | [YouTube](https://www.youtube.com/channel/UCimli3qanGixK-PaYsndNsA) | [Brasserie](https://heartofdarknessbrewery.com/pages/about-us) |
| Young Master Brewery 少爺啤 | Hong Kong / chinois et anglais | [YouTube](https://www.youtube.com/@youngmasterbrewery) | [YM TV](https://youngmasterales.com/pages/ym-tv) |
| Beer Asia | Asie du Sud-Est / anglais | [YouTube](https://www.youtube.com/channel/UCOysVbI9X8V6l7M9zmE54tw) | [Média](https://beerasia.net/) |
| BeerTengoku | Japon / anglais | [YouTube](https://www.youtube.com/channel/UCi9NrjOdMDUiuX_5--8JWgQ) | [Média](https://beertengoku.com/) |
| Magpie Brewing Co. | Corée du Sud / coréen | [YouTube](https://www.youtube.com/channel/UC2sptsaU-RwqHu2Du5Y8ydA) | [Brasserie](https://www.magpiebrewing.com/about) |

Les sources publiques existantes sont réutilisées, y compris les handles connus, avec leurs fiches BSC BDD et réglages éditoriaux. Les nouvelles sources utilisent le rapprochement BSC BDD existant : association uniquement avec une fiche correspondant exactement au lien de chaîne. Les sources déjà en brouillon, privées ou retirées conservent leur statut ; elles ne sont pas publiées à nouveau.

La sélection de l’antenne est **explicite** : elle accepte les différentes langues des sources asiatiques choisies sans récupérer tout le catalogue World. Pour ajouter ou retirer une source : **Programmation Asie → Choisir les sources de cette chaîne**. World peut continuer à diffuser ces sources dans son catalogue international.

L’import quotidien Infomaniak existant récupère les vidéos publiques, Shorts compris, et les annonces de directs disponibles. L’historique complet reprend sur plusieurs jours selon le quota et la progression déjà enregistrés. Aucun second import ni nouvelle tâche WP-Cron n’est ajouté ; le mode serveur et les identifiants API communs restent inchangés. Si le passage du jour a déjà eu lieu, les nouvelles sources attendent le lendemain. Les émissions asiatiques déjà dans le catalogue deviennent éligibles immédiatement.

La rotation utilise plusieurs sources, limite par défaut les successions à deux programmes d’une même source et admet les Shorts avec leur durée réelle. Les directs bénéficient du système existant de priorité, attente limitée et retour à la grille initiale. La grille se remplit à mesure que le catalogue est importé ; aucun horaire de direct n’est inventé.

## Musique 2000–2009, Asie + international

Le filtre indépendant accepte uniquement les années **2000 à 2009 incluses**, avec les sélections **Artistes asiatiques** et **Sélection internationale**. Une année inconnue ou une entrée non classée reste exclue. La date de mise en ligne YouTube n’est jamais utilisée pour déduire l’année musicale.

Six références de départ sont ajoutées à la bibliothèque Asie :

| Artiste | Clip | Année retenue | Sélection |
| --- | --- | --- | --- |
| Hikaru Utada | [traveling](https://www.youtube.com/watch?v=tuyZ9f6mHZk) | 2001 | Asie |
| BoA | [No.1](https://www.youtube.com/watch?v=ceZc-5p3g1w) | 2002 | Asie |
| Girls’ Generation | [Gee, version coréenne](https://www.youtube.com/watch?v=U7mPqycQ0tQ) | 2009 | Asie |
| Modjo | [Lady (Hear Me Tonight)](https://www.youtube.com/watch?v=mMfxI3r_LyA) | 2000 | International |
| Gorillaz | [Clint Eastwood](https://www.youtube.com/watch?v=1V_xRb0x9aw) | 2001 | International |
| Daft Punk | [One More Time, version Discovery](https://www.youtube.com/watch?v=FGBhQbmPwH8) | 2001 | International |

Les nouvelles références restent **inactives, en attente de validation**, avec une disponibilité non vérifiée. Le prochain passage quotidien renseigne la durée réelle, l’image et les restrictions de lecture via l’API officielle. La validation groupée existante permet ensuite de les activer dans **Musique Asie → Validation groupée**. Aucune durée ou autorisation n’est inventée et aucun fichier musical n’est téléchargé.

La préparation copie également jusqu’à 100 clips déjà validés des autres bibliothèques, si leur année connue se situe dans cette décennie. Leur disponibilité, leurs références de validation et leur durée sont conservées ; les originaux ne sont pas modifiés. Ce sont des copies indépendantes pour la programmation Asie. Un clip retiré n’est pas recréé lors d’une reprise de la préparation.

Quatre plages modifiables sont proposées : matin 06–10 h, journée 10–18 h, soirée 18–00 h et nuit 00–06 h, selon le fonctionnement musical existant en Europe/Paris. Les six références initiales appartiennent aux quatre plages ; leur répartition peut être affinée par clip ou avec des playlists distinctes. Les interludes sont activés en insertion flexible après les émissions de 40 minutes ou plus. Les quatre animations BSC et leur musique d’identité sont disponibles et configurables séparément pour Asie.

Les filtres d’origine s’enregistrent désormais dans les formulaires de clips. La lecture de la bibliothèque applique le filtre de chaîne avant la limite de 1 000 entrées, pour qu’une troisième bibliothèque reste visible même si World et France comptent déjà plus de 1 000 clips à elles deux.

## Widgets et page du live

Dans **Télévision et programme multichaîne**, les nouveaux réglages par défaut incluent World, France et Asie. Les sélections explicites déjà enregistrées sont conservées : ajouter **Chaîne Asie · BSC TV** dans **Choix et ordre des chaînes**, ou choisir **Toutes les chaînes actives**. La grille TV et la pastille proposent également le mode **Toutes les chaînes**.

L’URL `/le-live/?bsc_tv_channel=asia` ouvre l’onglet Asie si le widget de cette page inclut cette chaîne. Le changement de chaîne actualise le lecteur et le programme du jour ensemble, sans maintenir plusieurs lecteurs actifs. Depuis la version 1.36.1, le logo est l’image **ASIAbrew.png** fournie par BSC, intégrée sans retouche dans `assets/media/station-asia.png`. L’ancien repère typographique est remplacé à la lecture des réglages des chaînes existantes, sans réimport ni modification de leurs horloges. Les logos personnalisés restent prioritaires et l’image reste remplaçable depuis le tableau de bord ou Elementor. L’ancien fichier SVG reste fourni pour les liens déjà enregistrés.

La recherche des sources existantes inclut désormais les fiches protégées par mot de passe : la préparation ne doit pas créer une copie publique d’une source volontairement masquée. Ces sources restent exclues de la sélection et de l’import automatique.

Les widgets dédiés restent disponibles : `[bsc_tv_player station="asia"]`, `[bsc_tv_day station="asia"]`, `[bsc_tv_daily_grid station="asia"]`. Polices, couleurs, contrôles, logos et mise en page utilisent les réglages Elementor existants.

## Vérification

`tests/asia-integration.php` utilise une copie jetable de WordPress et le véritable Elementor : installation idempotente et reprise, respect des brouillons/corbeilles, association BSC BDD existante, import partagé, sélection des sources et des années, bibliothèques dépassant 1 000 clips, durées des Shorts, rotation multichaîne, vues et changement de chaîne. Les appels réseau sont bloqués pendant ce test. Les parcours existants World/France restent couverts par leurs suites.

Le ZIP doit être installé sur WordPress pour appliquer cette évolution au site. La génération du ZIP et la publication sur Git ne déploient pas le plugin sur le site.

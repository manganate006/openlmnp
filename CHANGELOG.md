# Changelog

Toutes les évolutions notables d'OpenLMNP. Format inspiré de [Keep a Changelog](https://keepachangelog.com/fr/).

## [Non publiée]

### Corrections

- **Liasse : le capital restant dû au 31 décembre (case 156 du 2033-A) était celui de la
  première échéance du prêt**, quelle que soit l'année, donc faux dès la deuxième année et
  figé ensuite. Le tri de l'échéancier par numéro de mois passait avant le tri « dernière
  échéance de l'année ». Le serveur MCP (`get_loan`) renvoyait la même valeur. Le résultat
  fiscal n'est pas touché : intérêts et assurance étaient lus et additionnés correctement.
  Signalé par @alexandrebru83 (#22)

## [1.6.11] - 2026-10-23

### Sécurité

Version corrective, **à installer sans attendre** sur toute instance accessible depuis Internet.

- **PHP 8.4.27** dans l'image Docker (au lieu de 8.4.24). Cette version corrige deux failles
  critiques de PHP, [CVE-2026-109618](https://www.cve.org/CVERecord?id=CVE-2026-109618) et
  [CVE-2026-109619](https://www.cve.org/CVERecord?id=CVE-2026-109619), qui permettent
  d'exécuter du code à distance sans authentification sur toute installation PHP qui répond à
  des requêtes web ([bulletin PHP du 21 octobre 2026](https://www.php.net/archive/2026.php#2026-10-21-5)).
  Le code d'OpenLMNP n'est pas en cause et ne change pas
- La construction de l'image échoue désormais si PHP est antérieur à 8.4.27
- **Script d'installation Proxmox** : la mise à jour met aussi à niveau les paquets PHP du
  conteneur
- **Avis de sécurité dans l'application** : la réponse du check-in quotidien de télémétrie
  peut désormais porter des avis de sécurité. Ils s'affichent en bandeau en haut du panel,
  pour les administrateurs seulement, tant que la version installée est concernée, et
  disparaissent après la mise à jour. Rien de plus n'est envoyé ; une instance qui a coupé
  la télémétrie (`TELEMETRY_ENABLED=false`) ne reçoit pas ces avis

**Pour mettre à jour** :

- avec l'image Docker : `docker pull manganate06/openlmnp:latest`, puis recréez le conteneur
  avec la même commande `docker run` (vos données, dans les volumes, ne sont pas touchées) ;
- sans Docker : mettez à jour le PHP de votre serveur par son gestionnaire de paquets (8.4.27,
  ou 8.3.36 sur la branche 8.3). Mettre à jour OpenLMNP seul ne suffit pas.

## [1.6.10] - 2026-10-01

### Sécurité

Suite de l'avis [GHSA-j4gm-g8m8-93x2](https://github.com/manganate006/openlmnp/security/advisories/GHSA-j4gm-g8m8-93x2) :
les points de gravité moyenne et faible du même signalement.

- **Outils MCP de consultation** : calculer un exercice, comparer micro-BIC et réel ou lancer
  une simulation n'enregistre plus rien. Ces outils créaient l'exercice et le recalculaient
  au passage, y compris l'exercice suivant quand il était clôturé. Le simulateur de
  l'application suit la même règle
- **Limite d'appels MCP** : `MCP_RATE_LIMIT` (60 par minute et par compte par défaut) est
  désormais appliquée ; elle n'était qu'affichée
- **Journal des appels MCP** : il n'enregistre plus le contenu des fichiers importés, les
  URL signées ni les valeurs longues, et se purge chaque jour au-delà de
  `MCP_AUDIT_RETENTION` jours (90 par défaut)
- **Serveur MCP local** (`php artisan mcp:start`) : sur une instance à plusieurs comptes,
  sans `OPENLMNP_MCP_USER`, il ne montre plus aucune donnée au lieu de celles de tous les
  comptes
- **Import de document par URL** : plus de plages d'adresses internes refusées, et la
  connexion se fait à l'adresse vérifiée. Le contenu doit correspondre à son extension
  (un fichier HTML nommé `.pdf` est refusé)
- **Export MCP des justificatifs** : le lien de téléchargement fonctionne enfin (une heure),
  et les archives sont supprimées au bout de 24 heures
- **HTTPS** : en-tête HSTS et cookie de session `Secure` sur les requêtes servies en HTTPS
- Récapitulatifs des assistants échappés, code INSEE validé, libellés du FEC sans tabulation
  ni saut de ligne, formules CSV précédées d'espaces neutralisées, chemin des fichiers d'un
  exercice retiré de `get_fiscal_year`, réponse 401 au lieu d'une erreur 500 sur `/mcp`
- Dépendances : Laravel 13.34, league/commonmark 2.10.3, league/flysystem 3.36
  (`composer audit` sans avis)

## [1.6.9] - 2026-10-01

### Sécurité

Version corrective, **à installer sans attendre** sur toute instance qui a plusieurs comptes
ou qui est ouverte sur Internet. Le détail est dans l'avis
[GHSA-j4gm-g8m8-93x2](https://github.com/manganate006/openlmnp/security/advisories/GHSA-j4gm-g8m8-93x2).
Merci à [@ptitzgeg-on-git](https://github.com/ptitzgeg-on-git), qui a signalé ces failles en
privé avec un correctif et ses tests.

- **Justificatifs, photos et imports** : un compte ne peut plus lire, effacer ni importer un
  fichier rangé dans le dossier d'un autre compte
- **Liasse et FEC** : chaque compte a désormais son propre dossier de génération
- **Compte démo public** : son nom, son e-mail, son mot de passe, l'accès MCP et ses jetons ne sont
  plus modifiables depuis l'interface
- **Recueil d'avis** : un compte ne peut plus modifier le retour d'un autre
- **Exports CSV** : un libellé qui commence par `=`, `+`, `-` ou `@` n'est plus interprété
  comme une formule par Excel ou LibreOffice
- **Mises à jour** : le dépôt par défaut est désormais `manganate006/openlmnp`. L'ancien
  défaut visait un compte GitHub qui n'appartenait pas au projet. **Installation sans Docker
  (script LXC ou `git clone`)** : vérifiez que la page « Mises à jour » affiche bien ce dépôt
- **En-tête Host** : quand `APP_URL` porte un nom de domaine, les requêtes adressées à un
  autre nom sont refusées (erreur 400). Si votre instance est aussi ouverte par une IP ou un
  autre nom, ajoutez-les dans `TRUSTED_HOSTS` (liste séparée par des virgules). Rien ne
  change si `APP_URL` vaut `localhost` ou une IP, ce qui est le cas par défaut avec Docker

## [1.6.8] - 2026-09-26

### Ajouts

- **Le détail du résultat, en annexe du PDF.** Après le 2033-B, une annexe permet de refaire
  chaque ligne à la main, seul ou avec un expert-comptable : pour chaque bien, les recettes
  et commissions, chaque charge avec sa date, sa catégorie, sa ligne (242 ou 244) et son
  affectation, le calcul de la quote-part sur les charges partagées, les intérêts et
  l'assurance des emprunts ; puis le plafonnement des amortissements (art. 39 C) étape par
  étape et le suivi des déficits antérieurs, millésime par millésime — de quoi vérifier les
  cases 5GA à 5GJ de la 2042-C-PRO
  ([#13](https://github.com/manganate006/openlmnp/issues/13))
- **Un contrôle de plus** sur l'écran de télédéclaration et dans le PDF : la partie B du
  2033-B (310 + 318 − 350) doit retomber sur le résultat fiscal de l'exercice
- Le **rapport de diagnostic** couvre le passage au résultat : lignes du 2033-B, totaux par
  bien, plafonnement et déficits. Toujours sans libellé de charge ni nom de banque

### Corrections

- **2033-B, ligne 360** : elle affichait le report d'amortissements différés sous
  l'intitulé « Déficits antérieurs imputés ». Elle reste désormais à zéro : en location
  meublée non professionnelle, les déficits antérieurs ne s'imputent pas sur la liasse,
  l'administration les reprend en cases 5GA à 5GJ de la 2042-C-PRO. Le bénéfice à reporter
  en 5NA est donc celui d'avant imputation (lignes 352 et 370, égales)
- **2033-B, ligne 350** : les amortissements différés des années passées, déduits cette
  année, n'apparaissaient nulle part ; la partie B ne se refaisait donc pas à la main dès
  qu'un report était consommé
- **2033-B d'un bien assujetti à la TVA** : les recettes et charges y étaient comptées TTC,
  alors que le résultat de l'exercice les prend hors taxe. Les deux sont maintenant calculés
  selon les mêmes règles, quote-part comprise, au centime près

Si vous avez déjà déposé une liasse avec des amortissements différés antérieurs, comparez
les lignes 350 et 360 avec celles de cette version. Le résultat
fiscal de l'exercice (352/354) et la 2042-C-PRO ne changent pas.

## [1.6.7] - 2026-09-15

### Ajouts

- **Noter le dépôt de votre liasse.** Générer le PDF ou recopier les cases ne dépose rien :
  seule l'administration le fait, et elle vous en rend la preuve — un certificat de dépôt pour
  une saisie en ligne, un compte rendu de traitement pour un envoi EDI. Un bouton
  **« Dépôt »**, en haut de l'écran de télédéclaration et sur chaque ligne de la page
  Exercices, enregistre sa date et son numéro. Un badge **Déposée** distingue alors, dans la
  liste, la liasse transmise de la liasse simplement imprimée, et vos assistants connectés en
  MCP peuvent la lire.
  Rien n'est deviné : sans votre saisie, l'exercice reste sans marque. Pour effacer un dépôt
  noté par erreur, videz la date — le numéro d'accusé s'en va avec elle, un accusé sans date
  ne prouvant rien

- **Un déploiement en un clic sur les PaaS auto-hébergés.** Un fichier
  `docker-compose.coolify.yml` à la racine du dépôt : sur Coolify, *New Resource* →
  *Docker Compose (Empty)*, on le colle, et la plateforme s'occupe du domaine, du
  certificat et du reverse proxy. Le même fichier convient à Dokploy, Easypanel ou
  Portainer en réglant `APP_URL` à la main. Les points de vigilance — les deux volumes à
  conserver, le schéma obligatoire dans `APP_URL` — sont dans
  [docs/INSTALLATION.md](docs/INSTALLATION.md)
- **`UPDATE_SELF_APPLY_HINT`** : la consigne affichée quand la mise à jour en place est
  désactivée. Sans elle, l'application répond « cette instance tourne sur une image Docker
  immuable, faites `docker pull` » — vrai pour l'image officielle, faux sur un serveur qui
  n'a pas Docker. Un gestionnaire de paquets qui prend les mises à jour en charge y met
  désormais la sienne. Rien ne change pour l'image Docker

### Corrections

- **`APP_NAME` et `TRUSTED_PROXIES` se règlent enfin par `-e`.** Les deux étaient
  documentés comme modifiables à l'exécution, mais l'entrypoint ne les recopiait pas vers
  `.env` : en Docker, `-e APP_NAME=…` ne faisait **rien**, sans le moindre message. Le
  second n'est pas cosmétique — derrière un reverse proxy, c'est lui qui décide si les
  en-têtes `X-Forwarded-*` sont crus, donc si l'application se sait en HTTPS

## [1.6.6] - 2026-09-10

### Ajouts

- **Un bandeau de consentement aux traceurs**, avec Consent Mode v2. La mesure d'audience
  n'est activée qu'après votre accord explicite ; refuser est aussi simple qu'accepter, et
  l'application fonctionne à l'identique dans les deux cas.
  ⚠️ **En auto-hébergement, rien ne change** : sans conteneur de mesure configuré, aucun
  traceur n'est chargé et aucune question ne vous est posée
- **`CONSENT_COOKIE_DOMAIN`** (facultatif, vide par défaut) : élargit la portée du cookie de
  consentement à un domaine, pour la partager entre plusieurs sous-domaines d'une même
  installation. Laissé vide, le cookie reste limité à l'hôte qui l'a posé

### Corrections

- **Vos amortissements déjà pratiqués ne se comptent plus deux fois.** Si vous aviez recopié
  le cumul de votre cabinet, le logiciel reconstituait par-dessus les mêmes exercices et
  ajoutait les deux : la case 030 valait le double. Un utilisateur l'a signalé avec les
  chiffres qui le prouvent — 9 496 € affichés pour 4 736 € déclarés. L'éditeur d'amortissements
  gagne une colonne **« Couvert jusqu'à »**, l'assistant de reprise la renseigne tout seul, et
  le champ passe en rouge si un cumul est saisi sans elle
- **Sur un bien partiellement loué, la quote-part s'appliquait deux fois** aux travaux et au
  mobilier non dédiés à la location : leur dotation valait le carré de la quote-part au lieu de
  la quote-part. Un bien loué à 60 % amortissait 36 % de ses travaux, et la ligne se
  contredisait elle-même — sa valeur brute, elle, n'appliquait la quote-part qu'une fois.
  ⚠️ Si vous êtes concerné, vos dotations **augmentent** : relancez « Recalculer la chaîne »
  depuis la page Exercices pour que vos exercices déjà enregistrés le reprennent
- **La part du terrain accepte les décimales dans l'assistant de reprise.** Sa cellule refusait
  17,5 % — une valeur d'acte ordinaire — et tronquait à 17 ce qui passait quand même. Sur un
  bien à 175 000 €, cela déplaçait 875 € de base amortissable
- **Un écart « proche » vous dit maintenant d'où il vient.** Sous 1 %, l'écran de contrôle de la
  reprise affichait un badge sans un mot d'explication. Il nomme désormais la cause — une
  convention de prorata, au jour chez nous, au mois chez beaucoup de cabinets — et précise que
  **c'est le chiffre de votre liasse déposée qu'il faut conserver**, pas le nôtre

## [1.6.5] - 2026-09-08

### Ajouts

- **Vos frais de notaire et d'agence ont désormais quatre traitements possibles**, à aligner
  sur ce qu'a fait votre comptable. Au trio existant — amortis, passés en charges, non repris
  — s'ajoute **« Intégrés au coût du bien »** : les frais rejoignent alors le prix, se
  répartissent terrain / bâti comme lui, et s'amortissent au rythme de chaque composant.
  C'est le traitement que décrit le plan comptable, et c'est celui que retiennent beaucoup de
  cabinets. Votre base amortissable augmente en conséquence
- **Une annexe « Détail des immobilisations »**, dans le PDF comme sur l'écran de
  télédéclaration : une ligne par actif, avec son origine, la ligne du 2033-C où il atterrit,
  sa valeur brute, sa dotation et son cumul. Un tableau agrégé ne dit pas ce qu'il contient ;
  on peut désormais remonter n'importe quel montant de la liasse jusqu'à ce qui l'a produit
- **Un bouton « Rapport de diagnostic »** en haut des pages *Amortissements* et
  *Télédéclaration*. Il rassemble en un texte tout ce qui produit vos amortissements et votre
  liasse — valeurs saisies, base amortissable et sa provenance, chaque composant avec sa base,
  sa durée et sa date de départ, travaux, mobilier, lignes de liasse obtenues et écarts. À
  copier ou télécharger, puis à joindre à une demande d'aide. Il ne contient **ni nom, ni
  adresse, ni commune, ni adresse e-mail**, et **ne part nulle part tout seul**. En ligne de
  commande : `php artisan openlmnp:diagnostic`
- **La ligne du 2033-C de vos travaux et de votre mobilier est maintenant réglable.** Elle
  était figée — travaux en agencements, mobilier en autres —, si bien qu'un cabinet qui
  classait des travaux de gros œuvre en constructions ne pouvait pas être reproduit. Sans
  effet si vous n'y touchez pas
- Le PDF contient enfin la section **2031-SD**, que l'écran affichait déjà et que le document
  annonçait sans la produire

### Corrections

- **Vos frais d'acquisition amortis ne sont plus présentés en immobilisations
  incorporelles** (cases 014/016, ligne 410/500) mais avec les corporelles (cases 028/030,
  ligne 430/520). Un frais d'acquisition capitalisé fait partie du coût de l'immobilisation
  qu'il a servi à acquérir. Le **total de vos immobilisations ne change pas** — seule leur
  présentation change. C'est l'issue #11 : un utilisateur y découvrait au bilan une ligne
  « incorporelles » de 8 900 € que rien n'expliquait, et il avait raison de s'en étonner
- **L'aide de la fiche du bien affirmait que « prix d'achat + frais de notaire » servait de
  base d'amortissement.** C'était faux, et cette phrase contredisait une autre ligne de la
  même fiche. Elle est remplacée par la formule réelle et par ce que devient chaque euro de
  frais sous les quatre traitements
- **Le libellé du réglage annonçait « Amortis (incorporés au coût du bien) »** alors que le
  logiciel en faisait une immobilisation distincte. Le libellé promettait un traitement, le
  calcul en appliquait un autre : les deux options portent désormais chacune son nom
- **Modifier une surface ne recalait plus rien.** La quote-part change la base amortissable,
  mais le recalage des composants ventilés en pourcentage surveillait un attribut calculé au
  lieu des deux colonnes de surface : il ne se déclenchait donc jamais sur ce chemin
- **Sur un bien assujetti à la TVA, la valeur brute des travaux et du mobilier était portée
  au bilan TTC** alors que leur amortissement se calcule sur le HT. Les cases 028/044 et la
  ligne 490 étaient majorées de la TVA, et la ligne ne s'amortissait jamais entièrement
- **La quote-part ne s'appliquait aux frais d'acquisition que sur une résidence principale**,
  alors qu'elle s'applique toujours à la valeur du bien. Un bien partiellement loué portait
  donc 100 % de ses frais face à une base déjà proratisée
- L'écran de contrôle de la reprise compare désormais le **total** des immobilisations brutes
  (case 044) et non la seule case 028 : deux cabinets présentent les mêmes frais sur deux
  lignes différentes sans qu'aucun ait tort, et le total ne dépend pas de cette convention
- L'outil MCP `generate_tax_return` annonçait « 2031, 2033-A à 2033-G » quand le document n'en
  contenait que quatre. L'annonce est désormais **dérivée du document**, dans les deux sens

## [1.6.4] - 2026-09-07

### Corrections

- **Prolonger sa démonstration affichait une erreur et n'envoyait jamais le lien de reprise.**
  Le bac à sable était pourtant bien prolongé de 7 jours : l'échec survenait après
  l'enregistrement, au moment de composer le message. Le rappel envoyé avant effacement
  souffrait du même défaut, à ceci près que personne ne pouvait le voir — il part d'une tâche
  planifiée, sans écran pour en rendre compte. Aucun rappel n'avait encore échoué faute de
  compte réunissant les conditions d'envoi ; le premier bac à sable prolongé l'aurait
  déclenché.
- **Un bac à sable prolongé affichait « 167:59:40 ».** Le compte à rebours était conçu pour les
  24 heures d'une démonstration ordinaire ; sur les 7 jours d'une prolongation, il rendait un
  nombre d'heures à trois chiffres que personne ne convertit de tête. Au-delà de 24 heures il
  compte désormais en jours, et garde l'horloge à la seconde sur la dernière journée, là où
  elle porte l'urgence.
- **Le lien de création de mot de passe d'un nouveau client pouvait partir à la mauvaise
  adresse.** Quelqu'un qui essayait la démonstration en laissant une première adresse, puis
  s'abonnait avec une seconde, recevait son accès à l'ancienne. C'est désormais toujours
  l'adresse de l'abonnement qui reçoit.
- La tâche planifiée qui envoie ces rappels **signale désormais ses échecs** au lieu de se
  terminer normalement en annonçant « Rappels envoyés : 0 ». Un envoi en échec n'étant jamais
  marqué comme fait, il était repris à chaque passage horaire sans que rien ne l'indique.

## [1.6.3] - 2026-09-06

### Corrections

- **Le logiciel prévient maintenant au moment où vous changez le prix du bien.** Un montant
  d'amortissement saisi en euros ne suit pas la valeur du bien — c'est sa raison d'être — mais
  la somme peut alors dépasser ce qu'il y a à amortir. Ce dépassement ne se découvrait qu'à la
  génération de la liasse, des semaines après le geste qui l'avait créé. L'avertissement paraît
  désormais à l'enregistrement du bien, chiffré, avec un bouton qui mène à l'écran des
  amortissements. Un bien entièrement ventilé en pourcentage ne produit aucun message : ses
  montants ont suivi, il n'y a rien à signaler
- **Un composant ventilé en pourcentage suit désormais la base dans tous les cas.** Il cessait
  de la suivre dès qu'un montant saisi faisait déborder le total : le recalage abandonnait
  alors *tout*, laissant les composants en pourcentage calculés sur une valeur du bien qui
  n'existait plus. L'écran affichait en conséquence deux chiffres contradictoires — un écart au
  bandeau, un autre déduit des compteurs. Les deux concordent maintenant par construction

## [1.6.2] - 2026-09-06

### Ajouts

- **L'écran des amortissements répare lui-même une ventilation devenue incohérente.** Quand
  les composants dépassent la base amortissable — parce que la valeur du bien ou la part du
  terrain a changé après la ventilation — un bandeau chiffre l'écart et propose de recaler
  d'un clic. Jusqu'ici l'écran ne signalait rien à l'ouverture **et refusait tout
  enregistrement** : l'utilisateur était enfermé, sans autre issue qu'une commande console
  que personne n'a sur une instance hébergée. Le recalage recalcule chaque composant depuis
  son pourcentage ; il prévient qu'une base saisie à la main sera réécrite, et c'est
  l'utilisateur qui décide

## [1.6.1] - 2026-09-06

### Corrections

- **Les justificatifs d'une charge n'étaient consultables nulle part.** La vignette du fichier
  n'était pas cliquable et aucun écran ne permettait d'ouvrir une pièce jointe : le seul moyen
  d'en ressortir une était l'export ZIP des exercices. Les fichiers s'ouvrent et se téléchargent
  désormais depuis la charge, comme les photos de bien le permettaient déjà (signalé par
  cocool97, issue #12)
- **L'export ZIP des justificatifs en oubliait certains, sans le dire.** Un fichier déposé avant
  le déplacement de la racine de stockage n'était pas trouvé, donc pas archivé, et rien ne le
  signalait — alors que le téléchargement à l'unité le servait correctement. Une archive
  incomplète qui se présente comme complète est le pire cas pour un document d'archivage
- **La colonne « Docs » est visible par défaut** sur les charges, le mobilier et les travaux :
  elle compte les pièces jointes de chaque ligne, et permettait déjà de repérer une charge sans
  justificatif — mais il fallait savoir aller l'activer dans le sélecteur de colonnes. Coût
  mesuré sur un écran de 361 px : la table des charges passe de 716 à 775 px, en deçà des
  797 px déjà en vigueur (suggéré par cocool97, issue #12)
- **Dupliquer une charge échouait dès que la colonne « Docs » était affichée.** L'agrégat
  `documents_count` posé par cette colonne était recopié par la duplication vers une colonne
  qui n'existe pas en base. Le défaut existait déjà pour qui activait la colonne à la main
- **Un justificatif déposé sans libellé était perdu sans le dire.** Le libellé était
  obligatoire, la section « Pièces justificatives » est repliée par défaut, et le message
  d'erreur tombait donc hors du champ de vision : l'utilisateur croyait avoir joint sa pièce
  alors que rien n'était enregistré et que le fichier restait dans le répertoire temporaire.
  Le libellé se pré-remplit désormais avec le nom du fichier déposé — il reste modifiable, et
  une saisie n'est jamais écrasée (signalé par cocool97, issue #12)
- **Une ventilation en pourcentage ne suivait plus la valeur du bien.** Baisser le prix ou
  monter la part du terrain rétrécissait la base amortissable en laissant les composants à leur
  ancien montant : la ventilation se retrouvait au-dessus de la base, et l'utilisateur ne
  l'apprenait qu'en générant sa liasse. Les composants ventilés en pourcentage sont désormais
  recalculés dès que la base change, quel que soit l'écran ou l'outil qui la modifie. Une base
  **saisie à la main** reste intouchée — c'est un choix explicite — et l'écart éventuel continue
  d'être signalé par les contrôles de cohérence (signalé par cocool97, issue #11)

## [1.6.0] - 2026-09-05

### Ajouts

- **La liasse vérifie désormais sa propre cohérence.** Deux montants que les formulaires
  calculent séparément sont rapprochés, dans le PDF comme sur l'écran de télédéclaration :
  la case **044** du 2033-A face à la ligne **490** du 2033-C (total des immobilisations
  brutes), et la ligne **572** face à la ligne **254** du 2033-B (dotation de l'exercice).
  C'est le contrôle demandé dans l'issue #10, en complément de la correction de calcul
  livrée en 1.5.0
- Le contrôle des immobilisations a **trois** issues, et pas deux. Un écart ne veut pas dire
  une erreur : il vaut exactement la part de votre base amortissable qui n'est rattachée à
  aucun composant. Ventiler partiellement est autorisé — l'écran l'affiche alors en
  **orange**, avec ce que ça implique : *cette part ne s'amortira pas*. Le **rouge** est
  réservé au cas inverse, des composants qui dépassent la base, en général parce que la
  valeur du bien ou la part du terrain ont changé après la ventilation
- **Les cases 044 et 048 du 2033-A sont enfin affichées** : elles étaient calculées et
  visibles nulle part, ni dans le PDF, ni à l'écran, ni dans l'export CSV. Qui recopiait le
  CSV dans son formulaire laissait donc deux vraies cases Cerfa vides
- L'aide de la télédéclaration explique les deux contrôles et ce que signifie un
  avertissement orange

### Corrections

- **Le PDF et l'écran pouvaient se contredire sur la même liasse.** Le contrôle 572 = 254
  était écrit à deux endroits avec deux comparaisons différentes — l'une stricte, l'autre
  non. Les deux s'accordaient en pratique, mais rien ne le garantissait. Les contrôles
  n'ont plus qu'une seule source, que les deux écrans se contentent d'afficher
- **`ack_number` était annoncé sans pouvoir exister.** Le numéro d'accusé de réception
  figurait dans le modèle des exercices et était renvoyé par deux outils MCP, alors
  qu'aucune colonne ne le portait en base : le champ ne pouvait jamais avoir de valeur. La
  colonne est créée. Elle reste vide sur les exercices existants — reconstituer après coup
  un numéro d'accusé serait l'inventer

### Interne

- Un garde-fou parcourt désormais **tous** les modèles et vérifie que chaque champ déclaré
  assignable existe bien en base. Le défaut s'était produit deux fois de suite au même
  endroit (`transmitted_at`, puis `ack_number`) sans jamais donner de symptôme : sous
  SQLite, filtrer sur une colonne inexistante ne lève aucune erreur et rend **toutes** les
  lignes. Le contrôle ne liste rien, il dérive de la déclaration du modèle : ajouter un
  champ sans sa migration le fait échouer tout seul

## [1.5.0] - 2026-09-05

> ⚠️ **Cette version change des liasses fiscales déjà générées.** La correction du tableau
> 2033-D (cases 982/983/984, détaillée plus bas) modifie ce que l'application imprime :
> régénérer une liasse produite par une version antérieure donnera un document différent —
> c'est voulu, l'ancien était faux. `php artisan openlmnp:repair-deficits` reconstitue le
> suivi sur les dossiers déjà tenus, en mode rapport par défaut.
>
> Ce que cet avertissement ne dit **pas** : qu'une liasse déjà déposée serait en cause. La
> première version publiée de ce logiciel date du 2 juillet 2026, soit après la campagne de
> dépôt du printemps 2026 — aucune liasse produite par une version publiée n'a donc pu partir
> dans une campagne ordinaire. Si vous avez déposé une déclaration rectificative à partir
> d'une liasse générée ici, en revanche, relisez-la.

### Ajouts

- **La démonstration annonce sa durée de vie, et on peut en repartir avec ses données.** Un
  bac à sable de démonstration s'efface au bout de quelques heures, mais rien ne le disait :
  ni les boutons qui y mènent, ni l'application une fois dedans. Un compteur permanent affiche
  désormais le temps restant, et des rappels s'échelonnent avant l'échéance — un bandeau
  discret d'abord, une fenêtre au dernier moment
- **On peut revenir sur sa démonstration.** La session se fermait bien avant le bac à sable :
  qui revenait trois heures plus tard tombait sur l'écran de connexion et concluait que tout
  était perdu, alors que ses données étaient intactes et simplement inaccessibles — le compte
  de démonstration n'ayant aucun mot de passe connu de personne. Un **lien de reprise** est
  désormais envoyé par e-mail et rouvre le bac à sable directement. Traitez-le comme une clé :
  il n'authentifie pas, il ouvre
- **Prolongation de la démonstration**, contre une adresse e-mail et un consentement explicite,
  avec le lien de reprise dans le même envoi. Les rappels déjà vus sont remis à zéro : la
  prolongation redonne un parcours complet, pas un décompte qui reprend où il en était
- **Ce qui a été saisi pendant la démonstration survit à l'ouverture d'un compte.** Le compte
  de démonstration *devient* le compte définitif : aucune donnée n'est déplacée, rien n'est à
  réimporter. Si l'adresse est déjà rattachée à un compte existant, ou si le bac à sable a
  expiré entre-temps, un compte neuf est créé comme avant — deux comptes ne sont jamais fusionnés
- **Le sort des données d'exemple est demandé une fois**, à la première connexion du compte
  ainsi ouvert : tout garder, ne garder que ses propres saisies (les totaux des exercices
  conservés sont recalculés), ou repartir de zéro. Chaque option annonce le nombre réel de
  biens et d'exercices qu'elle supprimerait, et **le choix ne se rejoue pas**
- L'aide contextuelle du tableau de bord décrit le décompte, la prolongation, le lien de
  reprise et le choix des données d'exemple, avec leurs deux pièges

- **Un assistant « Reprendre un dossier existant », en cinq étapes.** Accessible depuis
  l'écran de premier lancement (« J'ai déjà une comptabilité LMNP ») et depuis les exercices
  fiscaux, il reprend un dossier tenu par un cabinet **à partir de la seule dernière liasse**,
  sans ressaisir un exercice passé : votre situation, votre bien, vos amortissements, vos
  reports, puis un contrôle. **Chaque montant demandé porte le numéro de la case Cerfa où le
  lire** — 2033-D case 870 pour les amortissements différés, 2033-A case 030 pour le cumul,
  2033-A case 028 pour les immobilisations brutes, 2033-D cases 980 à 984 pour les déficits
- L'étape des amortissements commence par un **choix de méthode**, avantages et inconvénients
  affichés : *recopier les lignes de sa liasse* (une dizaine de champs, mais les chiffres
  restent exactement ceux du comptable) ou *répartir automatiquement la base* (un clic, mais
  un plan différent du sien). La grille qui suit est l'éditeur d'amortissements existant, avec
  ses deux modes — la reprise ne les réinvente pas, elle les propose au bon moment
- **L'étape de contrôle est la fonctionnalité.** Elle met face à face ce que dit la liasse et
  ce que l'application reconstitue, ligne par ligne, et nomme les causes probables d'un écart
  par ordre de fréquence. Quand l'écart correspond aux frais d'acquisition, un bouton les
  bascule en charges et rejoue le contrôle sur place
- Rien n'est écrit dans les exercices fiscaux avant la fin du parcours : un assistant
  abandonné en route ne laisse pas derrière lui un exercice dont toute la chaîne de reports
  lirait les montants
- **Reprendre une comptabilité tenue par un cabinet, sans ressaisir les exercices passés.**
  Un exercice peut désormais porter des **soldes d'ouverture** recopiés de la liasse N-1 :
  amortissements réputés différés (2033-D case 870 ou 2033-B case 318), déficits reportables
  par millésime (2033-D cases 980-984), cumul d'amortissements déclaré (2033-A case 030) et
  provenance de la saisie. Jusqu'ici le report d'amortissements différés se lisait
  **uniquement** dans l'exercice N-1 présent en base : celui qui arrivait d'un cabinet, et
  n'avait donc aucun exercice antérieur dans l'application, perdait purement et simplement
  son report. Créer un exercice sans son prédécesseur n'est plus refusé lorsque des soldes
  d'ouverture sont saisis, et la liste des exercices porte un badge « Reprise »
- Le cumul d'amortissements d'ouverture est une donnée de **contrôle** : il sert à comparer
  ce que l'application reconstitue à ce que le cabinet a déclaré, et n'entre jamais dans un
  calcul — l'y faire entrer reviendrait à compter deux fois le même amortissement
- **Un exercice N-1 vide ne peut plus effacer un solde d'ouverture en silence.** Un exercice
  créé par erreur puis jamais alimenté portait un report de 0 € qui l'emportait sur les
  12 000 € recopiés de la liasse, sans aucun signal. Le solde saisi est désormais conservé,
  et la situation est signalée dans la liste des exercices tant que l'exercice vide subsiste
- **Les déficits reportables sont enfin suivis pour eux-mêmes.** Chaque exercice porte son
  stock de déficits antérieurs, ce qui en a été imputé sur le bénéfice, ce qui reste à
  reporter, et le détail par millésime. L'imputation part du millésime le plus ancien et
  s'arrête à dix ans : un déficit né en 2015 s'impute de 2016 à 2025, et disparaît en 2026
  (CGI art. 156, I-1° ter ; BOI-BIC-CHAMP-40-20 § 250). L'amortissement réputé différé, lui,
  se reporte sans limite de durée (art. 39 C, II-3) — ce ne sont pas les mêmes règles, et ce
  n'était pas le même compteur
- **Un contrôle de reprise, chiffre à chiffre.** Un service compare la liasse du dernier
  exercice bouclé par le cabinet à ce que l'application reconstitue : immobilisations brutes
  (2033-A case 028), amortissements cumulés (case 030), amortissements différés (2033-D case
  870), déficits restants (case 984) et résultat (2033-B cases 352/354). Verdict par ligne :
  vert jusqu'à 1 € d'écart — une liasse est arrondie à l'euro —, ambre jusqu'à 1 %, rouge
  au-delà, avec les causes probables classées par fréquence : date de mise en location, part
  du terrain, frais d'acquisition passés en charges, composant manquant, valeur vénale au
  lieu du prix d'acquisition. Certaines pistes sont *corroborées* par les données du dossier
  quand celles-ci les appuient — l'écart vaut exactement les frais de notaire, par exemple.
  L'écran qui l'affiche arrive avec l'assistant de reprise
- L'outil MCP `get_fiscal_year` expose les soldes d'ouverture et le suivi des déficits
  (lecture seule : aucun outil MCP ne les écrit)
- **Un plan d'amortissement fidèle à celui du cabinet.** Date de départ par composant (pour
  un passage au réel plusieurs années après la mise en location, ou une toiture refaite en
  cours de route), composants à nom libre hors catalogue, ligne Cerfa explicite par composant,
  dotations recopiées telles quelles et cumuls d'amortissements d'ouverture par actif. Les
  frais d'acquisition peuvent être **amortis, passés en charges ou non repris** : c'est le
  choix le plus fréquemment divergent d'un cabinet à l'autre, et il fallait pouvoir le suivre
- **Import CSV générique** (recettes, charges, mobilier, travaux) : séparateur, montants et
  dates reconnus automatiquement, correspondance des colonnes corrigeable, aperçu avant
  écriture, doublons écartés. L'import Airbnb reste l'écran à préférer pour un export Airbnb :
  lui seul reconstitue le brut depuis le net
- **Export et import du dossier complet** (`openlmnp:export-dossier`, `openlmnp:import-dossier`)
  : un JSON versionné qui fait l'aller-retour à l'identique, pour changer d'instance sans
  ressaisie
- `list_property_components` (MCP) expose la ligne Cerfa, la date de départ et le cumul
  d'ouverture de chaque composant

### Corrections

- **⚠️ Le tableau 2033-D déclarait des déficits qui n'existaient pas.** Les cases 982, 983 et
  984 suivent les **déficits reportables** ; elles étaient alimentées par le montant des
  **amortissements réputés différés**. Tout bailleur ayant de l'amortissement différé — c'est
  le cas le plus courant en LMNP — a donc déposé une liasse portant des déficits qu'il n'avait
  pas. **Cette correction change des liasses déjà générées et déjà transmises.** Les cases
  982/983/984 portent désormais les déficits, la case 860 le déficit de l'exercice et la case
  870 le total d'amortissements différés reportables ; la case 360 du 2033-B reste
  l'amortissement différé antérieur.

  L'ordre d'imputation retenu est sourcé, pas déduit : les amortissements différés se
  déduisent **du résultat de l'exercice** (BOI-BIC-AMT-20-40-10-30 § 10), le déficit antérieur
  s'impute ensuite sur un résultat **déjà déterminé** (BOI-BIC-DEF-20-10 § 70 ; CE, 10 avril
  2015, n° 369667). Conséquence : tant qu'il reste de l'amortissement différé, aucun déficit
  antérieur n'est consommé — alors que son délai de dix ans continue de courir.

  Les totaux d'exercice sont figés en base : la commande **`php artisan openlmnp:repair-deficits`**
  reconstitue le suivi sur les dossiers déjà tenus (rapport par défaut, `--fix` pour écrire).
  Elle ne réécrit que les colonnes de déficit — le résultat fiscal déclaré ne bouge pas. La
  page « Aide à la télédéclaration » avertit les utilisateurs concernés.

- **Deux montants d'immobilisations qui ne concordaient pas entre le 2033-A et le 2033-C**
  (signalé par cocool97, issue #10). Les deux tableaux se trompaient **en sens inverse**, ce qui
  rendait l'écart illisible : le bilan simplifié n'inscrivait en case 028 que la valeur de
  référence du bien, sans les travaux ni le mobilier — que notre propre 2033-C listait pourtant ;
  et le 2033-C oubliait le **terrain**, qui ne s'amortit pas, ne sort d'aucune ligne de détail
  d'amortissement, et disparaissait donc du tableau alors qu'il reste une immobilisation. Les
  quatre cases tombent désormais exactement sur celles d'une liasse 2025 établie par un cabinet.
  **Si vous êtes en v1.4.5 ou antérieure, c'est ce qui explique l'écart que vous avez sous les
  yeux** — il disparaît en passant à cette version, sans rien ressaisir.

- **Le contrôle de reprise ne voyait pas la cause d'écart la plus fréquente.** Il ne
  rapprochait un écart que du montant **brut** des frais d'acquisition. Or sur la ligne des
  amortissements **cumulés** (2033-A case 030), l'écart ne vaut pas les frais entiers mais
  seulement ce qui en a été amorti à ce jour : la piste « frais passés en charges par le
  cabinet » n'était donc jamais mise en avant là où elle est vraie. Les deux références sont
  désormais comparées.

### Interne

- `openlmnp:recompute-depreciation` : signale (et corrige sur demande) les dotations qui ne
  reflètent plus le plan, sans jamais toucher une dotation saisie à la main ni un cumul
  d'ouverture aberrant, qu'elle se contente de nommer
## [1.4.5] - 2026-09-04

### Corrections

- **L'estimation de la valeur vénale réclamait une commune déjà choisie.** L'assistant de
  création d'un bien permet de passer l'étape des surfaces. On arrivait alors sur
  l'estimation DVF, on choisissait sa commune — elle s'affichait — et l'encart continuait
  d'annoncer « choisissez une commune pour lancer l'estimation ». Au clic, l'application
  répondait « pas assez de ventes comparables », envoyant chercher un défaut dans les
  données publiques là où il manquait simplement une surface. Deux préconditions
  distinctes étaient confondues sous un seul message. La surface manquante est désormais
  nommée, dans l'encart comme dans la notification, et le fichier DVF n'est plus
  téléchargé puisqu'il n'y a rien à calculer

### Interne

- 2 tests sur les deux préconditions, dont 1 vérifié en échec sur le code précédent ;
  le second fige le message légitime d'échantillon trop mince
- `docs/TESTS.md` annonçait encore 234 tests : remis à 440

## [1.4.4] - 2026-09-04

### Corrections

- **L'assistant d'import annuel n'importait jamais les recettes Airbnb.** Son étape
  « Recettes Airbnb » acceptait un fichier, ne le lisait pas, et affichait « Import
  terminé » — sans erreur, sans avertissement, et sans avoir créé la moindre recette.
  L'état d'un champ de dépôt de fichier est une structure, jamais un simple chemin : le
  test qui gardait le bloc d'import était donc toujours faux, et tout l'import sauté.
  Un bailleur pouvait croire ses recettes de l'année enregistrées alors qu'elles
  manquaient — dans une déclaration fiscale
- **La date de télédéclaration d'un exercice devient une vraie colonne.**
  `fiscal_years.transmitted_at` était déclarée dans le modèle et exposée par deux outils
  MCP, mais aucune migration ne l'avait jamais créée. Elle rendait `null` à la lecture,
  ce qui la rendait invisible. ⚠️ Plus gênant : SQLite traite un nom de colonne inconnu
  entre guillemets comme du texte, donc un filtre sur cette colonne rendait **toutes**
  les lignes au lieu d'aucune, sans jamais signaler d'erreur. Elle reste vide pour les
  exercices existants : rien ne permet de reconstituer après coup ce qui a été déposé

## [1.4.3] - 2026-09-04

### Corrections

- **Une écriture sur quatre pouvait être perdue quand plusieurs requêtes se croisaient.**
  Depuis la version 1.2.0 le serveur sert quatre requêtes de front, mais la base était
  restée réglée pour un seul écrivain : mesuré à quatre requêtes simultanées, **27 % des
  transactions échouaient sur « database is locked »**. La base passe en journal WAL, avec
  des transactions ouvertes en mode `IMMEDIATE` et une attente de verrou bornée à 5 s —
  plus aucune transaction perdue dans la même mesure, et une écriture 240 fois moins
  coûteuse sur le disque (7,30 ms → 0,03 ms)

  ⚠️ Le journal WAL seul n'aurait pas suffi, il aurait aggravé le défaut : une transaction
  ouverte en lecture qui se met à écrire reçoit un refus **sans que le délai d'attente
  soit consulté**, et le mode WAL rend ce cas plus fréquent (66 % de pertes dans la même
  mesure). C'est l'ouverture en mode `IMMEDIATE` qui résout le problème

  Les quatre réglages restent surchargeables (`DB_JOURNAL_MODE`, `DB_SYNCHRONOUS`,
  `DB_BUSY_TIMEOUT`, `DB_TRANSACTION_MODE`) : **une base placée sur un stockage réseau**
  (NFS, SMB, partage d'un NAS) ne supporte pas le mode WAL et doit être lancée avec
  `-e DB_JOURNAL_MODE=delete -e DB_SYNCHRONOUS=FULL`

- ⚠️ **Sauvegardes — à lire si vous sauvegardez vous-même.** En mode WAL, les dernières
  écritures vivent dans un fichier `database.sqlite-wal` voisin. Copier le seul
  `database.sqlite` d'une instance en service donne désormais une base **incomplète, sans
  message d'erreur**. `INSTALLATION.md` et la FAQ décrivaient précisément cette méthode :
  ils indiquent maintenant la commande d'instantané à utiliser à la place

## [1.4.2] - 2026-09-04

### Ajouts

- **Le visiteur de la démonstration qui apprécie le produit s'entend proposer de le garder.**
  L'écran « j'aime » ne proposait que de mettre une étoile, de parrainer ou d'écrire dans les
  Discussions — soit de soutenir un logiciel qu'on n'a pas adopté. En démonstration, il ouvre
  désormais sur un bloc « Gardez tout ça », les trois gestes de soutien passant dessous, sous
  « Ou, si vous préférez l'héberger vous-même ». Taire l'auto-hébergement au moment de
  proposer l'offre payante serait malhonnête sur un produit AGPL
- La durée annoncée avant l'effacement du bac à sable vient de la configuration, jamais d'un
  texte en dur : elle reste juste sur n'importe quelle instance

### Notes d'exploitation

- Deux conditions cumulatives pour que ce bloc existe : l'audience doit être la démonstration,
  et `FEEDBACK_URL_PRO` doit être renseignée. **Cette variable est vide par défaut**, et ce
  défaut est le point important : une instance auto-hébergée n'affiche aucune sollicitation
  commerciale, sans avoir rien à désactiver

## [1.4.1] - 2026-09-04

### Corrections

- **Les justificatifs déposés avant la montée en Laravel 11 redeviennent lisibles.**
  Laravel 11 a déplacé la racine du disque `local` de `storage/app` vers
  `storage/app/private`. Les chemins en base étant relatifs à cette racine, les fichiers
  déposés avant la montée de version sont restés à l'ancien emplacement : l'application
  ne les servait plus. Rien ne cassait, rien n'alertait - les pièces disparaissaient
  simplement de l'interface. Toute instance ayant franchi cette montée de version est
  concernée, pas seulement la nôtre
- **Commande `openlmnp:migrate-document-storage`** - rapport par défaut, `--fix` pour
  déplacer. Elle n'écrase jamais un fichier déjà présent à la nouvelle racine : ce cas
  est signalé, pas exécuté. Elle énumère les dossiers à rapatrier (`documents`, `fec`,
  `tax-returns`) plutôt que de parcourir `storage/app`, qui contient la nouvelle racine
  et emporterait la clé d'instance au passage
- **Repli de lecture** dans le contrôleur de documents, pour les instances où la commande
  ne sera jamais lancée : un justificatif introuvable à la nouvelle racine est cherché à
  l'ancienne avant d'être déclaré perdu

### Documentation

- **L'aide de l'estimation DVF**, livrée avec la fonctionnalité en 1.4.0 mais oubliée dans
  ses écrans d'aide. La fiche « Biens immobiliers » décrit désormais le bouton
  « Estimer (DVF) » : ce qui est envoyé (la commune et le type de bien, rien d'autre), ce
  qui est affiché, et pourquoi rien ne s'affiche quand l'échantillon est trop mince
- **Trois renvois devenus faux ont disparu.** L'aide conseillait d'aller estimer sa valeur
  vénale sur `app.dvf.etalab.gouv.fr`, alors que l'application le fait maintenant. Les
  mentions restantes précisent l'inverse de ce qu'on pourrait croire : l'estimation DVF
  porte sur le bien **entier**, terrain compris, et ne dispense donc pas de ventiler la
  part du terrain, qui n'est pas amortissable
- **`INSTALLATION.md` documente `openlmnp:migrate-document-storage`** dans la section
  « Mise à jour », qui est le moment où l'on en a besoin. Une commande de maintenance se
  lance depuis le serveur : sa place est dans le guide d'installation, pas dans l'aide
  de l'interface

## [1.4.0] - 2026-09-04

### Ajouts

- **Estimation de la valeur vénale d'un bien, à partir des ventes réelles.** La fiche
  d'un bien propose désormais d'estimer sa valeur de marché depuis les **demandes de
  valeurs foncières** (DVF) publiées par la DGFiP : les ventes de la commune, filtrées
  par type de bien, ramenées à un prix au mètre carré dont on prend la **médiane**. La
  taille de l'échantillon et les millésimes retenus sont affichés avec le résultat -
  sans quoi une médiane calculée sur trois ventes se lirait comme une vérité
- **Une estimation trop mince n'est pas affichée du tout.** Si la commune ne fournit
  pas `DVF_MIN_SAMPLE` ventes comparables (5 par défaut), la recherche s'élargit aux
  millésimes voisins, jusqu'à trois. Si le compte n'y est toujours pas, l'écran dit
  combien de ventes il a trouvées et s'arrête là, plutôt que d'habiller un chiffre
  d'une réserve que personne ne lit
- **La valeur vénale sert la répartition par composants.** C'est son usage : la base
  amortissable se répartit sur la valeur du bien hors terrain, et cette valeur devait
  jusqu'ici être saisie de mémoire ou cherchée ailleurs
- **45ᵉ outil MCP** - `estimate_market_value`, qui expose la même estimation à un
  assistant IA, avec les mêmes garde-fous d'échantillon
- **Commande `openlmnp:refresh-dvf-years`** - les millésimes DVF disponibles sont
  relevés auprès de la source au lieu d'être figés dans la configuration : un nouveau
  millésime est pris en compte sans mise à jour de l'application

### Notes d'exploitation

- La fonction est **active par défaut** (`DVF_ENABLED=true`) et n'exige aucune clé :
  l'API DVF est publique. Elle s'éteint par `DVF_ENABLED=false`
- Aucune donnée du bien n'est transmise : seule la **commune** (code INSEE) et le type
  de bien partent à l'API. Les propriétés gagnent une colonne `insee_code`
- Les réponses sont mises en cache `DVF_CACHE_DAYS` jours et l'appel est limité par
  `DVF_RATE_LIMIT` - une instance auto-hébergée ne martèle pas un service public

## [1.3.2] - 2026-09-04

### Corrections

- **Le taux de commission Airbnb ne propose plus de valeur par défaut.** Le champ
  « Taux commission Airbnb » d'un bien était pré-rempli à 3,6 %, et son infobulle
  présentait le modèle des « frais partagés » (3 % + TVA) comme le seul existant.
  Airbnb généralise en France les « frais hôte uniquement » le 13 octobre 2026 :
  15,5 % hors taxes, soit 18,6 % TVA comprise. Ce taux sert à reconstituer le
  montant brut depuis l'export « Réservations », qui ne détaille pas la commission ;
  laissé à 3,6 % sur des réservations relevant du nouveau modèle, il minore la
  recette déclarée de quinze points - sur une déclaration fiscale, pas sur un
  tableau de bord
- **L'import dit désormais ce qu'il ne peut pas savoir.** Le modèle de frais
  applicable dépend de la date de **confirmation** de la réservation, que l'export
  « Réservations » ne contient pas : un taux unique par bien est donc faux pour une
  partie des lignes tant que des réservations antérieures à la bascule restent à
  honorer. Sans taux configuré, l'import nomme les deux valeurs possibles au lieu de
  réclamer « le taux » ; avec un taux, il rappelle cette limite. L'export
  « Historique des transactions », qui porte la commission réellement prélevée ligne
  par ligne, reste le seul à traverser la période sans approximation

> Les taux déjà enregistrés ne sont pas modifiés : 3,6 % reste le bon taux pour les
> réservations confirmées avant la bascule.

### Interne

- 3 tests sur la reconstitution du brut et les avertissements d'import, dont 2
  vérifiés en échec sur le code précédent

## [1.3.1] - 2026-09-03

### Corrections

- **La liasse signalait elle-même que son tableau d'amortissements ne bouclait pas.**
  Le formulaire 2033-C porte un contrôle de cohérence « ligne 572 = ligne 254 du 2033-B ».
  Il échouait, et imprimait un avertissement sur le document destiné à l'administration.
  Trois causes cumulées : la ligne 572 sommait les dotations **brutes**, sans prorata de
  première année ni prise en compte des plans arrivés à terme, quand la 254 somme les
  dotations effectives ; les **frais de notaire et d'agence n'avaient aucune ligne** dans
  ce tableau alors que la 254 les compte ; et le cumul des amortissements était écrasé
  d'un bien à l'autre, puis approximé par « dotation × nombre d'années ». Les deux lignes
  proviennent désormais des mêmes calculs : l'égalité est vraie par construction
- **La colonne « amortissements à la fin de l'exercice » manquait au formulaire**, ainsi
  que son total, la ligne 570. Elle était calculée puis jetée — c'est aussi pour cette
  raison que deux des trois défauts ci-dessus étaient passés inaperçus
- **Les travaux réalisés avant la mise en location n'étaient comptés nulle part** dans les
  amortissements cumulés du bilan (ligne 030) : le calcul démarrait à la date de mise en
  location du bien, et non à celle de chaque actif. Une rénovation faite en 2022 pour une
  location ouverte en 2023 disparaissait

> ⚠️ **Ces corrections déplacent des montants imprimés.** Régénérer la liasse d'un exercice
> déjà déposé produira un document différent de celui transmis à l'administration.

### Interne

- `DepreciationService::depreciationDetailForYear()` rend, actif par actif, l'assiette
  brute, la dotation de l'exercice et le cumul — alimenté par les mêmes méthodes que la
  ligne 254, ce qui rend l'écart structurellement impossible
- Le cumul est un rejeu année par année, et non plus une approximation linéaire
- 8 tests neufs, qui échouent tous les huit sur le code précédent

## [1.3.0] - 2026-09-03

### Ajouts

- **OpenLMNP vous demande votre avis, une fois.** Après un moment d'utilisation réelle,
  une invitation propose de dire ce que vous pensez du logiciel : un pouce, et si vous le
  souhaitez un mot. Elle n'apparaît qu'une seule fois, et seulement une fois qu'une action
  concrète a été faite — demander son avis à quelqu'un qui vient d'arriver ne renseigne
  sur rien. Si vous appréciez le logiciel, elle propose les trois gestes qui le font
  vivre : une étoile, un parrainage, un mot dans les Discussions
- **Rien ne quitte votre instance.** Sans `FEEDBACK_FORWARD_EMAIL`, votre retour est
  enregistré dans votre propre base et l'écran de confirmation vous propose de l'envoyer
  vous-même, par votre client mail, si vous en avez envie. Aucun envoi automatique, aucun
  appel sortant. `FEEDBACK_ENABLED=false` désactive tout, et les seuils
  (`FEEDBACK_MIN_SECONDS`, `FEEDBACK_MIN_ACTIONS`, `FEEDBACK_COOLDOWN_DAYS`…) se règlent
  sans toucher au code. La politique de confidentialité décrit ce qui est collecté

## [1.2.0] - 2026-09-03

### Ajouts

- **Les amortissements se règlent enfin au montant, et plus seulement au pourcentage.**
  L'écran *Amortissements* gagne un onglet **Montants** : base amortissable, durée et
  dotation annuelle en euros, composant par composant. Jusqu'ici seuls des curseurs en
  pourcentages entiers étaient proposés, ce qui rendait quasi impossible de basculer une
  comptabilité LMNP existante — les montants d'OpenLMNP ne pouvaient pas coïncider avec
  ceux déjà pratiqués par un comptable. Merci à @ovrtn de l'avoir signalé (#8)
- Une base saisie à la main est **verrouillée** : ni les curseurs, ni la commande de
  réparation ne la recalculent. Ventiler moins que la base amortissable devient permis, et
  signalé ; ventiler plus reste refusé

### Corrections

- **Le prorata de première année comptait un jour de trop, sur tous les amortissements.**
  Composants, travaux, mobilier et frais d'acquisition calculaient les jours restants par
  `diffInDays(...) + 1`, alors que cette fonction inclut déjà la journée en cours : toute
  première année était majorée de 1/365, soit **+0,27 %**. Un bien mis en location le
  1er janvier amortissait 100,27 % de sa dotation. ⚠️ **Les exercices déjà enregistrés
  gardent l'ancien calcul** : lancez « Recalculer la chaîne » depuis la page Exercices, ou
  `php artisan openlmnp:repair-orphan-fiscal-years --fix`
- **Supprimer un bien laissait ses montants dans les exercices déjà calculés.** Aucune clé
  étrangère ne pouvait s'en charger — un exercice agrège tous les biens d'une année — et
  rien ne le signalait. Nouvelle commande `openlmnp:repair-orphan-fiscal-years` (rapport
  par défaut, `--fix` pour agir, `--closed` en plus pour un exercice clôturé)
- **L'écran de saisie des composants demandait des centimes bruts** — `50000` pour 500 €,
  sans libellé ni symbole — alors que sa propre table affichait des euros. Il était masqué
  du menu mais toujours accessible, et la checklist du tableau de bord y envoyait. Il est
  supprimé, tout passe par l'écran *Amortissements*
- La fiche d'aide des composants n'était atteignable que depuis cet écran masqué : l'écran
  réellement utilisé n'avait donc aucune aide contextuelle
- Le montant de chaque composant s'affichait avec un symbole euro en double
- L'assistant de premier lancement annonçait des durées fausses (« Plomberie 25 ans »,
  « Revêtements ») qui ne correspondaient à aucun des composants réellement créés

### Interne

- `base_amount` devient la source de vérité d'un composant ; `percentage` est dérivé, et
  l'invariant « total = 100 % » se vérifie en centimes contre la base amortissable — c'est
  ce qui rend représentable une ventilation exacte du type 33,33 / 33,33 / 33,34
- La formule de ventilation, écrite à cinq endroits, vit désormais dans `DepreciationService`
- `saveComponents()` met à jour les composants au lieu de tout supprimer et recréer : les
  identifiants sont stables et l'appariement se fait par id, plus par nom
- Validation côté serveur de la ventilation, qui ne reposait que sur du JavaScript
- Trois méthodes mortes retirées du modèle, dont un calcul de prorata **mensuel** qui
  contredisait le calcul **journalier** réellement utilisé
- 32 tests supplémentaires, dont un jeu de valeurs d'or qui verrouille le calcul complet
  d'un bien (quote-part, prorata, travaux antérieurs, mobilier, frais, fin de plan)

## [1.1.7] - 2026-09-03

### Corrections

- **Thème sombre : un dernier reste de blanc sur la bordure du graphique d'amortissement.**
  La refonte des couleurs du 25 août avait remplacé les 173 `var(--fi-*)` des vues, mais
  l'éditeur d'amortissements lisait le sien depuis JavaScript
  (`getPropertyValue('--fi-body-bg')`), là où le garde-fou ne regardait pas : le test retire
  les blocs `<script>` avant de scanner. La bordure des segments du donut retombait donc sur
  son repli blanc en thème sombre. Elle suit désormais le jeu de jetons, comme le reste (#5)

### Interne

- `PanelStylesheetTest` couvre à présent les propriétés CSS lues depuis JavaScript, l'angle
  mort qui avait laissé passer le cas ci-dessus — vérifié en réintroduisant la régression
- `server.json`, le manifeste publié au registre MCP officiel, était resté à la version 1.1.4
  alors que deux versions étaient sorties depuis : il est resynchronisé

## [1.1.6] - 2026-09-02

### Corrections

- **L'assurance d'emprunt à taux variable était comptée cent fois trop cher.** Le taux
  d'assurance est un pourcentage annuel, au même titre que le taux d'intérêt, mais la
  division par 100 manquait au calcul du tableau d'amortissement. Sur un prêt de 242 000 €
  assuré à 2,21 %, l'assurance ressortait à près de 44 000 € par mois au lieu de 447 €, et
  gonflait d'autant les charges déductibles - jusqu'à afficher plus de 500 000 € de charges
  sur un exercice. Les intérêts, eux, étaient corrects. Seuls les emprunts en assurance
  « variable » sont concernés ; l'assurance à montant fixe ne passait pas par ce calcul

### Interne

- Nouvelle commande `php artisan openlmnp:repair-loan-insurance`. Le tableau d'amortissement
  et les totaux d'un exercice sont **stockés** : corriger le calcul ne suffit pas à réparer
  les données déjà enregistrées. La commande régénère les tableaux concernés puis recalcule
  les exercices, en laissant de côté les exercices clôturés - une déclaration déposée ne se
  réécrit pas en silence, elle est signalée pour décision. Rapport seul par défaut, `--fix`
  pour appliquer

## [1.1.5] - 2026-09-02

### Corrections

- **Les montants saisis dans l'assistant de configuration étaient enregistrés cent fois trop
  grands.** Un bien déclaré à 250 000 € partait en base à 25 000 000 €, et les composants
  d'amortissement étaient calculés sur ce montant. La conversion des euros en centimes était
  appliquée deux fois : une première par le formulaire lui-même, une seconde à
  l'enregistrement. Prix d'achat, frais de notaire, honoraires d'agence et valeur vénale
  étaient concernés ; les montants d'emprunt, qui suivent un autre chemin, ne l'étaient pas
- **Aucun composant d'amortissement n'était créé par l'assistant.** L'option « Générer les
  6 composants par défaut » s'affichait désactivée alors que l'étape annonce le contraire :
  sa valeur par défaut n'était pas appliquée au remplissage du formulaire. Sans composants,
  le bien n'était pas amorti du tout

### Interne

- Nouvelle commande `php artisan openlmnp:repair-components`. Elle resynchronise les
  composants d'amortissement restés calculés sur un ancien montant - typiquement après la
  correction manuelle d'un prix, qui laissait derrière elle des composants périmés sans que
  rien ne le signale sur la fiche du bien. Elle se contente d'un rapport par défaut, `--fix`
  applique les corrections. La base d'un composant étant modifiable à la main, seuls les
  écarts d'un facteur dix ou plus sont corrigés d'office ; les écarts plus faibles sont
  signalés et ne sont repris qu'avec `--all`

## [1.1.4] - 2026-09-02

### Améliorations

- **Le serveur HTTP ne servait qu'une requête à la fois.** Le serveur intégré de PHP est
  mono-processus par défaut : il traitait une requête, puis la suivante, et mettait le reste
  en file. Mesuré sur dix requêtes parallèles, le temps par requête allait de 0,049 à 0,324 s
  en escalier régulier - la signature d'une sérialisation. L'instance sert désormais quatre
  requêtes en parallèle (0,071 à 0,170 s sur la même mesure). La valeur se surcharge par
  `-e PHP_CLI_SERVER_WORKERS=<n>` pour une machine plus grosse
- **Journalisation réglable sans reconstruire l'image** : `LOG_CHANNEL`, `LOG_LEVEL` et
  `LOG_DAILY_DAYS` manquaient à la liste des variables que l'entrypoint propage vers `.env`,
  si bien qu'un `docker run -e LOG_LEVEL=debug` restait sans effet. Il est de nouveau possible
  de passer temporairement une instance en mode verbeux pour diagnostiquer un incident, puis
  de revenir en arrière

### Interne

- Nouvel endpoint `GET /api/admin/lifecycle-signals`, protégé par `PROVISION_TOKEN` et donc
  **absent des instances auto-hébergées** (404 sans jeton). Il ne renvoie que des agrégats
  d'usage - étape d'installation, nombre de biens, exercices clôturés, présence de la liasse
  et du FEC - jamais un montant ni une donnée fiscale, ce qu'un test verrouille

## [1.1.3] - 2026-08-25

### Améliorations

- **Image Docker allégée** : build multi-étapes sur base Alpine, images de base épinglées
  par digest - l'image passe d'environ 1 Go à environ 230 Mo (#4, merci @cocool97)
- **Mise à jour des instances Docker** : l'image officielle étant immuable (ni `rsync`, ni
  Composer, ni npm dans le runtime), la mise à jour en place est désormais explicitement
  neutralisée et la page *Mises à jour* indique la marche à suivre - `docker pull` puis
  recréation du conteneur, les données des volumes étant conservées. La détection de
  nouvelle version reste active

### Corrections

- **Thème sombre** : de nombreux textes s'affichaient en blanc sur fond blanc, donc
  illisibles (simulateur, télédéclaration, état du système, projection, aides...). Les vues
  du panel s'appuyaient sur des variables CSS `--fi-*` que Filament 5 n'expose pas : elles
  retombaient toujours sur leur repli clair, laissant les cartes blanches en thème sombre.
  Les couleurs de l'interface proviennent maintenant d'un jeu de jetons unique, décliné en
  clair et en sombre (#5, merci @cocool97)
- **Icônes des badges** : affichées en gris au lieu de leur couleur, pour la même raison
- **Format des dates** : les champs date se saisissaient au format ISO (AAAA-MM-JJ) alors
  que les tableaux affichaient JJ/MM/AAAA. Les sélecteurs de date utilisent désormais le
  calendrier français (JJ/MM/AAAA, semaine commençant le lundi) sur tous les formulaires
  (#6, merci @cocool97)
- **État du système** : le bouton « Lancer les tests » échouait sur les installations Docker
  avec `vendor/bin/pest: not found`. Pest est une dépendance de développement, absente des
  images de production : le bouton est maintenant désactivé, avec une explication, au lieu
  de présenter l'erreur comme un échec des tests (#7, merci @cocool97)

## [1.1.2] - 2026-08-18

### Corrections

- **Sécurité** : le compte de démonstration fixe (`demo@openlmnp.fr`, mot de passe
  publié dans le README pour la démo officielle) n'est plus créé que si
  `DEMO_MODE=true`. Il était auparavant seedé sur toute installation
  self-hébergée, quel que soit ce réglage (#2)
- **Docker** : le conteneur ne démarrait plus lorsque `database/`/`storage/`
  étaient montés via des dossiers hôtes (bind-mounts) plutôt que des volumes
  nommés - correctif du `Dockerfile` et resynchronisation de `storage/` par
  l'entrypoint, compatible `podman-compose` (#3, merci @cocool97)

## [1.1.1] - 2026-08-06

### Nouveautés

- **Image Docker officielle** [`manganate06/openlmnp`](https://hub.docker.com/r/manganate06/openlmnp)
  publiée automatiquement à chaque release (amd64 + arm64) - installation en une commande,
  sans build local

### Corrections

- **Sécurité Docker** : `APP_KEY` n'est plus figée dans l'image au build (une image publiée
  aurait partagé la même clé entre toutes les installations). Elle est générée au premier
  démarrage, unique par instance, persistée dans `storage/app/.app_key` et surchargeable par
  `-e APP_KEY=...`
- `version.json` resynchronisé avec la version publiée (la notification de mise à jour
  se déclenchait à tort)

## [1.1.0] - 2026-07-20

### Nouveautés

- **Mode démo** multi-utilisateurs isolé : bac à sable éphémère par visiteur avec jeu de données réaliste, purge automatique
- **Inscription self-hosted** limitée au premier compte par défaut (`ALLOW_REGISTRATION=auto`)
- **API de provisioning** et suspension de comptes (offre cloud)
- **Page publique de politique de confidentialité**
- **Google Tag Manager** en intégration optionnelle et désactivable (mesure d'audience)

### Corrections

- Résultat fiscal : consultation des exercices clôturés sans recalcul intempestif
- Docker : resynchronisation des migrations masquées par le volume `database/`, propagation correcte des variables d'environnement runtime vers `.env`
- Script d'installation community-scripts : génère `APP_KEY` sans dépendre d'`artisan` (avant `composer install`, sur une release fraîchement extraite)

### Technique

- **189 tests Pest** (513 assertions)

## [1.0.0] - 2026-07-02

Première version stable - comptabilité LMNP (Location Meublée Non Professionnelle) au régime réel
pour les loueurs Airbnb.

### Fonctionnalités

- **Biens & activité** : biens, revenus, charges, mobilier, travaux
- **Amortissements** : décomposition par composants, base amortissable, quote-part usage mixte, prorata temporis
- **Emprunts** : tableau d'amortissement, capital restant dû, intérêts déductibles
- **Résultat fiscal** : calcul réel, plafonnement des amortissements, quote-part des charges
- **Comparateur micro-BIC / réel**
- **Imports** : CSV Airbnb (EN/FR) et relevés bancaires (doublons, format européen)
- **Exports** : FEC (18 colonnes) et liasse fiscale PDF (2031/2033)
- **Simulateur & projection** pluriannuelle
- **Serveur MCP** intégré (assistants IA : Claude Desktop, Claude Code...)

### Déploiement

- Image **Docker** + `docker-compose`
- Script **LXC Proxmox** (style community-scripts) avec mot de passe admin aléatoire à l'installation

### Technique

- Laravel 13 · Filament 5 · PHP 8.3+ · SQLite · DomPDF · Maatwebsite/Excel
- **102 tests Pest** (266 assertions)
- Licence **AGPLv3**

# Fiscalité LMNP Airbnb — Régime réel vs Micro-BIC

## Données du bien

| Élément | Valeur |
|---|---|
| Type | Résidence principale avec logement 2 pièces dédié Airbnb |
| Surface déclarée RP | 118 m² |
| Surface Airbnb | 31 m² |
| **Quote-part Airbnb** | **31 ÷ 118 = 26,3 %** |
| Achat RP | Juin 2020, 575 000 € hors frais de notaire |
| Piscine | 46 m², construite 2023, coût 40 000 € |
| Travaux dédiés Airbnb | 32 000 € (avril 2023) |
| Équipements 2nde main | ~2 000 € |
| Début activité Airbnb | Juin 2023 |
| Régime actuel | Micro-BIC meublé non classé (abattement 50 %) |
| CA Airbnb annuel | ~20 000 € |

---

## Réforme 2026 — Loi Le Meur (« anti-Airbnb »)

### Changement des abattements et plafonds micro-BIC

| Type de meublé | Abattement avant | Abattement depuis 2025 | Plafond CA avant | Plafond CA 2025 | Plafond CA 2026-2028 |
|---|---|---|---|---|---|
| **Non classé** | 50 % | **30 %** | 77 700 € | **15 000 €** | **15 000 €** |
| **Classé** | 71 % | **50 %** | 188 700 € | **77 700 €** | **83 600 €** |

Le plafond du classé (comme de la location meublée classique, même barème depuis la loi Le Meur)
suit la révision triennale des seuils micro-BIC : 77 700 € pour les revenus 2025, **83 600 €** pour
les revenus 2026 à 2028 (BOI-BAREME-000044, actualité BOFiP ACTU-2025-00127). Celui du non classé
reste fixé à 15 000 € par la loi elle-même, hors révision triennale.

**Conséquence** : avec un CA Airbnb de ~20 000 €, le micro-BIC meublé non classé **n'est plus possible** (plafond 15 000 € dépassé).

### Autres changements 2026

- Prélèvements sociaux : **18,6 %** (au lieu de 17,2 %, CSG +1,4 point)
  - sauf si vos recettes de courte durée dépassent **23 000 €** : vous êtes alors affilié à la sécurité
    sociale des indépendants (CSS art. L. 611-1, 6°), vos revenus supportent des cotisations sociales à la
    place des prélèvements sociaux, et se déclarent en 5NM / 5WE (réel) ou 5NJ à 5NL (micro-BIC) sur la
    2042-C-PRO, au lieu de 5NA / 5NY ou 5NG à 5NI. Au réel, OpenLMNP le détecte et indique la bonne case.
- Réintégration des amortissements dans le calcul de la plus-value à la revente
- Possible réduction de la durée max de location à **90 jours/an** par décision municipale

Sources : [jedeclaremonmeuble.com](https://www.jedeclaremonmeuble.com/abattement-lmnp/) — [Service Public](https://www.service-public.fr/particuliers/vosdroits/F32744) — [indy.fr](https://www.indy.fr/guide/location-meublee/comptabilite-lmnp/location-meublee-fiscalite/micro-bic-location-meublee/)

---

## Les 3 options pour 2026

| Option | Principe | Net imposable | PS (18,6 %) | Coût comptable | Coût fiscal total |
|---|---|---|---|---|---|
| **A) Faire classer le meublé** | Micro-BIC classé, abattement 50 % | 10 000 € | 1 860 € | 0 € | ~2 960 € |
| **B) Régime réel** | Charges + amortissement (détail ci-dessous) | **~3 000 €** | ~558 € | ~600 € | **~1 488 €** |
| **C) Baisser CA sous 15k** | Micro-BIC non classé, abattement 30 % | 10 500 € | 1 953 € | 0 € | ~3 108 € |

**Recommandation : option B (régime réel)** — économie de ~1 500 €/an vs micro-BIC classé, et RFR plus bas facilitant le versement libératoire Vinted.

---

## Quote-part du bien principal : c'est autorisé

Le [BOFiP (BOI-BIC-CHAMP-40-20)](https://bofip.impots.gouv.fr/bofip/3610-PGP.html/identifiant=BOI-BIC-CHAMP-40-20-20260819) traite la location d'une partie de la résidence principale sous l'angle de l'exonération de l'article 35 bis du CGI (§ 100 et suivants) : il ne fixe pas de règle de répartition des charges ni des amortissements. La méthode retenue ici répartit selon la surface louée :

- **Amortissement au prorata de la surface louée** (26,3 %) sur la structure commune
- **Charges communes proratisées** de la même manière
- **Travaux et équipements 100 % dédiés** au logement Airbnb : amortis à 100 %

### Conditions pour sécuriser le dossier

| Condition | Statut | Importance |
|---|---|---|
| Partie louée clairement identifiable | 2 pièces distinct = OK | Indispensable |
| Accès indépendant | À vérifier — c'est un plus | Recommandé |
| Compteurs séparés | Pas indispensable si prorata cohérent | Optionnel |
| Clé de répartition justifiable | Surface 31/118 = 26,3 % | Indispensable |
| Déclaration aux impôts | Bien déclaré à 118 m² | OK |

### Limite des 120 jours

Si le 2 pièces est une **partie distincte** de la résidence principale (aménagement indépendant), il n'est **pas soumis à la limite de 120 jours**. C'est un logement à part entière loué en meublé de tourisme. Seule la résidence principale elle-même est limitée.

**Vérifier auprès de la mairie de votre commune** : la loi Le Meur permet aux communes de réduire à 90 jours et/ou d'exiger un numéro d'enregistrement.

Sources : [LegalStart](https://www.legalstart.fr/fiches-pratiques/metiers-immobilier/lmnp-residence-principale/) — [decla.fr](https://www.decla.fr/blog/lmnp-residence-principale)

---

## Estimation de la valeur du bien en 2026

### Valeur d'inscription au bilan d'ouverture

Un bien possédé avant d'être loué entre dans l'activité à sa **valeur réelle au jour de la première
mise en location** (BOI-BIC-AMT-10-30-30-10, § 480), justifiée par une estimation datée, et non à son
prix d'achat de 2020.

Pour un passage du micro-BIC au réel, la lecture que nous recommandons applique par analogie le § 470
(première imposition) : valeur au jour de la première mise en location (ici 2023), et amortissements
**réputés pratiqués** depuis cette date (voir plus bas). Une lecture plus favorable, tirée du § 480
(inscription en cours d'exploitation), retient la valeur réelle à l'ouverture du premier exercice au
réel (01/01/2026) et un plan qui part de là : elle reste **à faire valider** par un conseil. Les
estimations ci-dessous sont faites en 2026 ; selon la lecture retenue, il faut les ramener à la date de
première mise en location.

### Sources fiables pour l'estimation

| Source | Fiabilité | Coût | Détail |
|---|---|---|---|
| **DVF (Demandes de Valeurs Foncières)** | Transactions réelles | Gratuit | [app.dvf.etalab.gouv.fr](https://app.dvf.etalab.gouv.fr) |
| **MeilleursAgents.com** | Bonne estimation auto | Gratuit | Estimation en ligne avec adresse |
| **Agent immobilier** | Bonne, marché local | Gratuit | Demander un « avis de valeur » |
| **Notaire** | Très fiable, reconnu fisc | ~200-400 € | Avis de valeur officiel |
| **Expert immobilier agréé** | Incontestable | ~500-1 000 € | Rapport d'expertise certifié |

**Recommandation** : DVF + MeilleursAgents (gratuit) puis **avis de valeur agent immobilier** (gratuit). Si enjeu fiscal important, **estimation notariale** (~300 €).

La piscine de 46 m² ajoute typiquement **+15 à 30 %** dans les Alpes-Maritimes.

### Scénarios de valorisation

| Scénario | Hypothèse | Valeur totale | Quote-part 26 % | Terrain (-15 %) | Base amortissable |
|---|---|---|---|---|---|
| Conservateur | Achat + 5 % + piscine | ~680 000 € | 176 800 € | -26 520 € | **150 280 €** |
| **Moyen** | **Achat + 15 % + piscine** | **~730 000 €** | **189 800 €** | **-28 470 €** | **161 330 €** |
| Favorable | Estimation haute marché 06 | ~800 000 € | 208 000 € | -31 200 € | **176 800 €** |

Sources : [lmnp.ai](https://lmnp.ai/estimation-valeur-bien-lmnp) — [jedeclaremonmeuble.com](https://www.jedeclaremonmeuble.com/faq/comment-estimer-la-valeur-de-mon-bien-immobilier-pour-ma-declaration-au-regime-reel-simplifie/)

---

## Rattrapage de l'amortissement des années micro-BIC

**Non, ce n'est pas possible.** Les années passées au micro-BIC (2023, 2024, 2025) ne se déduisent
jamais : on ne dépose pas de déclaration rectificative au réel pour des années déjà imposées au
micro-BIC.

Selon la lecture recommandée (§ 470 par analogie), leurs amortissements sont même **réputés
pratiqués** : calculés depuis la première mise en location, ils entrent dans le cumul du bilan
d'ouverture 2026 sans jamais avoir été déduits. Il reste donc moins à amortir au réel, et chaque plan
s'achève trois ans plus tôt. Ce ne sont pas des amortissements différés : ils ne se reportent pas.

La lecture du § 480, où le plan repart de l'ouverture du premier exercice au réel pour des durées
complètes, est plus favorable mais reste **à faire valider**.

**Dans OpenLMNP** : la fiche du bien porte deux dates. « Date de début de location au réel » =
01/01/2026 ; « Première mise en location (micro-BIC compris) » = la date de 2023. L'application
calcule alors les annuités réputées pratiquées de 2023 à 2025 (cumul, 2033-A case 030 et 2033-C) et
ne déduit que celles à partir de 2026 (2033-B case 254). Pour suivre la lecture du § 480, laisser la
première mise en location vide.

Sources : [lmnp.ai — Passer au régime réel](https://lmnp.ai/passer-au-regime-reel-lmnp) — [smartloc.fr](https://www.smartloc.fr/blog/fiscalite-de-location-meublee-regime-reel-en-lmnp/)

---

## Calcul détaillé de l'amortissement — Régime réel

### 1. Amortissement immeuble (scénario moyen, base 161 330 €)

| Composant | % de la base | Durée | Amort./an |
|---|---|---|---|
| Gros œuvre | 50 % | 50 ans | 1 613 € |
| Toiture | 10 % | 25 ans | 645 € |
| Installations électriques | 10 % | 25 ans | 645 € |
| Étanchéité | 5 % | 15 ans | 538 € |
| Agencements intérieurs | 15 % | 15 ans | 1 613 € |
| Plomberie / sanitaire | 10 % | 15 ans | 1 076 € |
| **Total amortissement immeuble** | | | **6 130 €/an** |

### 2. Amortissement piscine (quote-part 26 %)

| Élément | Coût total | Quote-part 26 % | Durée restante (2026) | Amort./an |
|---|---|---|---|---|
| Piscine 46 m² | 40 000 € | 10 400 € | ~12 ans | **867 €/an** |

### 3. Amortissement travaux dédiés (100 %)

| Élément | Coût | Durée initiale | Durée restante (2026) | Amort./an |
|---|---|---|---|---|
| Travaux Airbnb | 32 000 € | 10 ans | ~7 ans | **4 571 €/an** |

### 4. Amortissement meubles / équipements (100 %)

| Élément | Valeur | Durée initiale | Durée restante (2026) | Amort./an |
|---|---|---|---|---|
| Équipements 2nde main | 2 000 € | 5 ans | ~2 ans | **400 €/an** (jusqu'en 2027-2028) |

### 5. Charges déductibles

#### Charges au prorata (26,3 %)

| Charge | Total annuel | Part Airbnb (26 %) |
|---|---|---|
| Taxe foncière | 2 400 € | 624 € |
| Électricité | 2 000 € | 520 € |
| Eau | 1 200 € | 312 € |
| Internet | 400 € | 104 € |
| **Sous-total** | | **1 560 €** |

#### Charges déductibles directement

| Charge | Estimation |
|---|---|
| Intérêts d'emprunt (26 % du crédit RP) | ~1 430 € |
| Commission Airbnb (~3 % du CA) | ~600 € |
| Assurance habitation (26 %) | ~140 € |
| Expert-comptable LMNP | ~600 € |
| Linge, consommables, ménage | ~300 € |
| **Sous-total** | **~3 070 €** |

---

## Résultat fiscal — Synthèse par période

### 2026-2028 (tous amortissements actifs)

| Poste | Montant/an |
|---|---|
| **CA Airbnb** | **20 000 €** |
| Amortissement immeuble | -6 130 € |
| Amortissement piscine | -867 € |
| Amortissement travaux | -4 571 € |
| Amortissement meubles | -400 € |
| Charges prorata 26 % | -1 560 € |
| Charges directes | -3 070 € |
| **Total déductions** | **-16 598 €** |
| **Résultat fiscal** | **≈ 3 402 €** |
| PS (18,6 %) | 633 € |

### Évolution dans le temps

| Période | Amortissements actifs | Total déductions | Résultat fiscal | PS |
|---|---|---|---|---|
| **2026-2028** | Immeuble + piscine + travaux + meubles | ~16 598 € | **~3 402 €** | 633 € |
| **2029-2032** | Immeuble + piscine + travaux (plus de meubles) | ~16 198 € | **~3 802 €** | 707 € |
| **2033-2037** | Immeuble + piscine (plus de travaux) | ~11 627 € | **~8 373 €** | 1 557 € |
| **2038+** | Immeuble seul | ~10 760 € | **~9 240 €** | 1 719 € |

### Seuil de basculement micro-BIC

Quand le résultat fiscal réel dépasse **10 000 €** (= net imposable micro-BIC classé à 50 %), il redevient intéressant de repasser en micro-BIC classé. Cela se produira vers **2038+** quand les amortissements travaux et piscine seront épuisés.

---

## Comparaison complète des options

### Sur la période 2026-2032 (7 ans)

| Option | Net imposable total | PS total | Coût comptable | Coût fiscal total 7 ans |
|---|---|---|---|---|
| **Micro-BIC classé** (50 %) | 70 000 € | 13 020 € | 0 € | **~20 720 €** |
| **Régime réel** | **~20 000 €** | ~3 720 € | 4 200 € | **~10 120 €** |
| **Économie régime réel** | | | | **~10 600 € sur 7 ans** |

> Le régime réel économise environ **1 500 €/an** sur les 7 premières années.

---

## Impact sur le versement libératoire Vinted

Le résultat fiscal Airbnb impacte le RFR du foyer, donc l'éligibilité au VFL.

| Régime Airbnb | Net imposable Airbnb | RFR disponible pour Vinted | CA Vinted max pour VFL |
|---|---|---|---|
| Micro-BIC classé | 10 000 € | 33 693 € | ~102 500 € |
| **Régime réel (2026-2028)** | **~2 625 €** | **~41 068 €** | **~141 600 €** |
| Régime réel (2033+) | ~7 596 € | ~35 897 € | ~123 800 € |

> Le régime réel offre **~40 000 € de CA Vinted supplémentaire** de marge pour le VFL.

---

## Alerte : réintégration des amortissements à la revente

Depuis 2025, en cas de vente, les amortissements déduits sont **réintégrés dans la plus-value imposable**. Impact pour ce bien :

- La **résidence principale** est exonérée de plus-value → la quote-part RP (74 %) n'est pas concernée
- La **quote-part Airbnb (26 %)** pourrait être concernée si le bien est vendu
- Les amortissements cumulés (ex : ~100 000 € sur 15 ans) augmenteraient la plus-value taxable sur cette quote-part
- **Point à valider avec un expert-comptable** avant de s'engager

---

## Démarches pour passer au régime réel en 2026

1. **Avant le 1er février 2026** : envoyer un courrier recommandé à l'administration fiscale (SIE) pour opter pour le régime réel, applicable aux revenus 2026
2. **Ou** : opter via la déclaration de revenus 2025 (formulaire 2042-C-PRO) en cochant la case régime réel
3. **Créer un bilan d'ouverture** au 01/01/2026 avec inscription des actifs à leur valeur vénale
4. **Obtenir une estimation du bien** (DVF + agent immobilier ou notaire)
5. **Engager un expert-comptable** spécialisé LMNP (~600 €/an)
6. **Tenir une comptabilité** : livre des recettes, livre des achats, bilan annuel

### Calendrier recommandé

| Quand | Action |
|---|---|
| **Septembre-octobre 2025** | Choisir un expert-comptable LMNP |
| **Octobre-novembre 2025** | Faire estimer la valeur du bien (DVF + agent immobilier) |
| **Avant le 1er février 2026** | Envoyer l'option régime réel au SIE |
| **Janvier 2026** | Bilan d'ouverture avec l'expert-comptable |
| **Mai 2027** | Première déclaration au réel (revenus 2026) |

---

## Résumé

| Question | Réponse |
|---|---|
| Quote-part du bien principal autorisée ? | **Oui** (BOFiP, prorata surface 26,3 %) |
| Rattrapage amortissement années micro-BIC ? | **Non** : jamais déduites, et réputées pratiquées dans la lecture recommandée (§ 470 par analogie) |
| Meilleur régime 2026-2032 ? | **Régime réel** (~1 500 €/an d'économie) |
| Meilleur régime 2038+ ? | Micro-BIC classé (amortissements épuisés) |
| Économie totale régime réel sur 7 ans | **~10 600 €** |
| Résultat fiscal 2026-2028 | **~2 625 €** (vs 10 000 € en micro-BIC classé) |
| Impact VFL Vinted | CA max **~141 600 €** (vs ~102 500 €) |
| Point de vigilance | Réintégration amortissements en cas de vente |

<div class="ctx-help">
    <h3>Télédéclaration</h3>
    <p>Guide étape par étape pour reporter vos résultats LMNP sur votre déclaration de revenus en ligne.</p>

    <h3>Vérifier mon SIREN</h3>
    <p>Si un SIREN est renseigné dans votre profil, le bouton <strong>« Vérifier dans Sirene »</strong>, en haut de cet écran, interroge l'API Recherche d'entreprises (DINUM, données Insee) — uniquement à ce clic, jamais à l'ouverture de la page. Il affiche si l'entreprise est active ou cessée, sa date de création, son code APE et ce qu'il signifie pour un loueur en meublé (68.20A ou 55.20Z sont tous deux normaux, voir l'aide de la page Mon profil). Sans SIREN renseigné, le bouton n'apparaît pas.</p>

    <h3>Formulaire 2042-C-PRO</h3>
    <ul>
        <li data-icon="&#x2705;"><strong>Case 5NA</strong> &mdash; Si votre résultat est un <strong>bénéfice</strong>.</li>
        <li data-icon="&#x274C;"><strong>Case 5NY</strong> &mdash; Si votre résultat est un <strong>déficit</strong>.</li>
    </ul>
    <p>L'écran vous indique la case retenue et le montant à y porter : recopiez-les tels quels.</p>
    <p>Les cases 5NK et 5NZ ne servent plus à distinguer l'adhésion à un organisme de gestion agréé. Sur la déclaration des revenus 2025, la 5NK est une case du micro-BIC, réservée aux loueurs soumis aux cotisations sociales (voir ci-dessous).</p>

    <h3>Location de courte durée au-delà de 23 000 € : les cases 5NM et 5WE</h3>
    <p>Si vous louez en courte durée (Airbnb, meublé de tourisme classé ou non, chambres d'hôtes) et que vos recettes de l'année dépassent <strong>23 000 €</strong>, vous êtes affilié à la sécurité sociale des indépendants, même si vous restez loueur non professionnel pour les impôts. Vos revenus supportent alors des <strong>cotisations sociales</strong>, et non les prélèvements sociaux de 18,6 %.</p>
    <ul>
        <li data-icon="&#x2705;"><strong>Case 5NM</strong> &mdash; votre bénéfice, au lieu de la 5NA.</li>
        <li data-icon="&#x274C;"><strong>Case 5WE</strong> &mdash; votre déficit, au lieu de la 5NY.</li>
    </ul>
    <p>OpenLMNP fait le calcul tout seul : il additionne les recettes brutes de vos biens loués en saisonnier ou en mixte, commissions comprises, sans les loyers tirés d'un bail ni la valeur locative d'une <strong>occupation personnelle</strong> (avantage en nature, voir l'aide des recettes) &mdash; ce n'est pas un loyer acquis d'un client. Au-delà de 23 000 €, l'écran affiche 5NM ou 5WE et le rappelle sous la case. Au micro-BIC, les cases équivalentes sont 5NJ (meublé classé, chambres d'hôtes), 5NK (meublé non classé) et 5NL (autres locations).</p>
    <p>Le calcul peut se tromper dans un cas : un bien <strong>mixte</strong>, dont toutes les recettes sont comptées comme de la courte durée. Si votre situation est différente de ce que l'écran affiche, ou si l'Urssaf vous a déjà affilié, cliquez sur <strong>« Cotisations sociales »</strong> en haut de l'écran et choisissez « Oui » ou « Non » pour cet exercice. « Automatique » revient au calcul.</p>
    <p>La location meublée de longue durée n'est pas concernée par ce seuil seul : elle n'entraîne l'affiliation que si les recettes dépassent aussi vos autres revenus d'activité, c'est-à-dire dans la situation du loueur professionnel.</p>

    <h3>Montants à l'euro</h3>
    <p>Les formulaires se déclarent en euros entiers : l'écran et le PDF arrondissent chaque ligne à l'euro, puis recalculent chaque total à partir des lignes arrondies. Un total est donc toujours la somme de ce qui est affiché au-dessus. Le montant à reporter sur la 2042-C-PRO peut ainsi différer d'un euro du résultat au centime affiché dans votre exercice. Dans le suivi des amortissements différés, une ligne <strong>« Arrondis à l'euro »</strong> apparaît quand les lignes 318 et 350 portent un ou quelques euros d'arrondi : le stock à reporter reste le vrai, et l'ouverture de l'année suivante le reprend à l'identique. Les annexes de détail du PDF restent au centime, pour que vous puissiez refaire chaque ligne à la main.</p>

    <h3>Étapes sur impots.gouv.fr</h3>
    <div class="ctx-step"><span class="ctx-step-num">1</span><span class="ctx-step-text">Connectez-vous sur <strong>impots.gouv.fr</strong></span></div>
    <div class="ctx-step"><span class="ctx-step-num">2</span><span class="ctx-step-text">Accédez à votre déclaration de revenus</span></div>
    <div class="ctx-step"><span class="ctx-step-num">3</span><span class="ctx-step-text">Cochez la case <strong>« Revenus des locations meublées non professionnelles »</strong></span></div>
    <div class="ctx-step"><span class="ctx-step-num">4</span><span class="ctx-step-text">Reportez le montant du résultat dans la case appropriée</span></div>
    <div class="ctx-step"><span class="ctx-step-num">5</span><span class="ctx-step-text">Validez et conservez l'accusé de réception</span></div>

    <h3>Dossier en indivision : l'annexe 2031 bis</h3>
    <p>Si votre profil déclare le dossier comme une indivision, l'écran ajoute la section <strong>2031 bis-SD</strong> (cadre E), présentée avec les colonnes du formulaire papier : indivisaire, qualité, BIC (« M » pour des BIC non professionnels), quote-part, bénéfice et déficit. Une <strong>ligne de total</strong> en bas du tableau prouve que la somme des quotes-parts et des montants répartis égale exactement le résultat de la 2031-SD : l'écart d'arrondi, d'un centime au plus, va au dernier indivisaire. Le PDF reprend la même ligne de total.</p>
    <p>La rubrique 2042-C-PRO devient alors <strong>une carte par indivisaire</strong> : SA case, SON montant, à reporter sur sa propre déclaration de revenus &mdash; jamais le résultat entier. Si les quotes-parts ne totalisent pas 100 %, aucun montant n'est affiché et un contrôle rouge le signale.</p>
    <p>Un contrôle <strong>orange</strong>, distinct de celui des amortissements ci-dessous, nomme les indivisaires dont l'adresse ou la date et le lieu de naissance manquent encore &mdash; demandés par la notice de la 2031-SD. Il ne bloque rien et ne masque aucun montant : complétez-les dans votre profil, rubrique « Indivision », avant le dépôt.</p>

    <h3>Contrôles de cohérence</h3>
    <p>En bas de l'écran, quatre vérifications (cinq pour une indivision, avec celle de la répartition) rapprochent des montants que les formulaires calculent séparément. Elles ne remplacent pas votre relecture, mais elles attrapent les incohérences les plus courantes avant que vous ne saisissiez la liasse. Elles comparent les montants au centime, pour qu'un écart d'un centime ne passe pas inaperçu, mais un contrôle vérifié cite le montant en euros entiers tel qu'il figure dans le formulaire au-dessus : c'est celui-là que vous reportez.</p>
    <ul>
        <li data-icon="&#x1F9EE;"><strong>Ligne 572 = ligne 254</strong> &mdash; La dotation aux amortissements de l'exercice doit être la même dans le 2033-C et dans le compte de résultat.</li>
        <li data-icon="&#x1F4D2;"><strong>Case 136 = ligne 310</strong> &mdash; Le bilan porte le résultat <em>comptable</em> du compte de résultat, amortissement compris en entier, et non le résultat fiscal. Les deux diffèrent quand une partie de l'amortissement est mise en report : un résultat fiscal à 0 € va alors avec un résultat comptable négatif. Le compte de l'exploitant (case 120) se déduit des autres cases du bilan.</li>
        <li data-icon="&#x1F3E0;"><strong>Case 044 = case 496</strong> &mdash; Le total des immobilisations brutes doit être le même au bilan et dans le tableau des immobilisations, colonne « fin d'exercice ». De même, la case 048 du bilan correspond à la case 576 (amortissements à la fin de l'exercice).</li>
        <li data-icon="&#x2696;&#xFE0F;"><strong>310 + 318 − 350 = résultat fiscal</strong> &mdash; Le compte de résultat, recalculé depuis vos saisies, doit retomber sur le résultat de l'exercice. Un écart veut dire qu'une recette ou une charge a changé depuis le dernier calcul : sur un exercice clôturé, c'est une saisie faite après la clôture.</li>
    </ul>
    <p>Un contrôle <strong>orange</strong> n'est pas une erreur : il signale qu'une part de votre base amortissable n'est rattachée à aucun composant. C'est autorisé &mdash; mais cette part <strong>ne s'amortira pas</strong>. Si ce n'est pas voulu, complétez la ventilation dans l'éditeur d'amortissements.</p>
    <p>Si vous avez choisi de <strong>passer en charges</strong> vos frais d'acquisition, l'outil ne crée pas la charge à votre place. L'année de l'achat, un contrôle <strong>orange</strong> nomme les biens dont les charges saisies n'atteignent pas le montant de ces frais : ajoutez la charge à la date de l'achat pour qu'elle soit déduite.</p>
    <p>Un contrôle <strong>rouge</strong> demande une correction avant de déclarer. Sur les immobilisations, vos composants dépassent la base amortissable, en général parce que la valeur du bien ou la part du terrain ont été modifiées après la ventilation. Sur le résultat, recalculez l'exercice &mdash; ou, s'il est clôturé, retrouvez la saisie faite après coup.</p>

    <h3>Bilan 2033-A : cases 110 et 112, et le total net</h3>
    <p>La ligne « Total général » du bilan a trois colonnes. La case <strong>110</strong> reçoit le total des valeurs <strong>brutes</strong> (égal à la case 044), la case <strong>112</strong> le total des <strong>amortissements</strong> (égal à la case 048). La troisième colonne, le total <strong>net</strong> de l'actif (110 &minus; 112), n'a <strong>pas de numéro de case</strong> : l'écran l'affiche avec un tiret.</p>
    <p>Avant la version 2.0, l'écran et le PDF affichaient ce total net sous le numéro 112, avec le libellé « Total actif » : recopié tel quel, il atterrissait dans la case des amortissements. Si vous avez déjà déposé une liasse avec ce montant en case 112, vérifiez-la.</p>

    <h3>Tableau 2033-C : quatre colonnes par ligne</h3>
    <p>Chaque ligne du 2033-C a quatre colonnes, chacune avec son propre numéro de case. L'écran les affiche toutes, avec le numéro devant chaque montant :</p>
    <ul>
        <li data-icon="&#x1F4E6;"><strong>Cadre I, valeurs brutes</strong> &mdash; début d'exercice (410, 420, 430, 440, 450, 470, total 490), augmentations (412&hellip;492), diminutions (414&hellip;494), fin d'exercice (416&hellip;496).</li>
        <li data-icon="&#x1F4C9;"><strong>Cadre II, amortissements</strong> &mdash; début d'exercice (500, 520, 530, 540, 560, total 570), dotations de l'exercice (502&hellip;572), diminutions (504&hellip;574), fin d'exercice (506&hellip;576). Le terrain ne s'amortit pas : sa ligne 510 reste vide.</li>
    </ul>
    <p>Un actif mis en service avant le 1<sup>er</sup> janvier de l'année figure au début de l'exercice ; mis en service pendant l'année (un meuble acheté, des travaux terminés), il compte dans les augmentations. Mis en service après le 31 décembre, il n'apparaît pas encore : il entrera dans la liasse de l'année suivante. Le terrain et les frais d'acquisition suivent la date de mise en location du bien, et un bien loué seulement l'année suivante ne figure pas encore au bilan. Les amortissements du début d'exercice sont ceux de la fin, moins la dotation de l'année.</p>
    <p>Les <strong>diminutions</strong> sont toujours à zéro : OpenLMNP ne gère pas encore la sortie d'un actif (vente, mise au rebut). Si vous avez cédé ou jeté une immobilisation dans l'année, faites corriger ces colonnes par votre comptable.</p>
    <p>Avant la version 2.0, les valeurs de fin d'exercice s'affichaient sous les numéros du début (410&hellip;490, 500&hellip;570). Si vous avez recopié ces montants, ils sont dans la mauvaise colonne.</p>

    <h3>Lignes 318, 350 et 360 du 2033-B</h3>
    <ul>
        <li data-icon="&#x2795;"><strong>318</strong> &mdash; la part de la dotation de l'année que le plafonnement (art. 39 C) empêche de déduire : elle est réintégrée au résultat et mise en report.</li>
        <li data-icon="&#x2796;"><strong>350</strong> &mdash; les amortissements mis en report les années précédentes et déduits cette année (« déductions diverses »).</li>
        <li data-icon="&#x1F4C9;"><strong>360</strong> &mdash; toujours à zéro. En location meublée non professionnelle, les déficits des années précédentes ne s'imputent pas sur la liasse : l'administration les reprend en cases 5GA à 5GJ de la 2042-C-PRO et les impute elle-même. La ligne 370 est donc égale à la ligne 352, et c'est ce bénéfice, avant imputation, qui va en 5NA. Les imputer aussi sur la liasse les déduirait deux fois.</li>
    </ul>
    <p>Jusqu'à la version 1.6.7, la ligne 360 affichait par erreur le report d'amortissements, et la ligne 350 manquait. Si vous avez déjà déposé une liasse avec des amortissements différés antérieurs, comparez ces lignes avec la nouvelle version.</p>

    <div class="ctx-warning">
        <strong>Plafond de la loi de finances pour 2027 : pas encore calculé.</strong> La loi n° 2026-1330 du 30 décembre 2026 (article 17) limite l'amortissement déductible des logements à <strong>2,5 % et 10 000 €</strong> par an et par foyer fiscal, ou à <strong>1,5 % et 5 000 €</strong> pour un meublé de tourisme. OpenLMNP ne l'applique pas encore : au-delà de ces limites, le résultat affiché est trop bas. À la lettre du texte, les comptes 2026 sont concernés, mais l'administration ne l'a pas encore confirmé : vérifiez ce point avant de clôturer 2026. Un contrôle orange le rappelle sur cet écran et dans le PDF.
    </div>

    <h3>D'où vient le résultat : le détail du résultat</h3>
    <p>Le PDF contient, juste après le 2033-B, une annexe <strong>« Détail du résultat »</strong> qui permet de refaire chaque ligne à la main, avec votre expert-comptable ou seul :</p>
    <ul>
        <li data-icon="&#x1F4B6;"><strong>Recettes</strong> &mdash; par bien, les loyers bruts déclarés en ligne 218 (hors taxe pour un bien assujetti à la TVA) et les commissions de plateforme, déclarées en ligne 242 et retenues en totalité, sans quote-part.</li>
        <li data-icon="&#x1F9FE;"><strong>Charges</strong> &mdash; chaque charge avec sa date, sa catégorie, sa ligne (242 ou 244) et son affectation. Une charge dédiée compte en totalité ; les charges partagées sont additionnées, puis la quote-part locative s'applique au total.</li>
        <li data-icon="&#x1F3E6;"><strong>Emprunts</strong> &mdash; intérêts et assurance de l'année, et la part retenue.</li>
        <li data-icon="&#x1F9EE;"><strong>Plafonnement des amortissements</strong> &mdash; le résultat avant amortissement, la dotation de l'année et le report des années passées, ce qui est déduit, ce qui part en report.</li>
        <li data-icon="&#x1F4C9;"><strong>Déficits antérieurs</strong> &mdash; millésime par millésime : imputable, périmé, restant. De quoi vérifier les cases 5GA à 5GJ de votre 2042-C-PRO, où l'administration les reprend.</li>
    </ul>
    <p>Comme le détail des immobilisations, cette annexe n'est pas à recopier sur votre déclaration.</p>
    <p>Jusqu'à la version 2.0, la ligne 218 portait les loyers nets des commissions, et les commissions ne figuraient sur aucune ligne de charge. Le résultat est inchangé : seuls la ligne 218 (et la case AB du 2031) et la ligne 242 augmentent du montant des commissions.</p>

    <h3>D'où vient chaque montant : le détail des immobilisations</h3>
    <p>Le tableau 2033-C agrège : une ligne « Constructions » de 60 000 € ne dit pas ce qu'elle contient. Le bloc <strong>« Détail des immobilisations »</strong>, dépliable en bas de cet écran et repris en annexe du PDF, donne une ligne par actif &mdash; son intitulé, son origine (composant du bien, travaux, mobilier, frais d'acquisition), la ligne du 2033-C où il atterrit, sa date de mise en service, sa durée, le prorata de sa première année (en jours), sa valeur brute, sa dotation, son cumul et ce qu'il reste à amortir. De quoi refaire chaque dotation à la main : annuité pleine = valeur brute ÷ durée, réduite au prorata la première année. Le plan complet, année par année, est dans l'onglet <strong>« Plan d'amortissement »</strong> du bien.</p>
    <p>Rien à recopier : ce tableau n'est pas un formulaire Cerfa, il sert à retrouver la provenance d'un chiffre qui vous surprend. Une précision utile pour le lire : les <strong>composants du bien ventilent</strong> sa valeur, ils ne s'y ajoutent pas &mdash; la colonne « Valeur brute » ne se totalise donc pas, et c'est voulu.</p>
    <p>Si l'explication ne suffit pas, le bouton <strong>« Rapport de diagnostic »</strong> en haut de l'écran rassemble en un texte tout ce qui produit votre liasse : valeurs saisies, base amortissable, composants, travaux, mobilier, passage au résultat (totaux par bien, plafonnement, déficits), lignes obtenues et écarts. Le libellé de vos charges n'y figure pas. Il ne part nulle part tout seul, et ne contient ni votre nom, ni votre adresse, ni votre commune &mdash; joignez-le à votre message pour qu'on puisse vous répondre sans vous faire tout ressaisir.</p>

    <h3>Tableau 2033-D : un cadre à laisser vide, deux reports à ne pas confondre</h3>
    <p>Le cadre <strong>« Déficits reportables »</strong> du 2033-D (cases 982, 983, 984, 860 et 870, où 870 = 984 + 860) se laisse <strong>vide</strong> en location meublée non professionnelle : la notice officielle le réserve aux sociétés à l'impôt sur les sociétés. Vous suivez pourtant deux reports bien distincts, et les mélanger, c'est déclarer des reports que vous n'avez pas.</p>
    <ul>
        <li data-icon="&#x1F4C9;"><strong>Vos déficits reportables</strong> : l'administration les reprend elle-même en cases 5GA à 5GJ de la 2042-C-PRO, une case par année d'origine. Un déficit de location meublée non professionnelle ne s'impute que sur vos <strong>bénéfices de même nature</strong>, et seulement pendant <strong>dix ans</strong> (CGI art. 156, I-1&deg; ter). Il ne s'impute jamais sur votre salaire. Le PDF détaille le stock dans l'annexe « Déficits antérieurs ».</li>
        <li data-icon="&#x1F522;"><strong>Vos amortissements différés</strong> : la part d'amortissement que vous n'avez pas pu déduire parce qu'elle aurait creusé un déficit. Elle n'est pas un déficit. Celle des exercices clos jusqu'en 2026 s'utilise <strong>jusqu'en 2036</strong>, celle des exercices suivants est perdue (loi de finances pour 2027). Elle n'a pas de case : l'écran et le PDF en donnent le suivi (ouverture, différés de l'exercice en ligne 318, repris en ligne 350, clôture), à conserver d'une année sur l'autre.</li>
    </ul>
    <p>Jusqu'à la 2.0, OpenLMNP remplissait ce cadre : les déficits en 982 à 984, et les amortissements différés en 870. Beaucoup de cabinets y portent aussi ces derniers : c'est pourquoi la reprise d'un dossier les cherche encore en case 870 de votre ancienne liasse.</p>

    <div class="ctx-warning">
        <strong>Vos anciennes liasses portaient l'amortissement différé dans les cases de déficits.</strong> Jusqu'à la version 1.3.2, les cases 982, 983 et 984 recevaient le montant des amortissements réputés différés : une liasse déjà téléchargée ou déjà transmise affiche donc des déficits qui n'existaient pas. Les valeurs de cet écran sont les valeurs corrigées. Si une déclaration déjà déposée est concernée, régénérez la liasse depuis la page Exercices &mdash; un encart vous le rappelle en haut de cet écran tant que vous avez une liasse d'avant la correction.
    </div>

    <h3>Noter le dépôt : ce qui distingue une liasse déposée d'une liasse imprimée</h3>
    <p>Générer le PDF ou recopier les cases ne dépose rien. Une fois la transmission faite, l'administration rend une preuve : un <strong>certificat de dépôt</strong> pour une saisie en ligne, un <strong>compte rendu de traitement accepté</strong> pour un envoi EDI. Le bouton <strong>« Dépôt »</strong>, en haut de cet écran comme sur chaque ligne de la page Exercices, enregistre sa date et son numéro.</p>
    <p>Rien ne les devine : ni la génération du PDF, ni la clôture de l'exercice ne valent dépôt. Tant que vous n'avez rien saisi, l'exercice reste sans marque &mdash; c'est voulu, une date inventée serait pire qu'une case vide. Une fois notés, un bandeau vert le rappelle sur cet écran, un badge <strong>Déposée</strong> apparaît dans la liste des exercices, et vos assistants connectés en MCP peuvent les lire.</p>
    <p>Le numéro d'accusé est facultatif : si vous ne l'avez pas sous la main, la date seule suffit. Pour annuler l'enregistrement &mdash; dépôt noté par erreur, ou déclaration rectificative &mdash; rouvrez <strong>« Dépôt »</strong> et videz la date : le numéro s'efface avec elle, parce qu'un accusé sans date ne prouve rien.</p>
    <p>Attention à un décalage : les montants de cet écran sont recalculés à chaque affichage. S'ils ont changé depuis votre dépôt (une charge ajoutée, une ventilation corrigée), la liasse déposée ne les porte pas &mdash; c'est une déclaration rectificative qu'il faut, pas un simple recalcul.</p>

    <div class="ctx-warning">
        <strong>Important :</strong> La liasse fiscale (2031, 2033) doit être envoyée séparément au SIE (Service des Impôts des Entreprises) dont vous dépendez.
    </div>
</div>

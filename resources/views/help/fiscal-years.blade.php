<div class="ctx-help">
    <h3>Exercices fiscaux</h3>
    <p>Un exercice fiscal correspond à une année civile. C'est ici que le résultat fiscal est calculé pour votre déclaration de revenus.</p>

    <h3>Créer un exercice</h3>
    <div class="ctx-step"><span class="ctx-step-num">1</span><span class="ctx-step-text">Vérifiez que toutes les recettes et charges de l'année sont saisies</span></div>
    <div class="ctx-step"><span class="ctx-step-num">2</span><span class="ctx-step-text">Créez l'exercice via l'assistant ou le bouton « Nouveau »</span></div>
    <div class="ctx-step"><span class="ctx-step-num">3</span><span class="ctx-step-text">Lancez le calcul du résultat fiscal</span></div>

    <h3>Résultat fiscal</h3>
    <p>Le calcul : <strong>Recettes - Charges - Amortissements = Résultat</strong></p>
    <p>L'amortissement est plafonné pour ne pas créer de déficit. L'excédent non utilisé est reporté sur les années suivantes. Ce report prend fin avec les exercices clos à partir de 2027 : le stock arrêté fin 2026 s'utilise jusqu'en 2036.</p>

    <div class="ctx-warning">
        <strong>Plafond de la loi de finances pour 2027 : pas encore calculé.</strong> La loi n° 2026-1330 du 30 décembre 2026 (article 17) limite l'amortissement déductible des logements à <strong>2,5 % et 10 000 €</strong> par an et par foyer fiscal, ou à <strong>1,5 % et 5 000 €</strong> pour un meublé de tourisme. OpenLMNP ne l'applique pas encore : au-delà de ces limites, le résultat affiché est trop bas. À la lettre du texte, les comptes 2026 sont concernés, mais l'administration ne l'a pas encore confirmé : vérifiez ce point avant de clôturer 2026.
    </div>

    <h3>Amortissements déduits</h3>
    <p>Un bloc, en bas de la fiche de l'exercice, répartit ce qui est <strong>admis en déduction</strong> cette année-là entre deux catégories qui ne se traitent pas pareil à la revente (voir l'onglet <strong>« Revente »</strong> de chaque bien) :</p>
    <ul>
        <li data-icon="&#x1F3D7;"><strong>Réintégrable</strong> &mdash; immeuble (composants), travaux et frais d'acquisition amortis. Depuis la loi de finances pour 2025 (CGI art. 150 VB III), ces amortissements sont réintégrés dans la plus-value au moment de la vente.</li>
        <li data-icon="&#x1F6CB;"><strong>Mobilier</strong> &mdash; jamais réintégré, quelle que soit la durée de détention.</li>
    </ul>
    <p>Chaque catégorie distingue ce qui vient de <strong>l'amortissement de l'année</strong> de ce qui est <strong>repris sur le stock de reports</strong> (différés des années précédentes) : un report garde la composition de l'année où il est né, pas celle de l'année qui le consomme. Un report d'ouverture d'une reprise, lui, n'a aucune composition connue : il apparaît en <strong>« non ventilé »</strong>, jamais deviné.</p>
    <div class="ctx-warning">
        <strong>C'est une estimation.</strong> Aucune instruction BOFiP ne commente encore ce III de l'article 150 VB : la convention retenue pour répartir un amortissement entre les deux catégories est propre à l'application.
    </div>

    <h3>Documents générés</h3>
    <ul>
        <li data-icon="&#x1F4C4;"><strong>Liasse fiscale PDF</strong> &mdash; Formulaires 2031, 2033-A, 2033-B, 2033-C et 2033-D pré-remplis, avec en annexe le détail des immobilisations et le détail du résultat (chaque charge, la quote-part, le plafonnement des amortissements, les déficits)</li>
        <li data-icon="&#x1F4BE;"><strong>FEC</strong> &mdash; Fichier des Écritures Comptables (obligatoire en cas de contrôle)</li>
    </ul>
    <p>Ces deux documents sont <strong>reconstruits à chaque téléchargement</strong> et ne sont jamais conservés sur le serveur : ils portent l'intégralité de votre comptabilité (adresses, SIREN, résultats, écritures), et rien de tout cela n'a de raison de séjourner sur le disque. Conservez le fichier que vous téléchargez : c'est lui qui fait foi de ce que vous avez déclaré, et le régénérer plus tard, après une correction de saisie, ne donnera pas les mêmes chiffres.</p>

    <h3>La colonne « Dépôt »</h3>
    <p>Un badge <strong>Déposée</strong> marque l'exercice dont la liasse a réellement été transmise. Il ne se pose pas tout seul : l'action <strong>« Dépôt »</strong>, dans le menu <strong>⋮</strong> en bout de ligne, enregistre la date du dépôt et le numéro de l'accusé (certificat de dépôt en saisie en ligne, compte rendu de traitement en EDI). Survolez le badge pour les relire.</p>
    <p>Générer le PDF ci-dessus ne dépose rien, et clôturer un exercice non plus : sans cette saisie, rien ne distingue une liasse imprimée d'une liasse transmise. Pour effacer un dépôt noté par erreur, rouvrez <strong>« Dépôt »</strong> et videz la date.</p>

    <h3>Exercice de reprise : les soldes d'ouverture</h3>
    <p>Vous arrivez d'un expert-comptable ou d'un autre logiciel ? Le bouton <strong>« Reprendre un dossier »</strong>, en haut de cette liste, saisit d'un coup ce que votre dernière liasse vous laisse en report. On ne renseigne pas ces montants exercice par exercice.</p>
    <ul>
        <li data-icon="&#x1F522;"><strong>Amortissements différés</strong> &mdash; souvent portés en 2033-D case 870 par les cabinets, ou dans leur état de suivi. La part d'amortissement que vous n'avez pas pu déduire faute de bénéfice : celle des exercices clos jusqu'en 2026 s'utilise <strong>jusqu'en 2036</strong>.</li>
        <li data-icon="&#x1F4C9;"><strong>Déficits reportables</strong> &mdash; 2033-D case 984, à ventiler <strong>par année d'origine</strong> : chacun ne s'impute que sur vos bénéfices de location meublée des <strong>dix</strong> années suivantes. L'assistant affiche, pour chaque ligne, sa dernière année d'imputation.</li>
        <li data-icon="&#x1F5C3;"><strong>Amortissements cumulés</strong> &mdash; 2033-A case 030. Donnée de contrôle : elle sert à vérifier que la reprise tombe juste, elle n'entre dans aucun calcul de résultat.</li>
    </ul>

    <h3>La colonne « Reprise »</h3>
    <p>Un badge <strong>Reprise</strong> marque l'exercice qui porte des soldes d'ouverture. Survolez-le : l'infobulle rappelle les montants repris et leur provenance (liasse fiscale, saisie manuelle&hellip;).</p>

    <div class="ctx-warning">
        <strong>Un exercice N-1 vide écrase votre report.</strong> Si l'année qui précède votre reprise figure dans cette liste sans rien contenir (brouillon créé puis jamais alimenté), c'est elle qui devrait fournir le report &mdash; et elle vaut 0 €. Vos soldes d'ouverture sont conservés, mais le badge <strong>Reprise</strong> passe au rouge et l'infobulle vous le dit : supprimez ou complétez cet exercice vide pour que la chaîne soit juste.
    </div>

    <div class="ctx-tip" style="margin-top:12px;">
        <strong>Après avoir corrigé un montant ancien :</strong> les exercices déjà enregistrés gardent leurs totaux figés. Le bouton <strong>« Recalculer la chaîne »</strong> les rejoue dans l'ordre chronologique pour que les reports redeviennent cohérents.
    </div>

    <h3>Export groupé des justificatifs</h3>
    <p>Le bouton <strong>« Justificatifs »</strong> réunit dans une archive ZIP les pièces d'une année ou d'un type. Deux points à connaître si vous avez activé le coffre-fort :</p>
    <ul>
        <li data-icon="&#x1F512;"><strong>Coffre verrouillé, l'export est refusé</strong> &mdash; plutôt que de produire une archive silencieusement amputée des fichiers illisibles. Déverrouillez le coffre depuis <strong>Paramètres &rsaquo; Coffre-fort</strong>, puis recommencez.</li>
        <li data-icon="&#x1F4E6;"><strong>L'archive produite est en clair</strong>, par nature : c'est un ZIP destiné à être ouvert ailleurs, il ne peut pas rester chiffré. Traitez-le comme n'importe quel dossier de pièces comptables une fois téléchargé.</li>
    </ul>

    <div class="ctx-tip">
        <strong>Astuce :</strong> Comparez avec le micro-BIC dans le simulateur pour vérifier que le régime réel reste avantageux.
    </div>
</div>

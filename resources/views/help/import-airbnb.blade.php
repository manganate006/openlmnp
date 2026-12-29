<div class="ctx-help">
    <h3>Import CSV Airbnb</h3>
    <p>Importez automatiquement vos revenus depuis un fichier CSV téléchargé sur Airbnb.</p>

    <h3>Comment obtenir le fichier</h3>
    <div class="ctx-step"><span class="ctx-step-num">1</span><span class="ctx-step-text">Connectez-vous sur <strong>airbnb.fr</strong> en <strong>mode hôte</strong></span></div>
    <div class="ctx-step"><span class="ctx-step-num">2</span><span class="ctx-step-text">Ouvrez le <strong>menu</strong> puis cliquez sur <strong>Revenus</strong><br><span style="font-size:.85em;opacity:.7">ou directement : airbnb.fr/users/transaction_history</span></span></div>
    <div class="ctx-step"><span class="ctx-step-num">3</span><span class="ctx-step-text">Sélectionnez l'onglet <strong>Montants payés</strong></span></div>
    <div class="ctx-step"><span class="ctx-step-num">4</span><span class="ctx-step-text">Filtrez par <strong>année</strong> (ex. : 01/01/2025 &ndash; 31/12/2025)</span></div>
    <div class="ctx-step"><span class="ctx-step-num">5</span><span class="ctx-step-text">Cliquez sur <strong>Exporter en CSV</strong> et téléchargez le fichier</span></div>

    <h3>Formats supportés</h3>
    <ul>
        <li data-icon="&#x1F1EC;&#x1F1E7;"><strong>CSV anglais</strong> &mdash; Séparateur virgule, point décimal</li>
        <li data-icon="&#x1F1EB;&#x1F1F7;"><strong>CSV français</strong> &mdash; Séparateur point-virgule, virgule décimale</li>
    </ul>

    <h3>Montant brut et commission</h3>
    <p>Dans l'historique des transactions, la colonne « Montant » est ce qu'Airbnb vous verse, <strong>commission déjà retirée</strong>. L'outil enregistre la recette brute (la colonne <strong>Revenus bruts</strong>, à défaut « Montant » plus « Frais de service ») et la commission à part, déduite une seule fois. Vous retrouvez le net versé en retirant la commission de la recette.</p>

    <h3>Lignes ignorées</h3>
    <p>L'aperçu liste chaque ligne du fichier qui n'est pas importée, avec sa raison : les virements (« Payout »), qui règlent des réservations déjà comptées, les annulations, les montants nuls et les lignes sans montant.</p>
    <p>Une ligne <strong>Régularisation</strong> est un remboursement partiel au voyageur, rattaché à une réservation par son code de confirmation. Ce n'est pas une charge : elle diminue la recette de cette réservation, et Airbnb vous rend au passage une part de sa commission. L'outil ne l'importe pas, mais l'aperçu indique le <strong>montant brut</strong> et la <strong>commission</strong> à retirer. Ouvrez ensuite la recette de la réservation dans <strong>Recettes</strong> et diminuez son montant et sa commission de ces deux valeurs.</p>

    <h3>Gestion des doublons</h3>
    <p>Les réservations déjà importées sont détectées automatiquement et ne seront pas dupliquées, y compris celles importées avant la version 2.7.1 au montant net.</p>

    <h3>Recettes importées avant la version 2.7.1</h3>
    <p>Jusqu'à la version 2.7.0, l'import enregistrait le montant versé, commission déjà retirée, comme recette brute : la commission était déduite deux fois et le résultat de l'exercice était trop bas. Si vous êtes concerné, un encart le signale sur le tableau de bord et sur l'écran des <strong>Recettes</strong>, exercice par exercice. Le bouton <strong>Corriger</strong> ajoute la commission à chaque recette concernée, après votre confirmation, puis recalcule les exercices en brouillon.</p>
    <div class="ctx-warning">
        <strong>Exercice clôturé :</strong> rien n'y est modifié. Pour le corriger, rouvrez-le depuis <strong>Exercices fiscaux</strong>, puis revenez sur l'encart. Si la déclaration de cet exercice est déjà déposée, une déclaration rectificative peut être nécessaire.
    </div>

    <h3>Taxe de séjour</h3>
    <p>Quand l'export « Historique des transactions » la détaille (colonne <strong>Taxes reversées par Airbnb</strong>), elle est reprise dans le champ <strong>Taxe de séjour</strong> de chaque recette, visible dans l'aperçu avant import. Elle n'est <strong>pas comprise dans le montant du loyer</strong> : Airbnb la collecte et la reverse à la commune pour votre compte, ce n'est pas une recette imposable. L'export « Réservations » ne contient pas cette colonne : la taxe de séjour y reste à 0, comme avant.</p>

    <h3>Ce que devient le fichier déposé</h3>
    <p>Votre export Airbnb contient les noms de vos voyageurs et les montants versés. Il est <strong>supprimé du serveur dès l'import confirmé</strong> ; un aperçu que vous abandonnez en cours de route est effacé sous 24 heures. Rien à nettoyer de votre côté.</p>

    <div class="ctx-warning">
        <strong>Attention :</strong> Vérifiez que le bien sélectionné correspond bien aux réservations du fichier CSV.
    </div>
</div>

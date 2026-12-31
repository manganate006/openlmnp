<div class="ctx-help">
    <h3>Gestion des recettes</h3>
    <p>Enregistrez ici tous les loyers perçus via Airbnb, Booking, en direct, ou depuis un bail de location à l'année.</p>

    <h3>Saisie des recettes</h3>
    <ul>
        <li data-icon="&#x1F4B0;"><strong>Montant</strong> &mdash; Le montant <strong>brut</strong> payé par le voyageur ou le locataire, avant la commission de la plateforme (TTC pour un bien assujetti à la TVA). Pour un loyer, c'est le loyer et les charges, qui sont imposables ensemble</li>
        <li data-icon="&#x1F4B3;"><strong>Commission plateforme</strong> &mdash; Ce que la plateforme a retenu sur ce loyer, tel qu'indiqué sur votre relevé. Le net encaissé est calculé tout seul</li>
        <li data-icon="&#x1F4C5;"><strong>Date</strong> : la date à laquelle la recette compte. Pour un loyer généré depuis un bail, c'est celle de son échéance</li>
        <li data-icon="&#x2705;"><strong>Encaissé le</strong> : pour une recette en direct ou en loyer, le jour où l'argent est arrivé. Pour mémoire, aucun calcul ne le lit</li>
        <li data-icon="&#x1F3E0;"><strong>Bien</strong> &mdash; Le bien concerné par cette recette</li>
        <li data-icon="&#x1F4CE;"><strong>Justificatif</strong> &mdash; Joignez le relevé ou la facture plateforme</li>
    </ul>
    <p>Une location meublée à l'année se gère de préférence depuis <strong>Baux</strong>, qui génère ces recettes tout seul (source « Loyer (location longue durée) ») : voir son aide dédiée pour le détail fiscal (charges, dépôt de garantie).</p>

    <h3>Import CSV</h3>
    <p>Plutôt que de saisir manuellement, vous pouvez importer un fichier CSV depuis Airbnb via le menu <strong>Import Airbnb</strong>. Les doublons sont détectés automatiquement. Chaque recette importée porte le montant brut du séjour, et la commission Airbnb à part.</p>
    <p>Un encart <strong>« Des recettes Airbnb ont été importées sans leur commission »</strong> en haut de cet écran signale des recettes importées avant la version 2.7.1 au montant versé, commission déjà retirée : la commission y était déduite deux fois. Le bouton <strong>Corriger</strong> de l'exercice ajoute la commission à chaque recette concernée et recalcule les exercices en brouillon. Un exercice clôturé n'est jamais modifié : il faut d'abord le rouvrir, et une déclaration déjà déposée peut appeler une déclaration rectificative.</p>
    <p>Vous pouvez aussi déposer le <strong>rapport annuel de revenus</strong> de la plateforme dans <strong>Importer un justificatif</strong> : il crée une recette par mois loué, au montant brut, commission enregistrée à part.</p>
    <div class="ctx-warning">
        <strong>Un seul des deux chemins.</strong> Le CSV et le relevé annuel portent les mêmes euros, l'un par réservation, l'autre par mois. Les importer tous les deux compte votre année en double &mdash; et comme les montants ne coïncident jamais, la détection de doublons ne peut rien y voir.
    </div>

    <h3>Sur la liasse</h3>
    <p>Les loyers bruts vont en ligne <strong>218</strong> du 2033-B (hors taxe pour un bien assujetti à la TVA), et les commissions en ligne <strong>242</strong>, autres charges externes, retenues en totalité : elles ne concernent que la location, la quote-part de surface ne s'y applique pas. Le résultat est le même que si l'on déclarait les loyers nets.</p>
    <div class="ctx-warning">
        <strong>Une commission, un seul endroit.</strong> Si la commission figure déjà sur la recette, ne la saisissez pas aussi en charge « Commissions plateformes » : elle serait déduite deux fois. Cette catégorie de charge sert aux frais facturés à part, sans recette correspondante (abonnement à un logiciel de gestion des annonces, par exemple).
    </div>

    <div class="ctx-warning">
        <strong>Attention :</strong> Ne pas inclure la taxe de séjour dans les recettes &mdash; elle est collectée pour le compte de la commune et n'est pas un revenu.
    </div>

    <h3>Aide aux travaux (MaPrimeRénov', prime CEE)</h3>
    <p>Une aide reçue pour des travaux amortis se saisit ici, avec la source « Autre » : en une fois, ou étalée au rythme de l'amortissement des travaux. Le calcul de la part à saisir chaque année et ses limites sont expliqués dans l'aide de l'écran <strong>Travaux</strong>.</p>

    <h3>Occupation personnelle (avantage en nature)</h3>
    <p>Si vous occupez vous-même, à titre privé, une partie de l'année un bien inscrit au bilan (par exemple une résidence secondaire louée l'été, occupée l'hiver), la méthode admise pour un LMNP au réel consiste à déduire la totalité des charges et des amortissements, et à compter en recette la <strong>valeur locative réelle</strong> des périodes d'occupation personnelle (BOI-BIC-CHAMP-40-20 § 59 ; Conseil d'État, 16/04/1980, n° 10828).</p>
    <ul>
        <li data-icon="&#x2696;"><strong>Nature</strong> &mdash; choisissez « Occupation personnelle (avantage en nature) » : la source, la commission et les informations de réservation disparaissent du formulaire, elles ne concernent que les plateformes</li>
        <li data-icon="&#x1F4B0;"><strong>Montant</strong> &mdash; la valeur locative réelle de la période occupée, à documenter (vos propres tarifs de saison pour une durée équivalente, ou ceux d'un bien comparable du même secteur)</li>
        <li data-icon="&#x1F6AB;"><strong>Pas de TVA, pas de commission</strong> &mdash; l'avantage en nature n'a ni plateforme ni assujettissement à la TVA : ces champs sont masqués et forcés à zéro, quoi qu'on y saisisse</li>
    </ul>
    <p>Cette recette reste un <strong>produit</strong> comme un loyer : elle entre dans le résultat fiscal et dans les recettes de la 2033-B comme de la 2031. Elle est en revanche <strong>exclue du seuil de 23 000 €</strong> qui affilie un loueur de courte durée à la sécurité sociale des indépendants, n'étant pas un loyer acquis d'un client (BOI-BIC-CHAMP-40-10 § 110), et exclue du comparatif micro-BIC, qui ne déduit aucune charge et n'a donc pas à en tenir compte.</p>
    <p>Elle ne compte pas non plus dans le plafond de l'amortissement, qui ne peut pas dépasser les loyers diminués des autres charges (art. 39 C du CGI). Aucun texte ne dit si la valeur locative entre dans ce plafond : l'application retient la lecture prudente et le calcule sur les seuls loyers. L'amortissement qui dépasse est reporté sur les années suivantes. Pour les exercices clos à partir de 2027, il est perdu (loi de finances pour 2027), ce que l'application ne calcule pas encore.</p>
    <div class="ctx-warning">
        <strong>Une seule méthode à la fois.</strong> L'autre méthode est le prorata : vous ne déduisez les charges partagées et l'amortissement que pour la part de l'année où le bien est loué, et vous ne saisissez alors aucune valeur locative. C'est la règle quand le bien n'est pas inscrit au bilan. Ne cumulez jamais les deux sur le même bien et le même exercice : un prorata avec cette recette en plus vous taxerait deux fois sur la même occupation.
    </div>
</div>

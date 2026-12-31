<div class="ctx-help">
    <h3>Simulateur micro-BIC vs régime réel</h3>
    <p>Comparez les deux régimes fiscaux pour déterminer lequel est le plus avantageux pour votre situation.</p>

    <h3>Les deux régimes</h3>
    <ul>
        <li data-icon="&#x1F4CA;"><strong>Micro-BIC</strong> &mdash; Abattement forfaitaire de 50 % (location meublée de longue durée, ou meublé de tourisme classé) ou 30 % (meublé de tourisme non classé). Simple mais souvent moins avantageux.</li>
        <li data-icon="&#x1F4C8;"><strong>Régime réel</strong> &mdash; Déduction des charges réelles + amortissements. Plus avantageux quand les amortissements sont élevés.</li>
    </ul>
    <p>Pour une <strong>indivision</strong>, le micro-BIC suit les mêmes règles que pour un dossier individuel&nbsp;: son plafond se compte sur la totalité des recettes de l'indivision. Une indivision gérée en commun peut, en droit, former une société de fait exclue du micro-BIC (Conseil d'État du 14/11/2025, n° 495516)&nbsp;: faites valider votre situation par un expert-comptable avant de l'appliquer.</p>

    <h3>Comment lire les résultats</h3>
    <ul>
        <li data-icon="&#x2705;"><strong>Économie</strong> &mdash; La différence entre les deux régimes. Si positive, le réel est plus avantageux.</li>
        <li data-icon="&#x1F4B0;"><strong>Base imposable</strong> &mdash; Le montant soumis à l'impôt dans chaque régime</li>
    </ul>

    <p>Le résultat au régime réel est celui de votre liasse. Le détail du calcul en reprend chaque terme&nbsp;: commissions, charges, intérêts, assurance et frais d'emprunt, amortissements du bien, des travaux, du mobilier et des frais d'acquisition, et amortissements reportés des exercices précédents. Un résultat négatif est affiché comme un déficit.</p>

    <div class="ctx-warning">
        <strong>Plafond de la loi de finances pour 2027 : pas encore calculé.</strong> La loi n° 2026-1330 du 30 décembre 2026 (article 17) limite l'amortissement déductible des logements à <strong>2,5 % et 10 000 €</strong> par an et par foyer fiscal, ou à <strong>1,5 % et 5 000 €</strong> pour un meublé de tourisme. OpenLMNP ne l'applique pas encore : au-delà de ces limites, le résultat affiché est trop bas. L'avantage du réel peut donc être surestimé.
    </div>

    <h3>Prélèvements sociaux : pas toujours 18,6 %</h3>
    <p>Quand le réel l'emporte, le simulateur ajoute à l'économie d'impôt une économie de <strong>prélèvements sociaux</strong>, à 18,6 % de l'écart entre les deux régimes.</p>
    <p>Elle disparaît si vous louez en courte durée et que vos recettes de l'année dépassent <strong>23 000 €</strong> : vous êtes alors affilié à la sécurité sociale des indépendants, vos revenus supportent des cotisations sociales et pas ces prélèvements. Un encadré orange le signale. Le simulateur ne chiffre pas ces cotisations, qui dépendent de votre statut social : le simulateur de l'Urssaf le fait. Pour corriger le calcul, utilisez le bouton « Cotisations sociales » de l'écran Télédéclaration.</p>

    <h3>Filtres</h3>
    <p>Sélectionnez l'année et le bien pour affiner la simulation. Les données sont calculées à partir de vos recettes, charges et amortissements réels.</p>

    <h3>Repère de loyer du marché</h3>
    <p>
        Quand la commune d'un bien est connue (après un clic sur « Estimer (DVF) » sur sa fiche),
        le simulateur affiche un repère de loyer &mdash; la « Carte des loyers » de l'ANIL.
        <strong>C'est le loyer d'une location NON meublée, charges comprises</strong> : ce n'est
        donc pas une recette de meublé, seulement un point de comparaison avec le marché de la
        location vide. Il n'entre dans aucun calcul fiscal ni dans la simulation elle-même.
    </p>
    <p>
        Pour un bien à Paris, Lyon ou Marseille, le repère se lit par arrondissement, comme
        l'estimation DVF. Sans commune identifiée, ou pour une commune hors du périmètre de la
        source, le repère ne s'affiche simplement pas.
    </p>
    <p>
        Sur une instance tout juste installée ou mise à jour, le repère peut manquer quelques
        heures le temps de l'import automatique quotidien &mdash; rien à faire, il apparaît de
        lui-même dès que la commune du bien est connue.
    </p>
    <p>
        Le millésime affiché est celui réellement importé, avec un lien vers la fiche
        data.gouv.fr correspondante. La recherche du millésime suivant se fait automatiquement
        chaque jour, sans intervention &mdash; rien à relever ni mettre à jour à la main.
    </p>

    <div class="ctx-tip">
        <strong>Astuce :</strong> Utilisez la projection pluriannuelle pour anticiper le moment où le micro-BIC redeviendra plus intéressant (quand les amortissements seront épuisés).
    </div>
</div>

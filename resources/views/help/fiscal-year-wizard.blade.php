<div class="ctx-help">
    <h3>Assistant de création d'exercice</h3>
    <p>Cet assistant vous aide à créer un nouvel exercice fiscal et vérifie la cohérence de vos données avant le calcul.</p>
    <p>L'année proposée à l'ouverture est le premier exercice manquant de votre chaîne. S'il n'en manque aucun, c'est votre exercice en brouillon le plus récent. Si vous avez repris un dossier tenu par un cabinet, c'est le premier exercice non clôturé qui suit votre dernière liasse : les années qu'elle couvre ne sont jamais proposées.</p>

    <p>Les recettes, les charges, les amortissements et le résultat affichés sont ceux de la liasse&nbsp;: les charges comprennent les intérêts, l'assurance et les frais d'emprunt. Un résultat négatif est un déficit.</p>

    <div class="ctx-warning">
        <strong>Plafond de la loi de finances pour 2027 : pas encore calculé.</strong> La loi n° 2026-1330 du 30 décembre 2026 (article 17) limite l'amortissement déductible des logements à <strong>2,5 % et 10 000 €</strong> par an et par foyer fiscal, ou à <strong>1,5 % et 5 000 €</strong> pour un meublé de tourisme. OpenLMNP ne l'applique pas encore : au-delà de ces limites, le résultat affiché est trop bas. À la lettre du texte, les comptes 2026 sont concernés, mais l'administration ne l'a pas encore confirmé : vérifiez ce point avant de clôturer 2026.
    </div>

    <h3>Vérifications automatiques</h3>
    <ul>
        <li data-icon="&#x2705;"><strong>Recettes complètes</strong> &mdash; Toutes les recettes de l'année sont-elles saisies ?</li>
        <li data-icon="&#x2705;"><strong>Charges enregistrées</strong> &mdash; Les charges récurrentes sont-elles présentes ?</li>
        <li data-icon="&#x2705;"><strong>Justificatifs</strong> &mdash; Toutes les pièces sont-elles jointes ?</li>
        <li data-icon="&#x2705;"><strong>Cohérence</strong> &mdash; Les montants sont-ils plausibles par rapport à N-1 ?</li>
    </ul>

    <div class="ctx-tip">
        <strong>Astuce :</strong> Corrigez les anomalies signalées avant de valider l'exercice pour éviter des erreurs dans votre déclaration.
    </div>
</div>

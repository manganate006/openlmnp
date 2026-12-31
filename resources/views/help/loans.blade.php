<div class="ctx-help">
    <h3>Gestion des emprunts</h3>
    <p>Renseignez vos prêts immobiliers pour que les intérêts et l'assurance emprunteur soient automatiquement déduits en charges.</p>

    <h3>Informations à saisir</h3>
    <ul>
        <li data-icon="&#x1F4B5;"><strong>Capital emprunté</strong> &mdash; Montant total du prêt</li>
        <li data-icon="&#x1F4C8;"><strong>Taux d'intérêt</strong> &mdash; Taux nominal annuel</li>
        <li data-icon="&#x1F4C5;"><strong>Durée</strong> &mdash; Nombre de mois du prêt</li>
        <li data-icon="&#x1F5D3;"><strong>Date de début</strong> &mdash; Date d'effet du prêt, c'est-à-dire du déblocage des fonds. Sans autre précision, la 1re échéance tombe un mois plus tard</li>
        <li data-icon="&#x1F4C6;"><strong>Date de la 1re échéance</strong> &mdash; Facultative. Renseignez-la si votre 1re échéance ne tombe pas un mois après le déblocage, par exemple fonds débloqués le 10 mars et échéances le 20 de chaque mois à partir du 20 avril. Votre banque facture alors un mois d'intérêts au prorata des jours réels de cette 1re période (41 jours du 10 mars au 20 avril, rapportés aux 31 jours du 20 mars au 20 avril), et OpenLMNP fait de même : la 1re échéance est plus élevée que les suivantes, et ce supplément d'intérêts est déductible comme les autres</li>
        <li data-icon="&#x1F6E1;"><strong>Assurance</strong> &mdash; Montant mensuel de l'assurance emprunteur</li>
    </ul>

    <h3>Ce qui est déductible</h3>
    <p>Seuls les <strong>intérêts d'emprunt</strong> et l'<strong>assurance emprunteur</strong> sont déductibles (pas le capital remboursé). La quote-part surface s'applique si le bien est partiellement loué.</p>
    <p>Sur la liasse, ils ne vont pas sur la même ligne du 2033-B : les intérêts en <strong>294</strong> (charges financières), l'assurance emprunteur en <strong>242</strong> (autres charges externes), comme toute prime d'assurance.</p>

    <h3>Frais d'emprunt</h3>
    <p>Saisissez sur l'emprunt les <strong>frais de dossier, de courtage et la part non restituable de la caution</strong> (la part qui vous sera rendue en fin de prêt n'est pas une charge). Ne les saisissez pas une seconde fois en dépense : ils seraient déduits deux fois.</p>
    <p>Si vous déposez votre <strong>offre de prêt</strong> dans « Importer un justificatif », ces frais sont repris automatiquement quand le document les mentionne en toutes lettres &mdash; un simple tableau d'amortissement bancaire ne les porte en général pas, à compléter alors vous-même à la relecture. La liste des emprunts affiche une colonne <strong>« Frais d'emprunt »</strong> (masquable, bouton de choix des colonnes) pour les retrouver d'un coup d'œil.</p>
    <p>Par défaut, ils sont déduits <strong>en une fois</strong> l'année de leur paiement (ligne <strong>242</strong>). Depuis votre profil (section « Frais d'emprunt »), vous pouvez opter pour un <strong>étalement</strong> sur la durée du prêt (art. 39-1-1° quater du CGI) : chaque année reçoit alors une fraction, en ligne <strong>294</strong> comme les intérêts.</p>
    <p>L'étalement est surtout utile quand la <strong>première année est déficitaire</strong> (achat en cours d'année, peu de loyers). Déduits en une fois, les frais grossissent un déficit qui ne se reporte que sur dix ans, alors que l'amortissement ramène souvent les années suivantes à zéro : ce déficit risque de se perdre. Étalés, ils réduisent le résultat des années bénéficiaires et laissent autant d'amortissement en réserve. Cet intérêt disparaît pour les exercices clos à partir de 2027 : l'amortissement non déduit y est perdu (loi de finances pour 2027).</p>
    <p>L'option est <strong>globale</strong> : elle vaut pour les frais payés à partir de l'année choisie, sur tous vos emprunts, et elle est <strong>irrévocable pendant deux ans</strong>. Les frais payés avant cette année restent déduits en une fois.</p>
    <p>Quand l'étalement s'applique, chaque emprunt choisit sa propre <strong>méthode d'étalement</strong> (deux emprunts du même dossier peuvent en retenir des différentes). Par défaut, les <strong>fractions sont égales</strong> chaque année. Vous pouvez opter pour un étalement <strong>au prorata des intérêts courus</strong> : la fraction est alors plus grande les premières années, qui portent plus d'intérêts, et diminue ensuite avec le capital restant dû. Cette seconde méthode suppose un tableau d'amortissement ; sans lui, l'application revient automatiquement aux fractions égales.</p>

    <h3>Remboursement anticipé</h3>
    <p>Si vous avez remboursé un emprunt par anticipation, saisissez-le (date et capital remboursé) sur la fiche de l'emprunt. Cette saisie ne joue que sur les <strong>frais d'emprunt étalés</strong> : le solde qui restait à déduire devient déductible au prorata du capital remboursé par rapport au capital restant dû avant le remboursement (un remboursement intégral rend donc tout le solde déductible l'année même du remboursement). Le reste, s'il y en a, continue d'être étalé sur la durée restante.</p>
    <p>Un remboursement anticipé ne régénère pas le tableau d'amortissement théorique : les échéances restent celles du plan initial, et l'application ne permet pas de les modifier une à une. Pour déduire les intérêts et l'assurance réellement payés, importez le tableau d'amortissement que la banque vous remet après le remboursement (« Importer un justificatif ») : il crée un emprunt qui porte les échéances réelles, à garder à la place de celui-ci.</p>

    <h3>Bien habité avant d'être loué</h3>
    <p>Si vous avez occupé le logement avant de le louer, cochez <strong>« Occupé à titre privé avant la location »</strong> sur la fiche du bien. Les intérêts, l'assurance et les frais d'emprunt de la période privée ne sont alors plus déduits, et l'échéance qui chevauche la mise en location l'est au prorata des jours loués. Sans cette case, toutes les échéances de l'année comptent, ce qui convient à un bien acheté pour être loué.</p>

    <h3>Emprunt dédié</h3>
    <p>Si un emprunt finance <strong>exclusivement</strong> le logement loué (ex : prêt travaux du studio indépendant, distinct du prêt de la résidence principale), cochez <strong>« Emprunt dédié à ce logement »</strong> &mdash; les intérêts et l'assurance sont alors déduits à 100 %, sans quote-part. Un emprunt qui finance l'achat de toute la propriété reste proratisé.</p>

    <h3>Changement d'assurance en cours de prêt (délégation)</h3>
    <p>Si vous avez changé d'assurance emprunteur en cours de prêt (délégation d'assurance), ne modifiez pas l'assurance initiale : elle reste celle de la mise en place de l'emprunt. Depuis la fiche de détail de l'emprunt, le bouton <strong>« Changements d'assurance »</strong> permet d'ajouter chaque nouveau contrat avec sa <strong>date d'effet</strong> &mdash; montant fixe ou taux sur le capital restant dû, comme l'assurance initiale. L'échéancier théorique est recalculé en conséquence : les échéances avant la date d'effet gardent l'ancienne assurance, celles à partir de cette date prennent la nouvelle.</p>
    <p>Cette fonction n'est pas disponible si vous avez importé le tableau d'amortissement réel de votre banque : il porte déjà l'assurance que vous avez effectivement payée.</p>
    <p>La colonne <strong>« Assurance »</strong> de la liste des emprunts affiche toujours celle qui s'applique aujourd'hui : l'assurance initiale, ou le dernier changement entré en vigueur.</p>

    <h3>Tableau d'amortissement</h3>
    <p>Le tableau d'amortissement est calculé automatiquement, et recalculé quand vous modifiez le capital, le taux, la durée, les dates, la mensualité ou l'assurance d'un emprunt. Vous pouvez le consulter en détail par l'action <strong>« Détail »</strong> du menu <strong>⋮</strong>, en bout de ligne de l'emprunt.</p>
    <p>Un tableau importé de votre banque n'est jamais recalculé : il porte les échéances réelles, différé ou période brisée compris.</p>

    <div class="ctx-tip">
        <strong>Astuce :</strong> Les intérêts sont plus élevés en début de prêt, ce qui maximise la déduction fiscale les premières années.
    </div>
</div>

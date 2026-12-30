<div class="ctx-help">
    <h3>Votre tableau de bord</h3>
    <p>Le tableau de bord affiche une vue d'ensemble de votre activité LMNP pour l'année en cours, avec une comparaison N-1.</p>

    <h3>Les indicateurs</h3>
    <ul>
        <li data-icon="&#x1F4B0;"><strong>Recettes</strong> &mdash; Total des recettes de l'année, avant déduction des commissions de plateforme</li>
        <li data-icon="&#x1F4C4;"><strong>Charges</strong> &mdash; Dépenses déductibles après quote-part, commissions de plateforme comprises, avec les intérêts, l'assurance et les frais de vos emprunts</li>
        <li data-icon="&#x1F3E0;"><strong>Amortissements</strong> &mdash; Dotation de l'année, calculée automatiquement. Si une partie est reportée, ou si un report des années précédentes est repris, le montant réellement déduit est indiqué dessous</li>
        <li data-icon="&#x1F4CA;"><strong>Résultat fiscal</strong> &mdash; Recettes - charges - amortissements déduits. C'est le résultat de votre liasse, au centime près&nbsp;: le tableau de bord, le simulateur, la projection et l'assistant de clôture lisent tous le même calcul. Un montant négatif est un déficit</li>
    </ul>

    <h3>Premiers pas</h3>
    <p>Si vous venez de créer votre compte, commencez par :</p>
    <div class="ctx-step"><span class="ctx-step-num">1</span><span class="ctx-step-text">Ajouter votre bien immobilier</span></div>
    <div class="ctx-step"><span class="ctx-step-num">2</span><span class="ctx-step-text">Renseigner vos emprunts</span></div>
    <div class="ctx-step"><span class="ctx-step-num">3</span><span class="ctx-step-text">Saisir vos premières recettes et charges</span></div>

    <h3>Recettes Airbnb importées sans leur commission</h3>
    <p>Si des recettes ont été importées depuis l'historique des transactions Airbnb avant la version 2.7.1, un encart orange l'indique en haut du tableau de bord, exercice par exercice : leur commission était déduite deux fois. Le bouton <strong>Corriger</strong> ajoute la commission à chaque recette concernée et recalcule les exercices en brouillon. Un exercice clôturé n'est jamais modifié, l'encart explique quoi faire. Le détail est dans l'aide de l'écran <strong>Import Airbnb</strong>.</p>

    <div class="ctx-tip">
        <strong>Astuce :</strong> Cliquez sur chaque indicateur pour accéder directement à la page correspondante.
    </div>

    @if (auth()->user()?->is_demo && ! auth()->user()?->demo_promoted_at)
        @php($demoProlonge = filled(auth()->user()?->demo_extended_at))
        <h3>Votre bac à sable de démonstration</h3>
        <p>Vous n'êtes pas sur un compte ordinaire&nbsp;: vous explorez un <strong>bac à sable</strong>, rempli de données fictives, qui n'appartient qu'à vous et que personne d'autre ne voit. Il est <strong>effacé automatiquement</strong> au bout de {{ $demoProlonge ? \App\Support\Fr::accorde((int) config('demo.extended_ttl_days'), 'jour') : config('demo.ttl_hours').' h' }}.</p>

        <h3>Ce que le compte à rebours vous dit</h3>
        <ul>
            <li data-icon="&#x23F1;&#xFE0F;"><strong>La pastille en bas à droite</strong>, au-dessus du bouton d'aide &mdash; le temps qu'il reste, en continu</li>
            <li data-icon="&#x1F4AC;"><strong>Un bandeau</strong> &mdash; un rappel discret, qui ne bloque rien</li>
            <li data-icon="&#x26A0;&#xFE0F;"><strong>Une fenêtre</strong> &mdash; aux paliers qui comptent vraiment</li>
        </ul>
        <p>Les paliers se comptent en heures <strong>restantes</strong>, jamais écoulées&nbsp;: «&nbsp;il reste 6&nbsp;h&nbsp;» veut dire la même chose sur un bac à sable de {{ config('demo.ttl_hours') }}&nbsp;h que sur un bac à sable prolongé.</p>

        <h3>Garder votre travail</h3>
        <p>Deux sorties, proposées quand le temps se réduit&nbsp;:</p>
        <div class="ctx-step"><span class="ctx-step-num">1</span><span class="ctx-step-text"><strong>Prolonger</strong> &mdash; laissez une adresse e-mail et cochez le consentement&nbsp;: le bac à sable vit {{ \App\Support\Fr::accorde((int) config('demo.extended_ttl_days'), 'jour') }} de plus. Gratuit, sans carte bancaire, et <strong>une seule fois</strong>.</span></div>
        @if (filled(config('demo.links.pro')))
            <div class="ctx-step"><span class="ctx-step-num">2</span><span class="ctx-step-text"><strong>Garder mes données</strong> &mdash; votre dossier devient un vrai compte, repris tel quel. Rien à ressaisir, rien à réimporter.</span></div>
        @endif
        <p>Choisir <strong>Continuer la démonstration</strong> ne fait que repousser la question&nbsp;: le compte à rebours continue de tourner.</p>

        @if (\App\Support\DemoUpsell::pricingUrl() !== '')
            <h3>La carte «&nbsp;Voir les tarifs&nbsp;»</h3>
            <p>Quand votre essai aboutit &mdash; une <strong>liasse 2031 générée</strong>, un <strong>exercice clôturé</strong>, une <strong>déclaration préparée</strong> ou un <strong>FEC exporté</strong>, ou à défaut après quelques actions &mdash; une carte apparaît en bas de l'écran pour vous présenter l'offre en ligne. Elle ne s'affiche <strong>qu'une fois</strong> par bac à sable et ne bloque rien&nbsp;: <strong>Continuer la démonstration</strong> la referme, et la page des tarifs s'ouvre dans un nouvel onglet, sans quitter votre bac à sable.</p>
        @endif

        @if (filled(config('demo.links.lead')))
            <p>Le formulaire de prolongation propose une <strong>seconde case, facultative</strong>&nbsp;: recevoir les rappels d'échéances fiscales. Elle est <em>indépendante</em> du consentement au-dessus, qui ne sert qu'à vous renvoyer votre lien de reprise. La laisser décochée ne change rien à votre prolongation, et la cocher ne vous inscrit pas encore&nbsp;: vous recevez d'abord un e-mail de confirmation, et <strong>rien ne part tant que vous ne l'avez pas cliqué</strong>.</p>
        @endif

        <div class="ctx-warning">
            <strong>Vous risquez de vous croire effacé alors que tout est là.</strong> Votre session ne dure que {{ config('session.lifetime') }}&nbsp;minutes, alors que le bac à sable, lui, vit {{ $demoProlonge ? \App\Support\Fr::accorde((int) config('demo.extended_ttl_days'), 'jour') : config('demo.ttl_hours').' h' }}. Revenez trois heures plus tard&nbsp;: vous serez déconnecté devant un dossier parfaitement vivant, sans moyen d'y rentrer. C'est le <strong>lien de reprise</strong>, envoyé quand vous prolongez, qui vous y ramène depuis n'importe quel appareil.
        </div>

        <div class="ctx-tip">
            <strong>Ce lien est une clé.</strong> Il vous reconnecte <em>sans mot de passe</em>&nbsp;: qui l'a en main entre dans votre bac à sable. Il arrive par e-mail, donc il traîne dans une boîte &mdash; ne le transférez à personne.
        </div>
    @endif

    @if (auth()->user()?->demo_promoted_at)
        <h3>Le sort des données d'exemple</h3>
        <p>Votre dossier est conservé&nbsp;: tout ce que vous aviez pendant l'essai est là. Reste à décider ce que deviennent les <strong>données d'exemple</strong> qui vous ont servi à découvrir le logiciel.</p>

        <ul>
            <li data-icon="&#x2705;"><strong>Ne garder que mes saisies</strong> &mdash; le bien d'exemple et ses exercices disparaissent, vos propres saisies restent, et <strong>les totaux sont recalculés</strong>. C'est l'option conseillée.</li>
            <li data-icon="&#x1F4E6;"><strong>Tout garder</strong> &mdash; le bien d'exemple reste à côté du vôtre. Vous pourrez le supprimer plus tard depuis la liste des biens.</li>
            <li data-icon="&#x1F5D1;&#xFE0F;"><strong>Repartir de zéro</strong> &mdash; le compte est vidé entièrement, <strong>y compris ce que vous avez saisi pendant l'essai</strong>.</li>
        </ul>

        <div class="ctx-warning">
            <strong>Ce choix ne se fait qu'une fois et rien n'est récupérable ensuite.</strong> Ce n'est pas un masquage&nbsp;: c'est une suppression en base, sans corbeille et sans annulation. Dans le doute, prenez «&nbsp;Tout garder&nbsp;»&nbsp;: c'est la seule option qui ne détruit rien, et vous pourrez toujours faire le ménage ensuite.
        </div>

        <div class="ctx-tip">
            <strong>Pourquoi les totaux se recalculent.</strong> Vos exercices fiscaux portent des montants <em>figés en base</em>, pas recalculés à l'affichage. Supprimer le bien d'exemple sans les reprendre laisserait vos exercices avec ses recettes et ses charges dedans &mdash; des chiffres faux, présentés comme justes. L'application s'en charge pour vous.
        </div>
    @endif
</div>

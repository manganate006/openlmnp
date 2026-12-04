<div class="ctx-help">
    <h3>Mon profil</h3>
    <p>Cette page regroupe vos informations de compte, votre mot de passe, le mode de navigation (simple, guid&eacute; ou avanc&eacute;) et les options d'intelligence artificielle.</p>

    <h3>Double authentification</h3>
    <p>Sous votre mot de passe, la rubrique <strong>« Application d'authentification »</strong> active une double authentification <strong>facultative</strong> : en plus de votre mot de passe, la connexion demande un code à 6 chiffres renouvelé toutes les 30 secondes par une application dédiée sur votre téléphone (Google Authenticator, Aegis, 1Password, Bitwarden...).</p>
    <ul>
        <li data-icon="&#x1F4F1;"><strong>Activation</strong> — Un lien affiche un QR code (et le code en toutes lettres, si vous ne pouvez pas le scanner) à ajouter dans votre application. Saisissez ensuite le code qu'elle affiche pour confirmer : l'application et le compte sont alors synchronisés.</li>
        <li data-icon="&#x1F4C4;"><strong>Codes de récupération</strong> — Dix codes à usage unique s'affichent à l'activation : copiez-les ou téléchargez-les et gardez-les en lieu sûr (gestionnaire de mots de passe, imprimé). Ils permettent de vous connecter si vous perdez l'accès à votre application — chacun ne fonctionne qu'une fois.</li>
        <li data-icon="&#x1F512;"><strong>Désactivation</strong> — Le lien « Désactiver », à la place du précédent une fois activée, redemande un code de votre application ou un code de récupération avant de couper la double authentification.</li>
        <li data-icon="&#x1F6AB;"><strong>Absente pour un compte de démonstration ou un dossier lié</strong> — un bac à sable qui se purge de lui-même n'a rien à protéger, et un dossier lié ne se connecte jamais par mot de passe (vous y accédez uniquement par bascule depuis votre compte principal).</li>
    </ul>
    <div class="ctx-tip">
        Si vous perdez à la fois votre application et vos codes de récupération, seul un accès direct au serveur (auto-hébergement) ou un contact avec l'exploitant du service (cloud) permet de rouvrir le compte : conservez les codes de récupération avant de les en avoir besoin.
    </div>

    <h3>V&eacute;rifier mon SIREN</h3>
    <p>Le champ <strong>SIREN</strong> accepte 9 chiffres, espaces tolér&eacute;s &agrave; la saisie (ils sont retir&eacute;s &agrave; l'enregistrement). Une cl&eacute; de contr&ocirc;le (Luhn) est v&eacute;rifi&eacute;e automatiquement&nbsp;: un num&eacute;ro mal recopi&eacute; est refus&eacute; avant m&ecirc;me d'&ecirc;tre enregistr&eacute;.</p>
    <p>Le bouton <strong>&laquo;&nbsp;V&eacute;rifier dans Sirene&nbsp;&raquo;</strong>, &agrave; c&ocirc;t&eacute; du champ, interroge l'API Recherche d'entreprises (DINUM, donn&eacute;es Insee) &mdash; uniquement &agrave; ce clic, jamais &agrave; l'ouverture de la page. Il affiche si l'entreprise est active ou cess&eacute;e, sa date de cr&eacute;ation, son code APE et ce qu'il signifie pour un loueur en meubl&eacute;.</p>
    <p><strong>Deux codes APE sont normaux pour un loueur en meubl&eacute;, pas un seul</strong>&nbsp;: 68.20A (location de logements) pour le meubl&eacute; longue dur&eacute;e, 55.20Z (h&eacute;bergement touristique et autre h&eacute;bergement de courte dur&eacute;e) pour la location saisonni&egrave;re type Airbnb. Un autre code, ou une entreprise cess&eacute;e, ne sont pas signal&eacute;s comme une erreur mais comme une situation qui &laquo;&nbsp;m&eacute;rite une v&eacute;rification&nbsp;&raquo;. Rien n'est enregistr&eacute; au-del&agrave; du SIREN d&eacute;j&agrave; pr&eacute;sent dans votre profil.</p>
    <p>La v&eacute;rification indique aussi la <strong>forme juridique</strong> (par exemple &laquo;&nbsp;Entrepreneur individuel&nbsp;&raquo; ou &laquo;&nbsp;Indivision entre personnes physiques&nbsp;&raquo;). Elle vous pr&eacute;vient dans deux cas&nbsp;: un dossier d&eacute;clar&eacute; en indivision qui porte le SIREN personnel d'un indivisaire (la liasse doit porter celui de l'indivision), ou un SIREN d'indivision alors que la rubrique &laquo;&nbsp;Indivision&nbsp;&raquo; n'est pas activ&eacute;e.</p>

    <h3>Un dossier en indivision</h3>
    <p>Si votre bien est détenu à plusieurs sans société (achat à deux, succession), l'indivision dépose <strong>une seule liasse à son nom</strong>, puis chaque indivisaire déclare sa quote-part du résultat. Dans la rubrique <strong>« Indivision »</strong>, activez l'interrupteur et indiquez chaque indivisaire avec sa quote-part en pourcentage (deux décimales au plus, par exemple 33,33). Un total s'affiche en direct pendant la saisie (« Total : 100 % » ou « il manque X % ») ; les quotes-parts doivent totaliser 100 % pour enregistrer. La fiche de chaque indivisaire se replie et porte un badge qui dit ce qui manque pour la 2031 bis.</p>
    <ul>
        <li data-icon="&#x1F4C4;"><strong>La liasse s'enrichit de l'annexe 2031 bis</strong> (cadre E), qui répartit le bénéfice ou le déficit entre indivisaires. L'écran Télédéclaration et le PDF donnent aussi le montant que chacun reporte sur sa propre 2042-C-PRO.</li>
        <li data-icon="&#x1F4B6;"><strong>Saisissez tout pour son montant total</strong>&nbsp;: prix du bien, emprunts, charges, recettes. La quote-part ne s'applique qu'au résultat final. Saisir 50 % des charges reviendrait à appliquer la clé deux fois.</li>
        <li data-icon="&#x1F4C1;"><strong>Un compte, un dossier</strong>&nbsp;: les biens que vous louez seul relèvent d'un autre compte, avec leur propre liasse. Ne les mélangez pas à ceux de l'indivision.</li>
        <li data-icon="&#x2696;&#xFE0F;"><strong>Micro-BIC ou réel</strong>&nbsp;: le logiciel applique les mêmes règles qu'à un dossier individuel, le plafond se comptant sur la totalité des recettes de l'indivision. Une indivision gérée en commun peut, en droit, former une société de fait exclue du micro-BIC (Conseil d'État, 14/11/2025, n° 495516)&nbsp;: faites valider votre situation par un expert-comptable avant de l'appliquer.</li>
    </ul>
    <p>Le nom, l'adresse et la date et le lieu de naissance de chaque indivisaire sont demandés sur la 2031 bis. Le numéro fiscal (13 chiffres) y est facultatif. Désactiver l'interrupteur efface la liste des indivisaires.</p>

    <h3>Frais d'emprunt</h3>
    <p>Par défaut, les frais de dossier, de courtage ou la part non restituable d'une caution sont déduits <strong>en une fois</strong> l'année de leur paiement. La rubrique <strong>« Frais d'emprunt »</strong> permet d'opter pour un <strong>étalement linéaire</strong> sur la durée de chaque prêt (art. 39-1-1° quater du CGI). L'option s'applique aux frais payés à partir de l'année choisie, sur <strong>tous vos emprunts</strong> ; elle est <strong>irrévocable pendant deux ans</strong> une fois exercée (première inscription de frais en charges à répartir).</p>

    <h3>Supprimer mon compte</h3>
    <p>Dans Mon profil, le bouton <strong>« Supprimer mon compte »</strong> efface définitivement et irréversiblement vos biens, exercices fiscaux, recettes, charges, amortissements, travaux, mobilier, emprunts, justificatifs (y compris ceux du coffre-fort) et jetons MCP. La confirmation demande votre mot de passe actuel et la ressaisie de votre adresse e-mail.</p>
    <ul>
        <li data-icon="&#x1F4C1;"><strong>Dossiers d'indivision partagés</strong> : un dossier dont vous êtes l'unique membre actif est supprimé avec vous, ses propres données comprises. Un dossier qui compte un autre membre reste accessible à celui-ci ; vous en êtes seulement retiré. Son historique garde la trace des actions (invitation, arrivée, départ) et de leur date, mais plus votre adresse e-mail ni votre nom, et vos invitations à ce dossier sont effacées.</li>
        <li data-icon="&#x2601;&#xFE0F;"><strong>Sur le cloud OpenLMNP</strong>, la suppression est refusée tant qu'un abonnement payant pourrait être actif (l'application elle-même n'a aucun moyen de le savoir) : résiliez-le d'abord depuis votre espace d'abonnement, puis revenez supprimer votre compte. Un compte membre d'indivision, qui n'a jamais d'abonnement propre, n'est pas concerné par ce refus.</li>
        <li data-icon="&#x1F6AB;"><strong>Le bouton n'apparaît pas</strong> pour un compte de démonstration (le bac à sable se purge de lui-même) ni pour un dossier lié : ce dernier n'a pas de suppression qui lui soit propre, c'est celle du compte principal qui le gère qui décide de son sort.</li>
    </ul>
    <div class="ctx-warning">
        <strong>Important :</strong> cette suppression est définitive. Sans sauvegarde de votre côté (export FEC, liasse PDF, justificatifs téléchargés), les données ne sont pas récupérables.
    </div>

    <h3>L'assistant OpenLMNP</h3>
    <p>L'assistant r&eacute;pond &agrave; vos questions sur <strong>l'utilisation du logiciel</strong> : o&ugrave; saisir une facture, comment cl&ocirc;turer un exercice, ce que contient le FEC, comment importer un CSV Airbnb. Il s'ouvre depuis le bouton d'aide, en bas &agrave; droite, dans l'onglet <strong>Assistant</strong>.</p>
    <ul>
        <li data-icon="&#x1F4AC;"><strong>Ce qu'il fait</strong> &mdash; Navigation et saisie, fonctionnement des calculs tels que document&eacute;s, blocages d'un parcours, import et int&eacute;grations, param&egrave;tres du compte.</li>
        <li data-icon="&#x1F6AB;"><strong>Ce qu'il refuse</strong> &mdash; Le conseil fiscal ou juridique personnalis&eacute;, l'interpr&eacute;tation de la loi, les sujets sans rapport avec OpenLMNP, et l'ex&eacute;cution d'actions &agrave; votre place.</li>
        <li data-icon="&#x1F4D6;"><strong>Ses sources</strong> &mdash; Uniquement l'aide int&eacute;gr&eacute;e et la documentation embarqu&eacute;e. S'il ne sait pas, il le dit.</li>
    </ul>

    <h3>Autoriser l'assistant &agrave; consulter vos donn&eacute;es</h3>
    <p>Cette option est <strong>d&eacute;sactiv&eacute;e par d&eacute;faut</strong>. Une fois activ&eacute;e depuis Mon profil, l'assistant peut lire vos biens, recettes, charges, emprunts et exercices pour r&eacute;pondre &agrave; des questions situ&eacute;es (&laquo;&nbsp;qu'est-ce qu'il me manque pour cl&ocirc;turer 2025&nbsp;?&nbsp;&raquo;). La lecture est seule autoris&eacute;e : l'assistant ne cr&eacute;e, ne modifie et ne supprime jamais rien.</p>
    <p>Sans cette option, aucune donn&eacute;e de votre comptabilit&eacute; n'est transmise au fournisseur d'IA : seules la question pos&eacute;e et la page en cours partent avec la demande.</p>

    <h3>Clé d'API et limites</h3>
    <ul>
        <li data-icon="&#x1F511;"><strong>Auto-h&eacute;bergement</strong> &mdash; Dans Mon profil, le bouton <strong>&laquo;&nbsp;Se connecter avec OpenRouter&nbsp;&raquo;</strong> vous redirige vers votre compte et rapporte une cl&eacute; qui vous appartient, sans rien copier-coller (il propose l'inscription si vous n'avez pas de compte). Vous pouvez aussi saisir une cl&eacute; existante, ou pointer l'instance vers un serveur install&eacute; chez vous. Sans cl&eacute;, l'assistant reste masqu&eacute; et l'aide statique continue de fonctionner.</li>
        <li data-icon="&#x1F4B3;"><strong>Cr&eacute;dit</strong> &mdash; Une cl&eacute; toute neuve n'a g&eacute;n&eacute;ralement aucun cr&eacute;dit&nbsp;: l'assistant r&eacute;pondra qu'il n'y en a plus, avec un lien pour recharger. C'est le compte du fournisseur qui est factur&eacute;, pas OpenLMNP.</li>
        <li data-icon="&#x1F3F3;"><strong>Choix du mod&egrave;le</strong> &mdash; La liste propose les mod&egrave;les retenus pour le fournisseur configur&eacute;, chacun pr&eacute;c&eacute;d&eacute; du drapeau du pays de son <strong>&eacute;diteur</strong>. Attention &agrave; ne pas confondre deux choses&nbsp;: le pays de l'&eacute;diteur du mod&egrave;le, et celui du service qui <strong>achemine</strong> la requ&ecirc;te &mdash; un mod&egrave;le fran&ccedil;ais appel&eacute; via un interm&eacute;diaire am&eacute;ricain transite malgr&eacute; tout par cet interm&eacute;diaire. La ligne &laquo;&nbsp;Fournisseur&nbsp;&raquo; indique le second. Laissez &laquo;&nbsp;Mod&egrave;le de l'instance&nbsp;&raquo; dans le doute.</li>
        <li data-icon="&#x1F4C5;"><strong>Quota</strong> &mdash; Un nombre maximum de questions par jour peut &ecirc;tre d&eacute;fini par l'instance, ainsi qu'un budget de d&eacute;pense quotidien pour l'ensemble des comptes&nbsp;: une fois l'un ou l'autre atteint, l'assistant reprend le lendemain et l'onglet Aide reste disponible.</li>
        <li data-icon="&#x1F5D2;"><strong>Conservation</strong> &mdash; Par d&eacute;faut, le contenu des conversations n'est jamais enregistr&eacute;&nbsp;: seuls des compteurs d'usage (jetons, co&ucirc;t, dur&eacute;e) sont journalis&eacute;s.</li>
        <li data-icon="&#x1F44E;"><strong>Nous signaler une mauvaise r&eacute;ponse</strong> &mdash; Apr&egrave;s un pouce vers le bas, la case <strong>&laquo;&nbsp;Joindre cette conversation&nbsp;&raquo;</strong> (d&eacute;coch&eacute;e par d&eacute;faut) transmet la conversation jusqu'&agrave; la r&eacute;ponse not&eacute;e, aux administrateurs de ce service. Avant l'envoi, les montants, les noms de vos biens, leurs adresses, les noms des voyageurs, vos banques, les libell&eacute;s de vos charges, votre nom et votre e-mail sont remplac&eacute;s par des mentions comme <em>[montant]</em> ou <em>[bien]</em>&nbsp;; les donn&eacute;es lues par l'assistant dans votre compte ne sont jamais jointes. Le lien <strong>&laquo;&nbsp;Voir ce qui sera envoy&eacute;&nbsp;&raquo;</strong> affiche le texte exact. La conversation est supprim&eacute;e au bout de 90 jours.</li>
    </ul>

    <div class="ctx-warning">
        <strong>Important :</strong> L'assistant peut se tromper et ne donne pas de conseil fiscal. Pour arbitrer entre micro-BIC et r&eacute;gime r&eacute;el, utilisez le <strong>simulateur</strong> int&eacute;gr&eacute; ; pour une d&eacute;cision engageante, rapprochez-vous d'un expert-comptable.
    </div>
</div>

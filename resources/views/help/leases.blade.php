<div class="ctx-help">
    <h3>Les baux</h3>
    <p>Pour une location meublée à l'année : saisissez le bail une fois, et OpenLMNP en tire le loyer de chaque mois. Chaque loyer devient une recette à part entière, que vous retrouvez dans <strong>Recettes</strong>.</p>

    <h3>Informations à saisir</h3>
    <ul>
        <li data-icon="&#x1F464;"><strong>Locataire</strong> : son nom, repris sur chaque loyer</li>
        <li data-icon="&#x1F4C5;"><strong>Début du bail</strong> et <strong>Fin du bail</strong> : laissez la fin vide tant que le bail court. Au départ du locataire, renseignez-la avant de saisir le bail suivant : deux baux du même bien ne peuvent pas se chevaucher</li>
        <li data-icon="&#x1F4B6;"><strong>Loyer hors charges</strong> et <strong>Charges</strong> : les montants mensuels prévus au bail</li>
        <li data-icon="&#x1F4C6;"><strong>Jour d'échéance</strong> : chaque loyer est daté de ce jour. Un 29, 30 ou 31 tombe le dernier jour des mois plus courts</li>
    </ul>

    <h3>Générer les loyers</h3>
    <p>Dans la liste, l'action <strong>Générer les loyers</strong> crée les loyers d'une année civile. Son <strong>Aperçu</strong> dit ce qui sera créé avant que rien ne s'écrive. Un exercice déjà clôturé est refusé. La relancer ne crée pas de doublon : un mois qui a déjà son loyer est laissé tel quel, même si vous l'avez modifié depuis.</p>
    <div class="ctx-warning">
        <strong>Les mois d'entrée et de sortie ne sont pas générés.</strong> Leur montant dépend de ce que prévoit le bail (jours réels, base de 30 jours, mois entier dû). L'aperçu les nomme : saisissez-les à la main dans Recettes, en source « Loyer (location longue durée) ».
    </div>

    <h3>Sur la liasse</h3>
    <p>En location meublée, ce que verse le locataire est une recette <strong>charges comprises</strong> : chaque loyer porte le loyer et les charges, et c'est ce montant qui va en ligne <strong>218</strong> du 2033-B. C'est vrai des charges facturées au forfait comme de celles facturées en provisions : aucune des deux ne bénéficie de l'exclusion qui existe pour les locations nues (CGI, art. 29) — en location meublée, la totalité de ce que verse le locataire est une recette imposable. Les dépenses que vous payez réellement (copropriété, eau, électricité) se saisissent dans <strong>Charges</strong>, où elles sont déduites normalement, qu'elles soient ou non remboursées par le locataire. La part de charges reste notée sur chaque loyer, pour l'affichage seulement.</p>
    <p>Le mode de charges, au forfait ou en provisions, ne change rien au calcul. En provisions, la régularisation annuelle sur les dépenses réelles se saisit à part : un complément facturé au locataire est une recette supplémentaire de l'année où il est appelé, jamais une correction rétroactive de l'année du loyer concerné.</p>

    <h3>Dépôt de garantie</h3>
    <p>Le dépôt de garantie versé par le locataire à l'entrée n'est <strong>pas une recette</strong> : ne le saisissez pas dans Recettes. Il ne le devient que l'année où vous le conservez définitivement — en tout ou partie — pour couvrir un loyer impayé ou des dégradations constatées à son départ. C'est seulement la part retenue, cette année-là, qui se saisit comme une recette.</p>

    <h3>Encaissement</h3>
    <p>Un loyer compte à la date de son échéance. Le jour où l'argent arrive se note sur la recette, dans <strong>Encaissé le</strong> : pour mémoire, aucun calcul ne le lit.</p>

    <h3>Révision du loyer (IRL)</h3>
    <p>Un bandeau d'alerte signale, un mois avant comme un mois après la date anniversaire du bail, qu'une révision du loyer selon l'indice de référence des loyers (IRL) peut être demandée. OpenLMNP ne relève ni ne calcule l'indice : c'est un simple rappel, à vous de consulter l'indice applicable (INSEE) et de mettre à jour le <strong>Loyer hors charges</strong> du bail si vous révisez.</p>

    <div class="ctx-tip">
        <strong>Astuce :</strong> le bail signé, l'état des lieux et l'attestation d'assurance du locataire se joignent au bail lui-même, dans ses <strong>Pièces justificatives</strong>.
    </div>
</div>

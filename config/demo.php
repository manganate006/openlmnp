<?php

return [
    'enabled' => env('DEMO_MODE', false),
    'ttl_hours' => (int) env('DEMO_TTL_HOURS', 24),
    'max_accounts' => (int) env('DEMO_MAX_ACCOUNTS', 200),

    // Compte de démonstration fixe (seedé par DemoSeeder, is_demo=false → jamais purgé).
    'email' => env('DEMO_EMAIL', 'demo@openlmnp.fr'),

    /*
    |---------------------------------------------------------------------------
    | Relances avant effacement
    |---------------------------------------------------------------------------
    |
    | Les paliers s'expriment en heures RESTANTES, jamais écoulées. C'est ce qui
    | supprime tout cas particulier entre un sandbox de 24 h et un sandbox prolongé
    | à 7 jours, et ce qui rend la liste insensible à un changement de `ttl_hours` :
    |
    |   - sandbox de 24 h    → seuls 18/12/6/1 peuvent se déclencher (il ne lui reste
    |                          jamais 96 h ni 24 h), soit 6 h, 12 h, 18 h et 23 h
    |                          après l'ouverture ;
    |   - sandbox de 7 jours → 96 et 24 s'ajoutent devant, sans une ligne de code
    |                          supplémentaire.
    |
    | Format : "<heures>:<forme>", séparés par des virgules. Deux formes seulement,
    | `banner` et `modal` ; toute autre valeur est ignorée (voir DemoExpiry::thresholds()).
    */
    'reminders' => env('DEMO_REMINDERS', '96:banner,24:modal,23:banner,18:banner,12:banner,6:modal,1:modal'),

    /*
    | Espacement minimal entre deux relances, en heures. Il existe parce que la liste
    | ci-dessus sert DEUX durées de vie : sur un sandbox prolongé à 7 jours, « il reste
    | 24 h » (la modale de l'offre) et « il reste 23 h » (le premier rappel d'un sandbox
    | de 24 h) tomberaient à une heure d'intervalle. Servir un palier rend donc caducs
    | tous ceux situés dans cette fenêtre en dessous de lui.
    */
    'min_gap_hours' => (int) env('DEMO_REMINDER_MIN_GAP_HOURS', 2),

    // Durée de la prolongation accordée contre une adresse e-mail.
    'extended_ttl_days' => (int) env('DEMO_EXTENDED_TTL_DAYS', 7),

    /*
    | Cible commerciale de « Garder mes données ». VIDE PAR DÉFAUT, et c'est le
    | cœur du partage public/privé : ce dépôt ne porte ni tarif ni argumentaire.
    | Renseignée, elle est chargée dans une iframe au sein de la modale ; vide,
    | l'offre n'existe tout simplement pas et seule la prolongation est proposée.
    | Même patron que `feedback.links.pro`.
    */
    'links' => [
        'pro' => env('DEMO_URL_PRO', ''),

        /*
         * Point d'entrée qui enregistre une demande de rappels fiscaux, appelé quand le
         * visiteur coche la case facultative en prolongeant son bac à sable.
         *
         * ⚠️ Vide par défaut, et c'est le point important : sans elle la case ne s'affiche
         * pas et rien ne sort de l'instance. Une installation auto-hébergée n'a personne à
         * qui transmettre, et ne doit surtout pas transmettre à nous.
         *
         * ⚠️ Transmet une INTENTION, pas un consentement : le destinataire renvoie sa
         * propre demande de confirmation (double opt-in), qui seule fait foi.
         */
        'lead' => env('DEMO_LEAD_URL', ''),

        /*
         * Page des tarifs, proposée au bac à sable à un moment clé (liasse générée,
         * exercice clos, déclaration préparée, ou après quelques actions) par
         * App\Livewire\DemoUpsellPrompt.
         *
         * ⚠️ Vide par défaut, comme `pro` : ce dépôt ne porte ni tarif ni argumentaire, et
         * une instance auto-hébergée ne sollicite personne. Vide, elle retombe sur
         * `feedback.links.pro` (la même page, déjà renseignée par l'exploitant du cloud
         * pour l'invitation à donner son avis) ; les deux vides, la proposition n'existe pas.
         * Pointer la page des TARIFS, jamais le paiement direct : sauter la page des tarifs
         * sauterait aussi l'étape `begin_checkout` qu'on cherche à faire progresser.
         */
        'pricing' => env('DEMO_URL_PRICING', ''),
    ],

    /*
    |---------------------------------------------------------------------------
    | Proposition d'abonnement au moment clé
    |---------------------------------------------------------------------------
    |
    | `triggers` : événements analytics (ceux que les écrans émettent déjà par
    | `dispatch('analytics', …)`) qui ouvrent la proposition d'eux-mêmes, parce qu'ils
    | marquent l'aboutissement du travail. `min_actions` : à défaut, nombre d'actions
    | produit (liste `feedback.actions`) au-delà duquel elle s'ouvre quand même ; 0 la
    | réserve aux seuls moments clés. Une seule fois par bac à sable.
    */
    'upsell' => [
        'triggers' => env('DEMO_UPSELL_TRIGGERS', 'cerfa_generated,fiscal_year_closed,teledeclaration_generated,fec_exported'),
        'min_actions' => (int) env('DEMO_UPSELL_MIN_ACTIONS', 3),
    ],

    /*
    | Délai au-delà duquel on considère que l'iframe ne s'affichera pas (refus
    | d'encadrement côté serveur : `X-Frame-Options`, `frame-ancestors`). Un cadre
    | refusé ne lève AUCUNE erreur exploitable en JavaScript — il reste simplement
    | vide. Sans ce délai, une régression d'infra deviendrait un écran muet.
    */
    'iframe_timeout_ms' => (int) env('DEMO_IFRAME_TIMEOUT_MS', 4000),
];

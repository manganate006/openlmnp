{{--
    Règles d'affichage mobile COMMUNES au panel (OP #1251 à #1256, décembre 2026).

    Les vues du panel portent leur propre `<style>` scopé (pas de Tailwind dans le panel,
    cf. PanelStylesheetTest). Ce fichier ne recense que ce qui vaut pour TOUTES les vues,
    pour ne pas le recopier dix-neuf fois :

    - `.olmnp-scroll-x` : conteneur de défilement horizontal d'un tableau. Un `<table>`
      du panel doit toujours avoir pour parent direct un conteneur qui défile
      (`overflow-x: auto`) — sinon, sur un téléphone, il déborde de la page ou, pire,
      est rogné par un parent en `overflow: hidden` (donnée invisible ET inatteignable).
      Verrouillé par `MobileLayoutTest`.
    - `.olmnp-chart` : conteneur d'un graphique Chart.js. Chart.js en `responsive: true`
      + `maintainAspectRatio: false` prend la taille de son PARENT : le parent doit donc
      être `position: relative` et avoir une hauteur, sinon le canvas grandit sans fin ou
      s'écrase à 0. La hauteur est réduite sous 640 px. Une vue choisit les siennes en
      surchargeant `--olmnp-chart-h` / `--olmnp-chart-h-mobile` dans l'attribut `style`.
    - iOS Safari zoome la page dès qu'un champ de moins de 16 px reçoit le focus. Filament
      règle ce cas pour ses propres champs (`@supports (-webkit-touch-callout: none)`) ;
      la même règle est étendue ici aux champs écrits à la main dans les vues
      (sélecteurs d'année, filtres du simulateur, de l'emprunt…). Le bureau n'est pas
      concerné : `-webkit-touch-callout` n'existe que sur iOS.
--}}
<style>
    .olmnp-scroll-x { overflow-x: auto; -webkit-overflow-scrolling: touch; max-width: 100%; }
    .olmnp-chart { --olmnp-chart-h: 300px; --olmnp-chart-h-mobile: 240px; position: relative; width: 100%; height: var(--olmnp-chart-h); }
    .olmnp-chart canvas { max-width: 100%; }
    @media (max-width: 639px) {
        .olmnp-chart { height: var(--olmnp-chart-h-mobile); }
    }
    @supports (-webkit-touch-callout: none) {
        .fi-main input:not([type=checkbox]):not([type=radio]):not([type=range]),
        .fi-main select,
        .fi-main textarea { font-size: max(16px, 1em); }
    }
</style>

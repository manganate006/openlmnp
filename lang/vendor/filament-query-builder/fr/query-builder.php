<?php

// Clés que Filament 5.7 ne traduit pas en français : avec APP_FALLBACK_LOCALE=fr, elles
// s'affichaient en clé brute (« filament-tables::table.result_count » sous la liste des
// exercices, recette de la bêta v3, 29/12/2026). Garde-fou : FilamentFrenchTranslationsTest.

return [
    'form' => [
        'or_groups' => [
            'group' => [
                'label' => 'Groupe',
            ],
        ],
    ],
    'max_rules_reached_tooltip' => 'Vous avez atteint le maximum de :count règles.',
    'operators' => [
        'date' => [
            'unit_labels' => [
                'second' => 'Secondes',
                'minute' => 'Minutes',
                'hour' => 'Heures',
                'day' => 'Jours',
                'week' => 'Semaines',
                'month' => 'Mois',
                'quarter' => 'Trimestres',
                'year' => 'Années',
            ],
            'presets' => [
                'past_decade' => 'Dix dernières années',
                'past_5_years' => 'Cinq dernières années',
                'past_2_years' => 'Deux dernières années',
                'past_year' => 'Année passée',
                'past_6_months' => 'Six derniers mois',
                'past_quarter' => 'Trimestre passé',
                'past_month' => 'Mois passé',
                'past_2_weeks' => 'Deux dernières semaines',
                'past_week' => 'Semaine passée',
                'past_hour' => 'Heure passée',
                'past_minute' => 'Minute passée',
                'this_decade' => 'Cette décennie',
                'this_year' => 'Cette année',
                'this_quarter' => 'Ce trimestre',
                'this_month' => 'Ce mois-ci',
                'today' => 'Aujourd\'hui',
                'this_hour' => 'Cette heure',
                'this_minute' => 'Cette minute',
                'next_minute' => 'Minute suivante',
                'next_hour' => 'Heure suivante',
                'next_week' => 'Semaine prochaine',
                'next_2_weeks' => 'Deux prochaines semaines',
                'next_month' => 'Mois prochain',
                'next_quarter' => 'Trimestre prochain',
                'next_6_months' => 'Six prochains mois',
                'next_year' => 'Année prochaine',
                'next_2_years' => 'Deux prochaines années',
                'next_5_years' => 'Cinq prochaines années',
                'next_decade' => 'Décennie prochaine',
                'custom' => 'Personnalisé',
            ],
            'form' => [
                'mode' => [
                    'label' => 'Type de date',
                    'options' => [
                        'absolute' => 'Date précise',
                        'relative' => 'Période glissante',
                    ],
                ],
                'preset' => [
                    'label' => 'Période',
                ],
                'relative_value' => [
                    'label' => 'Combien',
                ],
                'relative_unit' => [
                    'label' => 'Unité de temps',
                ],
                'tense' => [
                    'label' => 'Sens',
                    'options' => [
                        'past' => 'Passé',
                        'future' => 'À venir',
                    ],
                ],
            ],
        ],
    ],
];

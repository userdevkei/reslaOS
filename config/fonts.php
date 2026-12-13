<?php

/*
 | Interface fonts (Settings → Preferences). Files are self-hosted in public/fonts/{key}/{key}-{weight}.woff2
 | (Latin subset, SIL Open Font Licence, from Fontsource) — no calls to Google or any CDN.
 */
return [

    'families' => [
        'inter'         => ['label' => 'Inter (default)',  'family' => 'Inter',          'weights' => [400, 500, 600, 700]],
        'roboto'        => ['label' => 'Roboto',           'family' => 'Roboto',         'weights' => [400, 500, 600, 700]],
        'open-sans'     => ['label' => 'Open Sans',        'family' => 'Open Sans',      'weights' => [400, 500, 600, 700]],
        'lato'          => ['label' => 'Lato',             'family' => 'Lato',           'weights' => [400, 700]],
        'poppins'       => ['label' => 'Poppins',          'family' => 'Poppins',        'weights' => [400, 500, 600, 700]],
        'nunito-sans'   => ['label' => 'Nunito Sans',      'family' => 'Nunito Sans',    'weights' => [400, 500, 600, 700]],
        'source-sans-3' => ['label' => 'Source Sans 3',    'family' => 'Source Sans 3',  'weights' => [400, 500, 600, 700]],
        'ibm-plex-sans' => ['label' => 'IBM Plex Sans',    'family' => 'IBM Plex Sans',  'weights' => [400, 500, 600, 700]],
        'work-sans'     => ['label' => 'Work Sans',        'family' => 'Work Sans',      'weights' => [400, 500, 600, 700]],
        'manrope'       => ['label' => 'Manrope',          'family' => 'Manrope',        'weights' => [400, 500, 600, 700]],
        'dm-sans'       => ['label' => 'DM Sans',          'family' => 'DM Sans',        'weights' => [400, 500, 600, 700]],
        'noto-sans'     => ['label' => 'Noto Sans',        'family' => 'Noto Sans',      'weights' => [400, 500, 600, 700]],
        'system'        => ['label' => 'Device default (no download)', 'family' => null, 'weights' => []],
    ],

    'fallback' => 'system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif',

    // Text size: scales the whole interface (everything sized in rem), body text in brackets.
    'sizes' => [
        'small'  => ['label' => 'Small (13px)',       'root' => 87.5],
        'compact'=> ['label' => 'Compact (14px)',     'root' => 93.75],
        'normal' => ['label' => 'Normal (15px)',      'root' => 100],
        'large'  => ['label' => 'Large (16px)',       'root' => 106.25],
        'xlarge' => ['label' => 'Extra large (17px)', 'root' => 112.5],
    ],

];

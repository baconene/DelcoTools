<?php

return [
    'modules' => [
        'health-checks' => [
            'title' => 'Health checks',
            'description' => 'Review the health of your Oracle CCS environments.',
            'empty' => 'No health checks yet',
            'detail' => 'Environment health summaries and check results will appear here once reporting is configured.',
        ],
        'reports' => [
            'title' => 'Reports',
            'description' => 'Your central library for environment reports.',
            'empty' => 'No reports available',
            'detail' => 'Published health check reports will be collected here for your team to review.',
        ],
        'comparisons' => [
            'title' => 'Comparisons',
            'description' => 'Explore differences across environments and reporting periods.',
            'empty' => 'No comparisons yet',
            'detail' => 'Comparison tools will be added here as report formats and comparison rules are defined.',
        ],
        'environments' => [
            'title' => 'Environments',
            'description' => 'A home for your Oracle CCS environment inventory.',
            'empty' => 'No environments configured',
            'detail' => 'Your environments will appear here when their reporting sources are connected.',
        ],
    ],

    /*
     * Optional notes for files in public/presentations, keyed by file name. Files without an entry still
     * appear in the library, using their <title> and <meta name="description">.
     */
    'presentations' => [
        'adw-293-lpc-holiday-race.html' => [
            'title' => 'ADW-293: LPC holiday race',
            'ticket' => 'ADW-293',
            'summary' => 'Animated timeline of how the Friday-only LATEFEE schedule and daily billing combined over Thanksgiving 2026 to cancel 9,556 Z4 late payment charges, with a normal week and the proposed fix.',
        ],
        'adw-293-lpc-date-update.html' => [
            'title' => 'ADW-293: LPC date bulk update (CMLPCDT)',
            'ticket' => 'ADW-293',
            'summary' => 'Run book for batch CMLPCDT: moves pending late payment charge dates in bulk so the Friday LATEPYMT run charges bills a holiday pushed past it. Parameters, Report and Update log lines, run steps, verification queries, rollback and source.',
        ],
        'adw-302-lpc-waiver-impact.html' => [
            'title' => 'ADW-302: waive LPC on bills due 2026-12-15, impact',
            'ticket' => 'ADW-302',
            'summary' => 'Production check of waiving the late payment charges on Z3 bills due 2026-12-15: the 12-18 LATEPYMT run charged 1,861 of them and the 12-23 bill already carries them; CMRMLPCT as configured would cancel 18,763 LPCs back to December 2025; a cancellation limited to the 12-18 charges. Impact report by bill cycle with the forecast after the query change; the rebuilt batch (REPORT, UPDATE, ROLLBACK, one account or one bill) with an interactive logic explorer, the test plan and the batch manual.',
        ],
    ],
];

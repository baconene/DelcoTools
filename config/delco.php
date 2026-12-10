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
];

<?php
// The vulnerabilities database must not be opened when the scan is disabled (see Controllers\Cve\Vulnerability)
if (!\Controllers\Cve\Vulnerability::enabled()) {
    throw new Exception('the vulnerability scan is disabled');
}

$labels = [];
$options = [];
$datasets = [
    [
        'name' => 'All severities',
        'data' => [],
        'color' => '#5473E8'
    ]
];

// Number of vulnerabilities of all severities on the hosts (as on the vulnerabilities page), recorded every day (see Controllers\Cve\Scan\Report)
foreach ((new \Controllers\Cve\Scan\Report())->getHistory($timeStart, $timeEnd) as $record) {
    $labels[] = $record['Timestamp'];
    $datasets[0]['data'][] = $record['Total'];
}

$options['title']['text'] = 'All severities';

unset($record);

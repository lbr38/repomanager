<?php
// The vulnerabilities database must not be opened when the scan is disabled (see Controllers\Cve\Vulnerability)
if (!\Controllers\Cve\Vulnerability::enabled()) {
    throw new Exception('the vulnerability scan is disabled');
}

$labels = [];
$options = [];
$datasets = [
    [
        'name' => 'Critical',
        'data' => [],
        'color' => '#F32F63'
    ]
];

// Number of critical vulnerabilities on the hosts (as on the vulnerabilities page), recorded every day (see Controllers\Cve\Scan\Report)
foreach ((new \Controllers\Cve\Scan\Report())->getHistory($timeStart, $timeEnd) as $record) {
    $labels[] = $record['Timestamp'];
    $datasets[0]['data'][] = $record['Critical'];
}

$options['title']['text'] = 'Critical';

unset($record);

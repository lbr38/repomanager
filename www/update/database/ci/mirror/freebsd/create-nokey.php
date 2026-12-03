<?php
/**
 *  Create freebsd mirror from a copy of the FreeBSD source repository without its fingerprints
 *  The indexes signature cannot be verified: the task must fail before retrieving any package
 */
$this->db->exec("INSERT INTO sources (Definition, Method) SELECT json_set(Definition, '$.name', 'freebsd-nokey', '$.keys', json('[]')), Method FROM sources WHERE json_extract(Definition, '$.type') = 'freebsd' AND json_extract(Definition, '$.name') = 'freebsd'");

$rawParams['action'] = 'create';
$rawParams['domain'] = 'mirror';
$rawParams['package-type'] = 'freebsd';
$rawParams['name'] = 'freebsd-nokey';
$rawParams['source'] = 'freebsd-nokey';
$rawParams['versions'] = ['14'];
$rawParams['repos'] = ['kmods_quarterly_2'];
$rawParams['arch'] = ['amd64'];
$rawParams['gpg-check'] = 'true';
$rawParams['env'] = ['pprd'];
$rawParams['description'] = 'CI - create freebsd mirror without fingerprint';
$rawParams['tags'] = ['ci'];
$rawParams['schedule'] = [
    'scheduled' => 'false',
    'schedule-type' => '',
    'schedule-date' => '',
    'schedule-time' => '',
    'schedule-notify-error' => '',
    'schedule-notify-success' => '',
    'schedule-reminder' => [],
    'schedule-recipient' => ['']
];

try {
    $rawParams = json_encode($rawParams, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    throw new Exception('Error while encoding raw params to JSON: ' . $e->getMessage());
}

$stmt = $this->db->prepare("INSERT INTO tasks (Type, Raw_params, Status) VALUES ('immediate', :rawParams, 'queued');");
$stmt->bindParam(':rawParams', $rawParams);
$stmt->execute();

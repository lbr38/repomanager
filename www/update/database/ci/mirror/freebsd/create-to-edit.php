<?php
/**
 *  Create freebsd mirror again (kernel modules of FreeBSD 14.2, amd64), to edit its repositories (see edit.php)
 *  Migration files are executed once (by file name): create.php has already been executed
 */
$rawParams['action'] = 'create';
$rawParams['domain'] = 'mirror';
$rawParams['package-type'] = 'freebsd';
$rawParams['name'] = 'freebsd';
$rawParams['source'] = 'freebsd';
$rawParams['versions'] = ['14'];
$rawParams['repos'] = ['kmods_quarterly_2'];
$rawParams['arch'] = ['amd64'];
$rawParams['gpg-check'] = 'true';
$rawParams['env'] = ['pprd'];
$rawParams['description'] = 'CI - create freebsd mirror to edit';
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

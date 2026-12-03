<?php
if (empty(__ACTUAL_URI__[2])) {
    die('Error: no host ID specified.');
}

if (!is_numeric(__ACTUAL_URI__[2])) {
    die('Error: invalid host ID.');
}

$id = __ACTUAL_URI__[2];
$myhost = new \Controllers\Host\Host();
$hostPackageController = new \Controllers\Host\Package\Package($id);

// Getting all informations about this host
$hostProperties = $myhost->get($id);
$hostname         = $hostProperties['Hostname'];
$ip               = $hostProperties['Ip'];
$publicIp         = $hostProperties['Public_ip'] ?? '';
$os               = $hostProperties['Os'];
$osVersion        = $hostProperties['Os_version'];
$type             = $hostProperties['Type'];
$kernel           = $hostProperties['Kernel'];
$arch             = $hostProperties['Arch'];
$cpu              = $hostProperties['Cpu'];
$ram              = $hostProperties['Ram'];
$profile          = $hostProperties['Profile'];
$env              = $hostProperties['Env'];
// Agent status: running only if the agent is connected to Repomanager (requests can be sent to the host)
$agentStatus      = \Controllers\Host\AgentStatus::get($hostProperties, \Controllers\Host\AgentStatus::getConnectedHostIds());
$agentVersion     = $hostProperties['Agent_version'];
$rebootRequired   = $hostProperties['Reboot_required'];
$uptime           = $hostProperties['Uptime'];
$description      = $hostProperties['Description'] ?? '';
$tags             = !empty($hostProperties['Tags']) ? explode(',', $hostProperties['Tags']) : [];

try {
    $network = json_decode($hostProperties['Network'], true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    $network = [];
}

// Uptime value is in timestamp format, convert it to a more readable format if it's in seconds
if (is_numeric($uptime)) {
    $boot = new DateTime('@' . $uptime); // @ tells PHP that $uptime is a timestamp value
    $now  = new DateTime('now');
    $interval = $boot->diff($now);
    $uptime = $interval->format('%a days, %h hours, %i minutes');
}

// Last known agent state message
$agentLastSendStatusMsg = 'state on ' . DateTime::createFromFormat('Y-m-d', $hostProperties['Online_status_date'])->format('d-m-Y') . ' at ' . $hostProperties['Online_status_time'];

// Vulnerabilities of the host packages, when the vulnerability scan is enabled (the vulnerabilities database must not be opened otherwise)
$hostScan = null;

if (\Controllers\Cve\Vulnerability::enabled()) {
    $hostScan = (new \Controllers\Cve\Vulnerability())->getHostScan((int) $id);
}

// Check if the host is compliant
$hostComplianceController = new \Controllers\Host\Compliance();
$compliance = $hostComplianceController->get($hostProperties);

unset($myhost, $hostPackageController, $hostProperties, $hostComplianceController);

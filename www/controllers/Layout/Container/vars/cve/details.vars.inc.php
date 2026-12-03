<?php
// The vulnerabilities database must not be opened when the scan is disabled (see Controllers\Cve\Vulnerability)
if (!\Controllers\Cve\Vulnerability::enabled()) {
    throw new Exception('the vulnerability scan is disabled');
}

// Vulnerability Id from the URI (/cve/<id>), e.g. CVE-2024-1234, TEMP-0841856-B18BAF
$vulnerabilityId = rawurldecode((string) (__ACTUAL_URI__[2] ?? ''));
$details = [];

// Details of the vulnerability, empty if no host is affected by it (or if the Id is invalid)
if (preg_match('/^[A-Za-z0-9._:+-]{1,64}$/', $vulnerabilityId)) {
    $details = (new \Controllers\Cve\Vulnerability())->getDetails($vulnerabilityId);
}

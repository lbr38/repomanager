<?php

namespace Controllers\Service\Unit;

use Exception;

class Cve extends \Controllers\Service\Service
{
    /**
     *  Scan the hosts packages for vulnerabilities (if enabled in the settings)
     */
    public function scan() : void
    {
        // When the scan is disabled, its data is deleted
        if (CVE_SCAN_ENABLED != 'true') {
            if (\Controllers\Cve\Scan\Scan::deleteData()) {
                $this->log('Vulnerability scan disabled: the vulnerability database and the scan results have been deleted');
            }

            return;
        }

        // The scan is paused while the management of hosts is disabled (its data is kept)
        if (MANAGE_HOSTS != 'true') {
            return;
        }

        try {
            (new \Controllers\Cve\Scan\Scan(fn (string $message) => $this->log($message)))->run();
        } catch (Exception $e) {
            throw new Exception('Error while scanning the hosts packages for vulnerabilities: ' . $e->getMessage());
        }

        // Vulnerability report (vulnerabilities recorded every day, emailed every day or every week if enabled), only after a complete scan: it reads its results
        try {
            (new \Controllers\Cve\Scan\Report(fn (string $message) => $this->log($message)))->run();
        } catch (Exception $e) {
            throw new Exception('Error while recording the vulnerabilities of the hosts for the vulnerability report: ' . $e->getMessage());
        }
    }
}

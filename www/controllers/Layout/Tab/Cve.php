<?php

namespace Controllers\Layout\Tab;

use Controllers\User\Permission\Host as HostPermission;

class Cve
{
    public static function render()
    {
        // If the vulnerability scan is disabled or user is not allowed to see hosts, redirect to home page
        if (!\Controllers\Cve\Vulnerability::enabled() or !HostPermission::allowed()) {
            header('Location: /');
            exit;
        }

        // Without a vulnerability Id, print the vulnerabilities of all the hosts
        if (empty(__ACTUAL_URI__[2])) {
            header('Location: /cves');
            exit;
        }

        include_once(ROOT . '/views/cve.template.php');
    }
}

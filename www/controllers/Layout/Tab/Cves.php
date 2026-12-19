<?php

namespace Controllers\Layout\Tab;

use Controllers\User\Permission\Host as HostPermission;

class Cves
{
    public static function render()
    {
        // If the vulnerability scan is disabled or user is not allowed to see hosts, redirect to home page
        if (!\Controllers\Cve\Vulnerability::enabled() or !HostPermission::allowed()) {
            header('Location: /');
            exit;
        }

        include_once(ROOT . '/views/cves.template.php');
    }
}

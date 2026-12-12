<?php
use \Controllers\User\Permission\Host as HostPermission;

if (!HostPermission::allowedAction('update-packages')) {
    throw new Exception('You are not allowed to access this panel');
}

$myhostController = new \Controllers\Host\Host();

$hosts = [];

/**
 *  Build the list of hosts with their id and hostname
 */

/**
 *  Case of a single host
 */
if (!empty($item['hostId'])) {
    if ($myhostController->existsId($item['hostId'])) {
        $hostname = $myhostController->getHostnameById($item['hostId']);

        if (empty($hostname)) {
            throw new Exception('Could not retrieve hostname for host Id #' . $hostId);
        }

        $hosts[] = [
            'id' => $item['hostId'],
            'hostname' => $hostname
        ];
    }
}

/**
 *  Case of multiple hosts
 */
if (!empty($item['hostsId'])) {
    foreach ($item['hostsId'] as $hostId) {
        if ($myhostController->existsId($hostId)) {
            $hostname = $myhostController->getHostnameById($hostId);

            if (empty($hostname)) {
                throw new Exception('Could not retrieve hostname for host Id #' . $hostId);
            }

            $hosts[] = [
                'id' => $hostId,
                'hostname' => $hostname
            ];
        }
    }
}

/**
 *  Packages to update, when the panel is opened from the selection of the available packages of a host: the 'Specific packages'
 *  update type is selected and the packages field is prefilled with them
 */
$packages = [];

if (!empty($item['packages']) and is_array($item['packages'])) {
    foreach ($item['packages'] as $package) {
        if (is_string($package) and $package !== '' and !in_array($package, $packages)) {
            $packages[] = $package;
        }
    }
}

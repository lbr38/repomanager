<?php

namespace Controllers\Host;

use Throwable;

class AgentStatus
{
    /**
     *  Return the Ids of the hosts whose agent is connected to the websocket server (requests can be sent to them),
     *  as keys of an array
     */
    public static function getConnectedHostIds(): array
    {
        $hostIds = [];

        try {
            $connections = (new \Models\Websocket\WebsocketServer())->getAuthenticatedWsConnections();
        } catch (Throwable $e) {
            return [];
        }

        foreach ($connections as $connection) {
            if (!empty($connection['Id_host'])) {
                $hostIds[(int) $connection['Id_host']] = true;
            }
        }

        return $hostIds;
    }

    /**
     *  Return the status of the agent of a host, as displayed:
     *  - running: the agent is connected to Repomanager, requests can be sent to the host
     *  - stopped or disabled: the agent is not connected, as sent by the host (service stopped, or no systemd)
     *  - seems-stopped: the agent is not connected while the host has not sent that it is stopped
     *  - unknown: the agent is not connected and the host has never sent its status
     */
    public static function get(array $host, array $connectedHostIds): string
    {
        if (isset($connectedHostIds[(int) $host['Id']])) {
            return 'running';
        }

        if (empty($host['Online_status'])) {
            return 'unknown';
        }

        if (in_array($host['Online_status'], ['stopped', 'disabled'], true)) {
            return $host['Online_status'];
        }

        return 'seems-stopped';
    }
}

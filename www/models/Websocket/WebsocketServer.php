<?php

namespace Models\Websocket;

use Exception;
use Controllers\Database\Log as DbLog;

class WebsocketServer extends \Models\Model
{
    public function __construct()
    {
        /**
         *  Open database
         */
        $this->getConnection('ws');
    }

    /**
     *  Clean ws connections from database
     */
    public function cleanWsConnections()
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM ws_connections");
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Add new ws connection in database
     */
    public function newWsConnection(int $connectionId)
    {
        try {
            $stmt = $this->db->prepare("INSERT INTO ws_connections ('Connection_id', 'Authenticated') VALUES (:id, 'false')");
            $stmt->bindValue(':id', $connectionId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Set websocket connection type
     */
    public function setWsConnectionType(int $connectionId, string $type)
    {
        try {
            $stmt = $this->db->prepare("UPDATE ws_connections SET Type = :type WHERE Connection_id = :id");
            $stmt->bindValue(':id', $connectionId);
            $stmt->bindValue(':type', $type);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update ws connection in database
     */
    public function updateWsConnection(int $connectionId, int $hostId, string $authenticated)
    {
        try {
            $stmt = $this->db->prepare("UPDATE ws_connections SET Id_host = :hostId, Authenticated = :authenticated WHERE Connection_id = :connectionId");
            $stmt->bindValue(':hostId', $hostId);
            $stmt->bindValue(':authenticated', $authenticated);
            $stmt->bindValue(':connectionId', $connectionId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Return the host Id of an authenticated connection, or null if the connection is not authenticated
     */
    public function getAuthenticatedWsHostId(int $connectionId): null|int
    {
        try {
            $stmt = $this->db->prepare("SELECT Id_host FROM ws_connections WHERE Connection_id = :id AND Authenticated = 'true' AND Id_host IS NOT NULL");
            $stmt->bindValue(':id', $connectionId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
            return null;
        }

        $row = $result->fetchArray(SQLITE3_ASSOC);

        return !empty($row) ? (int) $row['Id_host'] : null;
    }

    /**
     *  Return all authenticated websocket connections from database
     */
    public function getAuthenticatedWsConnections(): array
    {
        $connections = [];

        try {
            $stmt = $this->db->prepare("SELECT * FROM ws_connections WHERE Authenticated = 'true'");
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $connections[] = $row;
        }

        return $connections;
    }

    /**
     *  Return all websocket connections from database
     */
    public function getWsConnections(string|null $type = null): array
    {
        $connections = [];

        try {
            // If a connection type is provided, return only connections of that type
            if (!empty($type)) {
                $stmt = $this->db->prepare("SELECT * FROM ws_connections WHERE Type = :type");
                $stmt->bindValue(':type', $type);
            } else {
                $stmt = $this->db->prepare("SELECT * FROM ws_connections");
            }

            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $connections[] = $row;
        }

        return $connections;
    }

    /**
     *  Return websocket connection Id by host Id (the newest connection if the host has several)
     */
    public function getWsConnectionIdByHostId(int $hostId): null|int
    {
        $connectionIds = $this->getWsConnectionIdsByHostId($hostId);

        return !empty($connectionIds) ? end($connectionIds) : null;
    }

    /**
     *  Return the Ids of all the websocket connections of a host, from the oldest to the newest
     */
    public function getWsConnectionIdsByHostId(int $hostId): array
    {
        $connectionIds = [];

        try {
            $stmt = $this->db->prepare("SELECT Connection_id FROM ws_connections WHERE Id_host = :hostId ORDER BY rowid ASC");
            $stmt->bindValue(':hostId', $hostId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
            return [];
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $connectionIds[] = (int) $row['Connection_id'];
        }

        return $connectionIds;
    }

    /**
     *  Delete ws connection from database
     */
    public function deleteWsConnection(int $connectionId): void
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM ws_connections WHERE Connection_id = :id");
            $stmt->bindValue(':id', $connectionId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }
}

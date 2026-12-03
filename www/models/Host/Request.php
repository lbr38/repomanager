<?php

namespace Models\Host;

use Controllers\Database\Log as DbLog;
use Exception;

class Request extends \Models\Model
{
    public function __construct()
    {
        $this->getConnection('hosts');
    }

    /**
     *  Add a new request in database
     */
    public function new(int $hostId, string $request) : void
    {
        try {
            $stmt = $this->db->prepare("INSERT INTO requests ('Date', 'Time', 'Request', 'Status', 'Retry', 'Id_host') VALUES (:date, :time, :request, 'new', '0', :hostId)");
            $stmt->bindValue(':date', date('Y-m-d'));
            $stmt->bindValue(':time', date('H:i:s'));
            $stmt->bindValue(':request', $request);
            $stmt->bindValue(':hostId', $hostId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Return all requests from database
     */
    public function get(string|null $status) : array
    {
        $requests = [];

        try {
            /**
             *  If a status is specified, we only get requests with this status
             */
            if (!empty($status)) {
                $stmt = $this->db->prepare("SELECT * FROM requests WHERE Status = :status ORDER BY Date DESC, Time DESC");
                $stmt->bindValue(':status', $status);
            } else {
                $stmt = $this->db->prepare("SELECT * FROM requests ORDER BY Date DESC, Time DESC");
            }
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $requests[] = $row;
        }

        return $requests;
    }

    /**
     *  Condition on the requests shown to the user: the internal requests (profile update, disconnection) are hidden
     *  The request name is only read from valid JSON, json_extract() fails on invalid JSON
     */
    private const VISIBLE_REQUESTS = "(CASE WHEN json_valid(Request) THEN json_extract(Request, '$.request') ELSE '' END) NOT IN ('update-profile', 'disconnect')";

    /**
     *  Return a page of the requests sent to the host (10 requests from the offset), most recent first
     */
    public function getByHostId(int $id, int $offset): array
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT * FROM requests WHERE Id_host = :id AND " . self::VISIBLE_REQUESTS . " ORDER BY Date DESC, Time DESC, Id DESC LIMIT 10 OFFSET :offset");
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->bindValue(':offset', $offset, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row;
        }

        return $data;
    }

    /**
     *  Return the number of requests sent to the host
     */
    public function countByHostId(int $id): int
    {
        try {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM requests WHERE Id_host = :id AND " . self::VISIBLE_REQUESTS);
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        return (int) $result->fetchArray(SQLITE3_NUM)[0];
    }

    /**
     *  Return a request, an empty array if it does not exist
     */
    public function getById(int $id) : array
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT * FROM requests WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
            return [];
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row;
        }

        return $data;
    }

    /**
     *  Return the last pending request sent to the host
     */
    public function getLastPendingRequest(int $id): array
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT * from requests WHERE Id_host = :id ORDER BY DATE DESC, TIME DESC LIMIT 1");
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row;
        }

        return $data;
    }

    /**
     *  Update request in database, only if it belongs to the specified host and has been sent to it
     *  (not 'new' or 'canceled'). A null value keeps the current one
     */
    public function update(int $id, int $hostId, string|null $status, string|null $info, string|null $responseJson): bool
    {
        try {
            $stmt = $this->db->prepare("UPDATE requests SET Status = COALESCE(:status, Status), Info = COALESCE(:info, Info), Response_json = COALESCE(:responseJson, Response_json) WHERE Id = :id AND Id_host = :hostId AND Status IN ('sent', 'received', 'running', 'completed', 'failed')");
            $stmt->bindValue(':status', $status, $status === null ? SQLITE3_NULL : SQLITE3_TEXT);
            $stmt->bindValue(':info', $info, $info === null ? SQLITE3_NULL : SQLITE3_TEXT);
            $stmt->bindValue(':responseJson', $responseJson, $responseJson === null ? SQLITE3_NULL : SQLITE3_TEXT);
            $stmt->bindValue(':id', $id);
            $stmt->bindValue(':hostId', $hostId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);

            return false;
        }

        return $this->db->changes() === 1;
    }

    /**
     *  Update request status in database
     */
    public function updateStatus(int $id, string $status) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE requests SET Status = :status WHERE Id = :id");
            $stmt->bindValue(':status', $status);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update request info message in database
     */
    public function updateInfo(int $id, string $info) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE requests SET Info = :info WHERE Id = :id");
            $stmt->bindValue(':info', $info);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update request retry in database
     */
    public function updateRetry(int $id, int $retry) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE requests SET Retry = :retry WHERE Id = :id");
            $stmt->bindValue(':retry', $retry);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update request next retry time in database
     */
    public function updateNextRetry(int $id, string $nextRetry) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE requests SET Next_retry = :nextRetry WHERE Id = :id");
            $stmt->bindValue(':nextRetry', $nextRetry);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Cancel request in database
     */
    public function cancel(int $id) : void
    {
        try {
            // Only a request not sent yet can be canceled, its retry info is replaced as it will not be retried
            $stmt = $this->db->prepare("UPDATE requests SET Status = 'canceled', Info = 'Canceled before being sent to the host' WHERE Id = :id AND Status = 'new'");
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Set a request sent to a host as received by it, return false if the request is not a request sent to this host
     *  (e.g. already received, running or completed)
     */
    public function setReceived(int $id, int $hostId) : bool
    {
        try {
            $stmt = $this->db->prepare("UPDATE requests SET Status = 'received', Info = 'Request received by the host' WHERE Id = :id AND Id_host = :hostId AND Status = 'sent'");
            $stmt->bindValue(':id', $id);
            $stmt->bindValue(':hostId', $hostId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
            return false;
        }

        return $this->db->changes() === 1;
    }

    /**
     *  Set the progress of a request being processed by a host as its info message, return false if it has not changed
     */
    public function setProgress(int $id, int $hostId, string $progress) : bool
    {
        try {
            $stmt = $this->db->prepare("UPDATE requests SET Info = :progress WHERE Id = :id AND Id_host = :hostId AND Status = 'running' AND COALESCE(Info, '') != :progress");
            $stmt->bindValue(':progress', $progress);
            $stmt->bindValue(':id', $id);
            $stmt->bindValue(':hostId', $hostId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
            return false;
        }

        return $this->db->changes() === 1;
    }

    /**
     *  Set as failed a request received or being processed by a host, return false if it is not (e.g. completed meanwhile)
     */
    public function failProcessing(int $id, string $info) : bool
    {
        try {
            $stmt = $this->db->prepare("UPDATE requests SET Status = 'failed', Info = :info WHERE Id = :id AND Status IN ('received', 'running')");
            $stmt->bindValue(':info', $info);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
            return false;
        }

        return $this->db->changes() === 1;
    }

    /**
     *  Set back to 'new' (to be sent again) the requests sent to a host that it has not acknowledged, and return their number
     */
    public function resetNotReceived(int $hostId) : int
    {
        try {
            $stmt = $this->db->prepare("UPDATE requests SET Status = 'new', Info = 'Not received by the host, sent again' WHERE Id_host = :hostId AND Status = 'sent'");
            $stmt->bindValue(':hostId', $hostId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
            return 0;
        }

        return $this->db->changes();
    }

    /**
     *  Set as failed the requests sent to a host and not acknowledged by it (sent) more than $timeout seconds after their
     *  creation, and return the number of requests updated
     */
    public function failUnanswered(int $timeout, string $info) : int
    {
        try {
            $stmt = $this->db->prepare("UPDATE requests SET Status = 'failed', Info = :info WHERE Status = 'sent' AND (Date || ' ' || Time) < :limit");
            $stmt->bindValue(':info', $info);
            $stmt->bindValue(':limit', date('Y-m-d H:i:s', time() - $timeout));
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
            return 0;
        }

        return $this->db->changes();
    }

    /**
     *  Delete request from database
     */
    public function delete(int $id) : void
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM requests WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Get request package log details
     */
    public function getRequestPackageLog(int $id, string $package, string $status) : string|null
    {
        $data = '';

        // Example of Response_json content:
        // "update":{
        //     "status":"done",
        //     "success":{
        //         "count":7,
        //         "packages":{
        //             "brave-browser":{
        //                 "version":"xxxx",
        //                 "log":"xxxx"
        //             },
        //             "firefox":{
        //                 "version":"xxxx",
        //                 "log":"xxxx"
        //             },
        //         }
        //     }
        // }

        try {
            /**
             *  Extract the log of the specified package in the specified status
             */
            $stmt = $this->db->prepare("SELECT json_extract(Response_json, :path) as log FROM requests WHERE Id = :id");
            // Add quotes around the package name to avoid issues with package names containing dots (e.g. php8.1)
            $stmt->bindValue(':path', '$.update.' . $status . '.packages."' . $package . '".log');
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row['log'];
        }

        return $data;
    }

    /**
     *  Return true if a package update request is running on the specified host
     */
    public function isPackageUpdateRequestRunning(int $hostId) : bool
    {
        try {
            $stmt = $this->db->prepare("SELECT * FROM requests
            WHERE Id_host = :hostId
            AND Status IN ('new', 'sent', 'received', 'running')
            AND (json_extract(COALESCE(Request, '{}'), '$.request') == 'request-packages-update' OR json_extract(COALESCE(Request, '{}'), '$.request') == 'request-all-packages-update')");
            $stmt->bindValue(':hostId', $hostId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        if ($this->db->isempty($result)) {
            return false;
        }

        return true;
    }
}

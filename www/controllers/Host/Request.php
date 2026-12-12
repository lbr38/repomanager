<?php

namespace Controllers\Host;

use Exception;

class Request
{
    private $model;

    public function __construct()
    {
        $this->model = new \Models\Host\Request();
    }

    /**
     *  Add a new request in database
     */
    public function new(int $hostId, string $request, array $requestData = [])
    {
        /**
         *  Define the request name
         */
        $json['request'] = $request;

        /**
         *  If additional json data is provided, we add it to the request
         */
        if (!empty($requestData)) {
            $json['data'] = $requestData;
        }

        $this->model->new($hostId, json_encode($json));
    }

    /**
     *  Return all requests from database
     *  If a status is specified, only requests with this status will be returned, otherwise all requests will be returned
     */
    public function get(string|null $status = null)
    {
        return $this->model->get($status);
    }

    /**
     *  Return a page of the requests sent to the host (10 requests from the offset), without the internal requests
     */
    public function getByHostId(int $id, int $offset = 0): array
    {
        return $this->model->getByHostId($id, $offset);
    }

    /**
     *  Return the number of requests sent to the host, without the internal requests
     */
    public function countByHostId(int $id): int
    {
        return $this->model->countByHostId($id);
    }

    /**
     *  Return the last pending request sent to the host
     */
    public function getLastPendingRequest(int $id)
    {
        return $this->model->getLastPendingRequest($id);
    }

    /**
     *  Update request in database, only if it belongs to the specified host and has been sent to it
     *  A null value keeps the current one
     */
    public function update(int $id, int $hostId, string|null $status, string|null $info, string|null $responseJson) : bool
    {
        return $this->model->update($id, $hostId, $status, $info, $responseJson);
    }

    /**
     *  Update request status in database
     */
    public function updateStatus(int $id, string $status)
    {
        $this->model->updateStatus($id, $status);
    }

    /**
     *  Update request info message in database
     */
    public function updateInfo(int $id, string $info)
    {
        $this->model->updateInfo($id, $info);
    }

    /**
     *  Update request retry in database
     */
    public function updateRetry(int $id, int $retry)
    {
        $this->model->updateRetry($id, $retry);
    }

    /**
     *  Update request next retry time in database
     */
    public function updateNextRetry(int $id, string $nextRetry)
    {
        $this->model->updateNextRetry($id, $nextRetry);
    }

    /**
     *  Cancel request in database
     */
    public function cancel(int $id)
    {
        $this->model->cancel($id);
    }

    /**
     *  Set as failed the requests sent to a host that the host has not answered one hour after their creation (still sent or
     *  running, e.g. the agent stopped), so that they no longer lock the host (e.g. the selection of the packages to update)
     *  A response received later from the host still updates them. Return the number of requests set as failed
     */
    public function failUnanswered() : int
    {
        $count = $this->model->failUnanswered(3600, 'No response from the host after 1 hour');

        /**
         *  Requests received or being processed by a host: set as failed one hour after their creation or after the last
         *  part of log that the agent of the host has sent live while processing its requests, whichever is the latest
         *  (a request waits for the end of the previous ones, and a packages update can last more than one hour)
         */
        $requests = array_merge($this->model->get('received'), $this->model->get('running'));
        $hostsLogActivity = [];

        foreach ($requests as $request) {
            $logFile = WS_REQUESTS_LOGS_DIR . '/request-' . $request['Id'] . '.log';

            if (file_exists($logFile)) {
                $hostsLogActivity[$request['Id_host']] = max($hostsLogActivity[$request['Id_host']] ?? 0, filemtime($logFile));
            }
        }

        foreach ($requests as $request) {
            $activity = max(strtotime($request['Date'] . ' ' . $request['Time']), $hostsLogActivity[$request['Id_host']] ?? 0);

            if ($activity < time() - 3600 and $this->model->failProcessing($request['Id'], 'No activity from the host for 1 hour')) {
                $count++;
            }
        }

        return $count;
    }

    /**
     *  Return a request, an empty array if it does not exist
     */
    public function getById(int $id) : array
    {
        return $this->model->getById($id);
    }

    /**
     *  Set the progress of a request being processed by a host as its info message, return false if it has not changed
     */
    public function setProgress(int $id, int $hostId, string $progress) : bool
    {
        return $this->model->setProgress($id, $hostId, $progress);
    }

    /**
     *  Set a request sent to a host as received by it, return false if the request is not a request sent to this host
     */
    public function setReceived(int $id, int $hostId) : bool
    {
        return $this->model->setReceived($id, $hostId);
    }

    /**
     *  Set back to 'new' (to be sent again) the requests sent to a host that it has not acknowledged, and return their number
     */
    public function resetNotReceived(int $hostId) : int
    {
        return $this->model->resetNotReceived($hostId);
    }

    /**
     *  Delete request from database
     */
    public function delete(int $id)
    {
        $this->model->delete($id);
    }

    /**
     *  Get request log details, from an offset (in bytes)
     *  Request log is a file stored in the websocket-requests logs directory
     *  Return the log content, the offset of its end, whether the request is not ended yet (its log may grow) and whether
     *  the log has been read again from its beginning
     */
    public function getRequestLog(int $id, int $offset = 0) : array
    {
        $logFile = WS_REQUESTS_LOGS_DIR . '/request-' . $id . '.log';

        if (!file_exists($logFile)) {
            throw new Exception('Log file does not exist');
        }

        if (!is_readable($logFile)) {
            throw new Exception('Log file is not readable');
        }

        // Request not ended yet: its log may grow (sent live by the agent of the host)
        $running = in_array($this->model->getById($id)['Status'] ?? '', ['sent', 'received', 'running'], true);

        clearstatcache(true, $logFile);

        // Log smaller than the part already read: sent again by the agent from its beginning, read it all again
        $reset = $offset < 0 || $offset > filesize($logFile);

        if ($reset) {
            $offset = 0;
        }

        $content = file_get_contents($logFile, false, null, $offset);

        if ($content === false) {
            throw new Exception('Error while reading log file');
        }

        // Only the complete lines of a log being written: its last line may be incomplete
        if ($running) {
            $content = substr($content, 0, strrpos($content, "\n") === false ? 0 : strrpos($content, "\n") + 1);
        }

        return [
            'content' => $content,
            'offset' => $offset + strlen($content),
            'running' => $running,
            'reset' => $reset
        ];
    }

    /**
     *  Get request package log details
     */
    public function getRequestPackageLog(int $id, string $package, string $status) : string|null
    {
        return $this->model->getRequestPackageLog($id, $package, $status);
    }

    /**
     *  Return true if a package update request is running on the specified host
     */
    public function isPackageUpdateRequestRunning(int $hostId) : bool
    {
        return $this->model->isPackageUpdateRequestRunning($hostId);
    }
}

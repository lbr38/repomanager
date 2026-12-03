<?php

namespace Controllers\Websocket\Host;

use JsonException;
use Exception;

// Class Process extends WebsocketServer to gain access to its methods
class Process extends \Controllers\Websocket\WebsocketServer
{
    private $hostRequestController;

    // Statuses a host can set on a request it has received
    private const HOST_REQUEST_STATUSES = ['running', 'completed', 'failed'];

    // Features of the server sent to the hosts when they authenticate:
    // - request-log: the agent can send the log of the request it processes while it grows ('request-log' message)
    private const SERVER_CAPABILITIES = ['request-log'];

    // Maximum size of the log of a request sent live, in bytes: the following parts are ignored
    private const REQUEST_LOG_MAX_SIZE = 20 * 1024 * 1024;

    // Last time the unanswered requests were checked (see requests())
    private $unansweredCheckTime = 0;

    public function __construct()
    {
        parent::__construct();

        $this->hostRequestController = new \Controllers\Host\Request();
    }

    // Process host authentication
    public function authenticate($conn, $message): void
    {
        $this->log('[conn #' . $conn->resourceId . '] Authenticating...');

        try {
            // Check if auth Id and token are set
            if (empty($message['response-to-request']['auth-id']) || empty($message['response-to-request']['token'])) {
                throw new Exception('invalid auth Id or token');
            }

            // Retrieve host auth Id and token
            $authId = $message['response-to-request']['auth-id'];
            $token = $message['response-to-request']['token'];

            // Check that id and token are valid
            if (!$this->hostController->checkIdToken($authId, $token)) {
                throw new Exception('bad credentials');
            }

            try {
                // If authentication is successful, retrieve host Id from database
                $hostId = $this->hostController->getIdByAuth($authId);

                if (empty($hostId)) {
                    throw new Exception('no host Id found for this auth Id');
                }

                // Update connection in database with host Id
                $this->updateWsConnection($conn->resourceId, $hostId, 'true');
            } catch (Exception $e) {
                throw new Exception('could not finish authentication: ' . $e->getMessage());
            }

            // Send a success message to the host
            try {
                $conn->send(json_encode(['info' => 'Authentication successful', 'capabilities' => self::SERVER_CAPABILITIES], JSON_THROW_ON_ERROR));
            } catch (JsonException $e) {
                throw new Exception('could not encode authentication success message to JSON: ' . $e->getMessage());
            }
        } catch (Exception $e) {
            throw new Exception('Authentication error: ' . $e->getMessage());
        }

        $this->log('[conn #' . $conn->resourceId . '] Authentication successful');
    }

    /**
     *  Process host response to request message
     */
    public function responseFromRequestId($conn, $message, int $hostId): void
    {
        // Values kept as they are in database when null
        $status = null;
        $info = null;
        $responseJson = null;

        if (!ctype_digit((string) $message['response-to-request']['request-id'])) {
            throw new Exception('invalid request Id');
        }

        $requestId = (int) $message['response-to-request']['request-id'];

        /**
         *  Retrieve request status
         *  Any other status keeps the current one: e.g. 'unknown' is sent by the agent when it sends again the remaining
         *  logs of a request whose status has already been received (and would hide the final status)
         */
        if (in_array($message['response-to-request']['status'] ?? null, self::HOST_REQUEST_STATUSES, true)) {
            $status = $message['response-to-request']['status'];
        } else if (isset($message['response-to-request']['status'])) {
            $this->log('[conn #' . $conn->resourceId . '] Request #' . $requestId . ': status not handled, current status kept');
        }

        // Retrieve error or info message, if any
        if (!empty($message['response-to-request']['error'])) {
            $info = 'Error: ' . strtolower($message['response-to-request']['error']);
        } else if (!empty($message['response-to-request']['info'])) {
            $info = ': ' . strtolower($message['response-to-request']['info']);
        }

        // Retrieve JSON summary, if any
        if (!empty($message['response-to-request']['summary'])) {
            $responseJson = json_encode($message['response-to-request']['summary'], JSON_THROW_ON_ERROR);
        }

        // A new status replaces the info message and the summary of the previous one
        if ($status !== null) {
            $info = $info ?? '';
            $responseJson = $responseJson ?? '';
        }

        // Update request status and response in database
        if (!$this->hostRequestController->update($requestId, $hostId, $status, $info, $responseJson)) {
            throw new Exception('request #' . $requestId . ' does not exist, does not belong to this host or was not sent to it');
        }

        // Retrieve log, if any
        if (!empty($message['response-to-request']['log'])) {
            $logFile = WS_REQUESTS_LOGS_DIR . '/request-' . $requestId . '.log';

            // Ensure the resolved path stays within the requests logs directory (defense in depth against traversal)
            $logDirRealpath = realpath(WS_REQUESTS_LOGS_DIR);

            if ($logDirRealpath === false || !str_starts_with(dirname($logFile) . DIRECTORY_SEPARATOR, $logDirRealpath . DIRECTORY_SEPARATOR)) {
                throw new Exception('invalid log file path for request #' . $requestId);
            }

            if (!file_put_contents($logFile, $message['response-to-request']['log'])) {
                $this->logError('[conn #' . $conn->resourceId . '] Error while writing request #' . $requestId . ' log to file ' . $logFile);
            }
        }

        $this->log('[conn #' . $conn->resourceId . '] Received response for request #' . $requestId . ($status !== null ? ' with status "' . $status . '"' : ''));

        /**
         *  Send a message to the client to inform that the response was received
         *  Tell the client what kind of data was received (summary, log...), to avoid it to send them again
         */
        $confirmMessage = [
            'info' => 'Request response received',
            'request-id' => $requestId,
            // Tell the client what kind of data was received
            'data' => [
                'status'
            ]
        ];

        // If there was an info message, add it to the data array, to inform the client that it was received
        if (!empty($message['response-to-request']['info'])) {
            $confirmMessage['data'][] = 'info';
        }
        // If there was an error message, add it to the data array, to inform the client that it was received
        if (!empty($message['response-to-request']['error'])) {
            $confirmMessage['data'][] = 'error';
        }
        // If there was a summary, add it to the data array, to inform the client that it was received
        if (!empty($message['response-to-request']['summary'])) {
            $confirmMessage['data'][] = 'summary';
        }
        // If there was a log, add it to the data array, to inform the client that it was received
        if (!empty($message['response-to-request']['log'])) {
            $confirmMessage['data'][] = 'log';
        }

        // Send the confirmation message to the client
        $conn->send(json_encode($confirmMessage, JSON_THROW_ON_ERROR));

        $this->layoutContainerReloadController->reload('hosts/overview');
        $this->layoutContainerReloadController->reload('hosts/list');
        $this->layoutContainerReloadController->reload('host/summary');
        $this->layoutContainerReloadController->reload('host/packages');
        $this->layoutContainerReloadController->reload('host/history');
        $this->layoutContainerReloadController->reload('host/requests');
    }

    /**
     *  Process the acknowledgement of a request by the host that has received it
     */
    public function requestReceived($conn, int $requestId, int $hostId): void
    {
        // Nothing to do if the request is not waiting for its acknowledgement (e.g. acknowledged again after being sent again)
        if (!$this->hostRequestController->setReceived($requestId, $hostId)) {
            return;
        }

        $this->log('[conn #' . $conn->resourceId . '] Request #' . $requestId . ' received by the host');
        $this->layoutContainerReloadController->reload('host/requests');
    }

    /**
     *  Process a part of the log of a request being processed by the host, and its progress (sent live by the agent)
     *  The part is written at its offset in the log: a part sent again replaces the same part of the log. The response of
     *  the host to the request then replaces the whole log
     */
    public function requestLog($conn, int $requestId, int $hostId, array $log): void
    {
        $request = $this->hostRequestController->getById($requestId);

        if (empty($request) or $request['Id_host'] != $hostId) {
            throw new Exception('request #' . $requestId . ' does not exist or does not belong to this host');
        }

        // Request ended meanwhile (e.g. no activity for one hour): its final log is never replaced
        if (!in_array($request['Status'], ['sent', 'received', 'running'], true)) {
            return;
        }

        if (isset($log['data'])) {
            if (!is_string($log['data']) or !is_int($log['offset'] ?? null) or $log['offset'] < 0) {
                throw new Exception('invalid log part');
            }

            $this->writeRequestLogPart($requestId, $log['offset'], $log['data']);
        }

        // Progress of the request (e.g. 'Updating packages (3/12)'), displayed as its info message
        if (isset($log['progress'])) {
            if (!is_string($log['progress'])) {
                throw new Exception('invalid progress');
            }

            if ($this->hostRequestController->setProgress($requestId, $hostId, mb_substr(trim($log['progress']), 0, 255))) {
                $this->layoutContainerReloadController->reload('host/requests');
            }
        }
    }

    /**
     *  Write a part of the log of a request at its offset
     */
    private function writeRequestLogPart(int $requestId, int $offset, string $data): void
    {
        $logFile = WS_REQUESTS_LOGS_DIR . '/request-' . $requestId . '.log';

        clearstatcache(true, $logFile);
        $size = file_exists($logFile) ? filesize($logFile) : 0;

        // A part after a missing one is ignored (the agent sends its log again from its beginning on its next connection),
        // as well as the parts of a log too large
        if ($offset > $size or $offset + strlen($data) > self::REQUEST_LOG_MAX_SIZE) {
            return;
        }

        $file = fopen($logFile, 'c');

        if ($file === false) {
            throw new Exception('could not open log file ' . $logFile);
        }

        try {
            if (fseek($file, $offset) !== 0 or fwrite($file, $data) !== strlen($data) or !ftruncate($file, $offset + strlen($data))) {
                throw new Exception('could not write log file ' . $logFile);
            }
        } finally {
            fclose($file);
        }

        // The log can be displayed from its first part
        if ($offset == 0) {
            $this->layoutContainerReloadController->reload('host/requests');
        }
    }

    /**
     *  Send again the requests sent to a host that it has not acknowledged, once it has authenticated again
     *  They were sent through a previous connection, lost before the host received them or before its acknowledgement was
     *  received: the host processes a request only once, even if it receives it again
     */
    public function resendNotReceivedRequests($conn, int $hostId): void
    {
        $count = $this->hostRequestController->resetNotReceived($hostId);

        if ($count > 0) {
            $this->log('[conn #' . $conn->resourceId . '] ' . $count . ' request(s) sent to host #' . $hostId . ' not acknowledged, sending them again');
            $this->layoutContainerReloadController->reload('host/requests');
        }
    }

    /**
     *  Process and send requests to target hosts
     */
    public function requests($socket): void
    {
        // Once a minute, set as failed the requests that the hosts have not answered one hour after their creation
        if (time() - $this->unansweredCheckTime >= 60) {
            $this->unansweredCheckTime = time();

            $count = $this->hostRequestController->failUnanswered();

            if ($count > 0) {
                $this->logError('[server] ' . $count . ' request(s) not answered by their host after one hour (not acknowledged, or no activity of the host), set as failed');
            }
        }

        // Retrieve all 'new' requests from database
        $requests = $this->hostRequestController->get('new');

        // Retrieve all authenticated (true) clients
        $clients = $this->getAuthenticatedWsConnections();

        // If no new requests, quit
        if (empty($requests)) {
            return;
        }

        // For each request, send it to the target host
        foreach ($requests as $request) {
            try {
                // If target host is not authenticated (not in $clients) and the request has a 'next_retry' timestamp in the
                // future, skip it for now. If the host is authenticated, the request is sent at once, without waiting for it
                if (!in_array($request['Id_host'], array_column($clients, 'Id_host')) and $request['Next_retry'] > time()) {
                    continue;
                }

                // Retrieve host hostname, for better logs
                $hostname = $this->hostController->getHostnameById($request['Id_host']);

                if (empty($hostname)) {
                    $hostname = 'unknown';
                }

                // Retrieve request JSON details and decode it
                $requestDetails = json_decode($request['Request'], true);

                // If target host is not authenticated (not in $clients), skip
                if (!in_array($request['Id_host'], array_column($clients, 'Id_host'))) {
                    // If retry count is less than 3, increment it and set new retry date in database
                    if ($request['Retry'] < 3) {
                        $this->hostRequestController->updateRetry($request['Id'], $request['Retry'] + 1);

                        /**
                         *  Calculate timestamp for next retry
                         *  First retry in 1 minute, second in 5 minutes, third in 10 minutes
                         */
                        if ($request['Retry'] == 0) {
                            $nextRetry = strtotime('+1 minute');
                        } elseif ($request['Retry'] == 1) {
                            $nextRetry = strtotime('+5 minutes');
                        } elseif ($request['Retry'] == 2) {
                            $nextRetry = strtotime('+10 minutes');
                        }

                        $this->logError('[server] Request #' . $request['Id'] . ' for host ' . $hostname . ' #' . $request['Id_host']. ' cannot be processed: host is not connected or not authenticated (retry ' . ($request['Retry'] + 1) . '/3 - next retry ~' . date('H:i:s', $nextRetry) . ')');

                        // Set new retry date in database and add an info message (printed in the requests of the host)
                        $this->hostRequestController->updateNextRetry($request['Id'], $nextRetry);
                        $this->hostRequestController->updateInfo($request['Id'], 'Host not connected, next try at ' . date('H:i', $nextRetry) . ' (' . ($request['Retry'] + 1) . '/3)');
                        $this->layoutContainerReloadController->reload('host/requests');
                        continue;
                    }

                    $this->logError('[server] Request #' . $request['Id'] . ' for host ' . $hostname . ' #' . $request['Id_host']. ' cannot be processed: host is not connected or not authenticated (retry 3/3 - failed, will not retry)');

                    /**
                     *  If all retries failed, update request status to 'failed' in database
                     *  Update request status to 'failed' in database
                     */
                    $this->hostRequestController->updateStatus($request['Id'], 'failed');
                    $this->hostRequestController->updateInfo($request['Id'], 'Host not connected, gave up after 3 tries');
                    $this->layoutContainerReloadController->reload('host/requests');
                    continue;
                }

                // First, retrieve websocket connection Id of target host
                $hostWsConnectionId = $this->getWsConnectionIdByHostId($request['Id_host']);

                if ($hostWsConnectionId === null) {
                    throw new Exception('websocket connection not found for host #' . $request['Id_host']);
                }

                // If request is 'disconnect', close connection and remove it from database
                if ($requestDetails['request'] == 'disconnect') {
                    foreach ($socket->getClients() as $client) {
                        if ($client->resourceId == $hostWsConnectionId) {
                            // Send a message to the host to inform that the connection will be closed
                            $client->send(json_encode(['info' => 'You will now be disconnected from the server'], JSON_THROW_ON_ERROR));

                            // Close connection
                            $client->close();
                            $this->log('[server] Closed connection with host #' . $request['Id_host'] . ' (connection #' . $client->resourceId . ') as requested by request #' . $request['Id']);
                        }
                    }

                    // Delete the disconnect request from database
                    $this->hostRequestController->delete($request['Id']);
                    continue;
                }

                /**
                 *  Any other request
                 *  Send message to target host through websocket
                 */
                foreach ($socket->getClients() as $client) {
                    if ($client->resourceId == $hostWsConnectionId) {
                        $this->log('[server] Sending request #' . $request['Id'] . ' to host ' . $hostname . ' through connection #' . $client->resourceId);

                        // Send the request to the host
                        try {
                            if (!empty($requestDetails['data'])) {
                                $client->send(json_encode([
                                    'request-id' => $request['Id'],
                                    'request' => $requestDetails['request'],
                                    'data' => $requestDetails['data']
                                ], JSON_THROW_ON_ERROR));
                            } else {
                                $client->send(json_encode([
                                    'request-id' => $request['Id'], 'request' => $requestDetails['request']
                                ], JSON_THROW_ON_ERROR));
                            }
                        } catch (JsonException $e) {
                            throw new Exception('could not encode request data to JSON: ' . $e->getMessage());
                        }

                        // Update request status to 'sent' in database
                        $this->hostRequestController->updateStatus($request['Id'], 'sent');
                        $this->hostRequestController->updateInfo($request['Id'], 'Request sent to the host');
                        $this->layoutContainerReloadController->reload('host/requests');
                    }
                }
            } catch (Exception $e) {
                $this->logError('[server] Error while processing request #' . $request['Id'] . ' for host ' . $hostname . ': ' . $e->getMessage());

                // Update request status to 'failed' in database
                $this->hostRequestController->updateStatus($request['Id'], 'failed');
                $this->hostRequestController->updateInfo($request['Id'], 'Error while processing request: ' . $e->getMessage());
                $this->layoutContainerReloadController->reload('host/requests');
            }
        }
    }
}

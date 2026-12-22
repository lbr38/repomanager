<?php

namespace Controllers\Websocket;

/**
 *  Composer autoload
 */
require ROOT . '/libs/vendor/autoload.php';

use Exception;
use JsonException;
use Throwable;
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;

/**
 *  Class Socker extends WebsocketServer to gain access to its methods
 */
class Socket extends WebsocketServer implements MessageComponentInterface
{
    // Maximum message size before JSON decoding. Here it is set to 4MB.
    private const MAX_MESSAGE_SIZE = 4 * 1024 * 1024;

    // Delay given to a new connection to send its type, in seconds, after which it is closed
    private const CONNECTION_TYPE_TIMEOUT = 30;

    // Features that a host agent can announce when authenticating:
    // - request-ack: the agent acknowledges each request it receives ('request-received' message) and processes it only once
    // - heartbeat: the agent sends a 'heartbeat' message every 30 seconds
    private const AGENT_CAPABILITIES = ['request-ack', 'heartbeat'];

    // Delay without any message from an agent having the 'heartbeat' capability, in seconds, after which its connection is
    // considered lost and closed
    private const HEARTBEAT_TIMEOUT = 90;

    protected $clients;

    // Opening time of each connection, and type of the connections that have sent it, by connection Id
    private array $connectedAt = [];
    private array $connectionTypes = [];

    // Time of the last message received, and capabilities of the authenticated host agents, by connection Id
    private array $lastMessageAt = [];
    private array $capabilities = [];

    /**
     *  Initialize socket
     *  Basically like a constructor but to avoid conflicts with the parent constructor
     */
    public function initialize()
    {
        // Initialize clients storage
        $this->clients = new \SplObjectStorage();

        /**
         *  Clean database from old connections
         *  (e.g. connections that were not removed from database because of a crash or a bug)
         */
        try {
            $this->cleanWsConnections();
        } catch (Exception $e) {
            $this->logError('Error while cleaning database from old connections: ' . $e->getMessage());
        }
    }

    /**
     *  Return all websocket clients
     */
    public function getClients()
    {
        return $this->clients;
    }

    /**
     *  On websocket connection open
     */
    public function onOpen(ConnectionInterface $conn): void
    {
        $this->clients->attach($conn);
        $this->connectedAt[$conn->resourceId] = time();
        $this->log('[connection #' . $conn->resourceId . '] New connection!');

        // Adding connection Id to database, waiting for a message from the host to authenticate
        try {
            $this->newWsConnection($conn->resourceId);
        } catch (Exception $e) {
            $this->logError('[connection #' . $conn->resourceId . '] Error while adding connection to database: ' . $e->getMessage());

            /**
             *  Send a message to the host to inform that the connection is not allowed, and close it
             *  TODO: Add an error Id to the message
             */
            $conn->send(json_encode(array('error' => "You've been connected but an error occurred on the server side. Please try again later.")));
            $conn->close();
        }
    }

    /**
     *  On websocket message received
     */
    public function onMessage(ConnectionInterface $conn, $message): void
    {
        // Any message shows that the connection is alive (see closeSilentHostConnections())
        $this->lastMessageAt[$conn->resourceId] = time();

        /**
         *  Reject oversized messages before decoding them
         *  The connection is kept: the message has been received entirely, the next ones can still be processed
         */
        if (strlen($message) > self::MAX_MESSAGE_SIZE) {
            $this->logError('[connection #' . $conn->resourceId . '] Websocket message is too large (' . strlen($message) . ' bytes), ignored');
            $conn->send(json_encode(array('error' => 'message too large (more than ' . self::MAX_MESSAGE_SIZE . ' bytes), ignored')));
            return;
        }

        try {
            $message = json_decode($message, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->logError('[connection #' . $conn->resourceId . '] Error while decoding message: ' . $e->getMessage());
            return;
        }

        // Expect a JSON object decoded as an associative array.
        if (!is_array($message)) {
            $this->logError('[connection #' . $conn->resourceId . '] Websocket message must be a JSON object');
            return;
        }

        // If the client is sending its connection type
        if (!empty($message['connection-type'])) {
            // Connection type must be either 'host' or 'browser-client'
            if (!in_array($message['connection-type'], array('host', 'browser-client'), true)) {
                // The value sent by the client is not logged as is (it could forge log lines)
                $this->logError('[connection #' . $conn->resourceId . '] Invalid connection type');

                // Close connection
                $conn->close();
                return;
            }

            /**
             *  A browser client must come from a page of the web interface: check the Origin header of the connection request
             *  Prevents another website from connecting through the browser of a user (cross-site WebSocket hijacking)
             */
            if ($message['connection-type'] == 'browser-client' and !$this->allowedOrigin($conn)) {
                $this->logError('[connection #' . $conn->resourceId . '] Browser client connection from an unexpected origin, closing connection');
                $conn->close();
                return;
            }

            // Set connection type in database
            $this->setWsConnectionType($conn->resourceId, $message['connection-type']);
            $this->connectionTypes[$conn->resourceId] = $message['connection-type'];

            // If the connection type is 'host'
            if ($message['connection-type'] == 'host') {
                // Ask the host to authenticate
                $conn->send(json_encode(array('request' => 'authenticate')));
            }
        }

        /**
         *  If the host is sending a response to a request
         *  A response can either contain a string request or a request Id
         */
        if (!empty($message['response-to-request']) and is_array($message['response-to-request'])) {
            $hostProcessController = new \Controllers\Websocket\Host\Process();

            // If the host is trying to authenticate
            if (isset($message['response-to-request']['request']) and $message['response-to-request']['request'] == 'authenticate') {
                try {
                    $hostProcessController->authenticate($conn, $message);
                } catch (Throwable $e) {
                    // Print, send an error message to the host and close connection
                    $this->logError('[connection #' . $conn->resourceId . '] Error while processing host\'s response to request "authenticate": ' . $e->getMessage());
                    $conn->send(json_encode(array('error' => 'error while processing response to request "authenticate"')));
                    $this->log('[server] Closing connection #' . $conn->resourceId);
                    $conn->close();
                    return;
                }

                // Close the previous connections of the host, if any
                $this->closePreviousHostConnections($conn);

                // The agent status of the host is displayed from its connection
                $this->reloadAgentStatusContainers();

                // Features announced by the agent, older agents announce none
                $this->capabilities[$conn->resourceId] = $this->agentCapabilities($message['response-to-request']['capabilities'] ?? []);

                /**
                 *  An agent acknowledging the requests it receives: send again the requests sent to it that it has not
                 *  acknowledged (sent through a previous connection, lost before the request or its acknowledgement was received)
                 */
                if (in_array('request-ack', $this->capabilities[$conn->resourceId], true)) {
                    $hostId = $this->getAuthenticatedWsHostId($conn->resourceId);

                    if ($hostId !== null) {
                        $hostProcessController->resendNotReceivedRequests($conn, $hostId);
                    }
                }
            }

            // If the host is sending a response to a request, with a request Id
            if (isset($message['response-to-request']['request-id'])) {
                // Request Id must be a positive integer, reject anything else before it reaches the DB layer / filesystem
                // (and the logs: the value sent by the host is not logged as is)
                $requestId = self::requestId($message['response-to-request']['request-id']);

                try {
                    if ($requestId === null) {
                        throw new Exception('invalid request Id');
                    }

                    // Reject responses from connections that have not authenticated yet
                    $hostId = $hostProcessController->getAuthenticatedWsHostId($conn->resourceId);

                    if ($hostId === null) {
                        throw new Exception('connection is not authenticated');
                    }

                    $hostProcessController->responseFromRequestId($conn, $message, $hostId);
                } catch (Throwable $e) {
                    /**
                     *  Print and send an error message to the host, without closing the connection: the error only concerns this
                     *  response (e.g. request deleted meanwhile), the host must still receive the next requests and send their responses
                     */
                    $this->logError('[connection #' . $conn->resourceId . '] Error while processing host\'s response to request #' . ($requestId ?? '(invalid Id)') . ': ' . $e->getMessage());
                    $conn->send(json_encode(array('error' => 'error while processing response to request #' . ($requestId ?? '(invalid Id)'), 'request-id' => $requestId)));
                }
            }
        }

        /**
         *  If the host acknowledges a request it has received (agents having the 'request-ack' capability)
         */
        if (isset($message['request-received']) and is_array($message['request-received'])) {
            $requestId = self::requestId($message['request-received']['request-id'] ?? null);

            try {
                if ($requestId === null) {
                    throw new Exception('invalid request Id');
                }

                $hostId = $this->getAuthenticatedWsHostId($conn->resourceId);

                if ($hostId === null) {
                    throw new Exception('connection is not authenticated');
                }

                $hostProcessController = new \Controllers\Websocket\Host\Process();
                $hostProcessController->requestReceived($conn, $requestId, $hostId);
            } catch (Throwable $e) {
                $this->logError('[connection #' . $conn->resourceId . '] Error while processing host\'s acknowledgement of request #' . ($requestId ?? '(invalid Id)') . ': ' . $e->getMessage());
            }
        }

        /**
         *  If the host sends a part of the log of the request it is processing, and its progress (server capability 'request-log')
         */
        if (isset($message['request-log']) and is_array($message['request-log'])) {
            $requestId = self::requestId($message['request-log']['request-id'] ?? null);

            try {
                if ($requestId === null) {
                    throw new Exception('invalid request Id');
                }

                $hostId = $this->getAuthenticatedWsHostId($conn->resourceId);

                if ($hostId === null) {
                    throw new Exception('connection is not authenticated');
                }

                $hostProcessController = new \Controllers\Websocket\Host\Process();
                $hostProcessController->requestLog($conn, $requestId, $hostId, $message['request-log']);
            } catch (Throwable $e) {
                $this->logError('[connection #' . $conn->resourceId . '] Error while processing host\'s log of request #' . ($requestId ?? '(invalid Id)') . ': ' . $e->getMessage());
            }
        }

        // A 'heartbeat' message from the host has no other effect than updating the time of the last message received
    }

    /**
     *  Return a request Id sent by a host as an integer, or null if it is not a positive integer
     */
    private static function requestId(mixed $value): int|null
    {
        if (is_int($value) and $value > 0) {
            return $value;
        }

        if (is_string($value) and ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }

    /**
     *  Return the known capabilities among those announced by a host agent
     */
    private function agentCapabilities(mixed $capabilities): array
    {
        if (!is_array($capabilities)) {
            return [];
        }

        return array_values(array_intersect(self::AGENT_CAPABILITIES, array_filter($capabilities, 'is_string')));
    }

    /**
     *  Close the other connections of a host that has just authenticated on a new connection
     *  The agent of a host uses a single connection: the previous ones have been lost without the server noticing it
     *  (e.g. host restarted, network failure), or come from another host using the same credentials (e.g. cloned VM)
     */
    private function closePreviousHostConnections(ConnectionInterface $conn): void
    {
        $hostId = $this->getAuthenticatedWsHostId($conn->resourceId);

        if ($hostId === null) {
            return;
        }

        $previousConnectionIds = array_diff($this->getWsConnectionIdsByHostId($hostId), [$conn->resourceId]);

        if (empty($previousConnectionIds)) {
            return;
        }

        $previousConnections = [];

        foreach ($this->clients as $client) {
            if (in_array($client->resourceId, $previousConnectionIds)) {
                $previousConnections[] = $client;
            }
        }

        // Closed after the loop, as closing a connection detaches it from the clients list
        foreach ($previousConnections as $client) {
            $this->log('[connection #' . $client->resourceId . '] Host #' . $hostId . ' has authenticated again on connection #' . $conn->resourceId . ', closing this previous connection (lost connection, or another host using the same credentials)');
            $client->close();
        }

        // Rows left in database without opened connection (e.g. their deletion failed)
        foreach ($previousConnectionIds as $connectionId) {
            $this->deleteWsConnection($connectionId);
        }
    }

    /**
     *  On websocket connection close
     */
    public function onClose(ConnectionInterface $conn): void
    {
        // Whether it was the connection of an authenticated host, before removing it from database
        $hostConnection = $this->getAuthenticatedWsHostId($conn->resourceId) !== null;

        $this->clients->detach($conn);
        unset($this->connectedAt[$conn->resourceId], $this->connectionTypes[$conn->resourceId]);
        unset($this->lastMessageAt[$conn->resourceId], $this->capabilities[$conn->resourceId]);
        $this->log('[connection #' . $conn->resourceId . '] Connection closed');

        // Removing connection Id from database
        try {
            $this->deleteWsConnection($conn->resourceId);
        } catch (Exception $e) {
            $this->logError('[connection #' . $conn->resourceId . '] Error while removing connection from database: ' . $e->getMessage());
        }

        // The agent status of the host is displayed from its connection
        if ($hostConnection) {
            $this->reloadAgentStatusContainers();
        }
    }

    /**
     *  Reload the containers displaying the agent status of the hosts, which comes from their connection
     */
    private function reloadAgentStatusContainers(): void
    {
        $this->layoutContainerReloadController->reload('hosts/overview');
        $this->layoutContainerReloadController->reload('hosts/list');
        $this->layoutContainerReloadController->reload('host/summary');
    }

    /**
     *  Close the connections that have not sent their type in time
     *  Each connection has a row in database: a client opening connections without using them must not keep them open
     */
    public function closeUntypedConnections(): void
    {
        $untypedConnections = [];

        foreach ($this->clients as $client) {
            if (!isset($this->connectionTypes[$client->resourceId]) and time() - ($this->connectedAt[$client->resourceId] ?? 0) > self::CONNECTION_TYPE_TIMEOUT) {
                $untypedConnections[] = $client;
            }
        }

        // Closed after the loop, as closing a connection detaches it from the clients list
        foreach ($untypedConnections as $client) {
            $this->log('[connection #' . $client->resourceId . '] No connection type received after ' . self::CONNECTION_TYPE_TIMEOUT . ' seconds, closing connection');
            $client->close();
        }
    }

    /**
     *  Close the connections of the host agents having the 'heartbeat' capability from which nothing has been received for
     *  too long: the connection has been lost without being closed (e.g. host powered off, network failure), the agent
     *  reconnects if it is still running
     */
    public function closeSilentHostConnections(): void
    {
        $silentConnections = [];

        foreach ($this->clients as $client) {
            if (!in_array('heartbeat', $this->capabilities[$client->resourceId] ?? [], true)) {
                continue;
            }

            if (time() - ($this->lastMessageAt[$client->resourceId] ?? 0) > self::HEARTBEAT_TIMEOUT) {
                $silentConnections[] = $client;
            }
        }

        // Closed after the loop, as closing a connection detaches it from the clients list
        foreach ($silentConnections as $client) {
            $this->log('[connection #' . $client->resourceId . '] Nothing received from the host for more than ' . self::HEARTBEAT_TIMEOUT . ' seconds, closing connection (connection lost)');
            $client->close();
        }
    }

    /**
     *  Return true if the Origin header of the connection request is the web interface:
     *  same host as the request (Host header, as used by the browser), or the configured FQDN
     */
    private function allowedOrigin(ConnectionInterface $conn): bool
    {
        // HTTP request of the connection, set by the WebSocket server
        $request = $conn->httpRequest ?? null;

        if (!$request instanceof \Psr\Http\Message\RequestInterface) {
            return false;
        }

        $originHost = parse_url($request->getHeaderLine('Origin'), PHP_URL_HOST);

        if (empty($originHost)) {
            return false;
        }

        $allowedHosts = [parse_url('http://' . $request->getHeaderLine('Host'), PHP_URL_HOST)];

        if (defined('WWW_HOSTNAME')) {
            $allowedHosts[] = WWW_HOSTNAME;
        }

        return in_array(strtolower($originHost), array_map('strtolower', array_filter($allowedHosts)), true);
    }

    /**
     *  On websocket connection error
     */
    public function onError(ConnectionInterface $conn, Exception $e): void
    {
        $this->logError('[connection #' . $conn->resourceId . '] An error occurred with connection: ' . $e->getMessage());
        $conn->close();
    }
}

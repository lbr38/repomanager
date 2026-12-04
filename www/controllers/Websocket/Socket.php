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

    protected $clients;

    // Opening time of each connection, and type of the connections that have sent it, by connection Id
    private array $connectedAt = [];
    private array $connectionTypes = [];

    /**
     *  Initialize socket
     *  Basically like a constructor but to avoid conflicts with the parent constructor
     */
    public function initialize()
    {
        // Initialize clients storage
        $this->clients = new \SplObjectStorage;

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
        // Reject oversized messages before decoding them
        if (strlen($message) > self::MAX_MESSAGE_SIZE) {
            $this->logError('[connection #' . $conn->resourceId . '] Websocket message is too large');
            $conn->close();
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
        if (!empty($message['response-to-request'])) {
            try {
                $hostProcessController = new \Controllers\Websocket\Host\Process();

                // If the host is trying to authenticate
                if (isset($message['response-to-request']['request']) and $message['response-to-request']['request'] == 'authenticate') {
                    $hostProcessController->authenticate($conn, $message);
                }

                // If the host is sending a response to a request, with a request Id
                if (isset($message['response-to-request']['request-id'])) {
                    // Reject responses from connections that have not authenticated yet
                    $hostId = $hostProcessController->getAuthenticatedWsHostId($conn->resourceId);

                    if ($hostId === null) {
                        throw new Exception('connection is not authenticated');
                    }

                    // Request Id must be a positive integer, reject anything else before it reaches the DB layer / filesystem
                    if (!ctype_digit((string) $message['response-to-request']['request-id'])) {
                        throw new Exception('invalid request Id');
                    }

                    $hostProcessController->responseFromRequestId($conn, $message, $hostId);
                }
            } catch (Throwable $e) {
                // Print, send an error message to the host and close connection
                if (isset($message['response-to-request']['request'])) {
                    $this->logError('[connection #' . $conn->resourceId . '] Error while processing host\'s response to request "' . $message['response-to-request']['request'] . '": ' . $e->getMessage());
                    $conn->send(json_encode(array('error' => 'error while processing response to request "' . $message['response-to-request']['request'] . '"')));
                } else if (isset($message['response-to-request']['request-id'])) {
                    $this->logError('[connection #' . $conn->resourceId . '] Error while processing host\'s response to request #' . $message['response-to-request']['request-id'] . ': ' . $e->getMessage());
                    $conn->send(json_encode(array('error' => 'error while processing response to request #' . $message['response-to-request']['request-id'])));
                }

                $this->log('[server] Closing connection #' . $conn->resourceId);
                $conn->close();
            }
        }
    }

    /**
     *  On websocket connection close
     */
    public function onClose(ConnectionInterface $conn): void
    {
        $this->clients->detach($conn);
        unset($this->connectedAt[$conn->resourceId], $this->connectionTypes[$conn->resourceId]);
        $this->log('[connection #' . $conn->resourceId . '] Connection closed');

        // Removing connection Id from database
        try {
            $this->deleteWsConnection($conn->resourceId);
        } catch (Exception $e) {
            $this->logError('[connection #' . $conn->resourceId . '] Error while removing connection from database: ' . $e->getMessage());
        }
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

<?php

namespace Controllers\Websocket;

use Controllers\Log\File as FileLog;

/**
 *  Composer autoload
 */
require ROOT . '/libs/vendor/autoload.php';

use Ratchet\Server\IoServer;
use Ratchet\Http\HttpServer;
use Ratchet\WebSocket\WsServer;

class WebsocketServer
{
    protected $model;
    protected $hostController;
    protected $layoutContainerReloadController;
    protected $hostProcessController;
    protected $logFile;
    protected $socket;

    public function __construct()
    {
        $this->model = new \Models\Websocket\WebsocketServer();
        $this->hostController = new \Controllers\Host\Host();
        $this->layoutContainerReloadController = new \Controllers\Layout\ContainerReload();
    }

    /**
     *  Run the websocket server
     */
    public function run(int $port)
    {
        $hostProcessController = new \Controllers\Websocket\Host\Process();
        $browserClientProcessController = new \Controllers\Websocket\BrowserClient\Process();

        $this->socket = new Socket();
        $this->socket->initialize();

        $server = IoServer::factory(
            new HttpServer(
                new WsServer(
                    $this->socket
                )
            ),
            $port,
            // Bind to loopback only: the service is only meant to be reached through the nginx reverse proxy
            '127.0.0.1'
        );

        /**
         *  Periodic timer to send requests to target hosts
         */
        $server->loop->addPeriodicTimer(2, function () use ($hostProcessController, $browserClientProcessController) {
            /**
             *  Process all browser clients reloads
             */
            $browserClientProcessController->reload($this->socket);

            /**
             *  Process all requests to send to hosts
             */
            $hostProcessController->requests($this->socket);

            /**
             *  Close the connections that have not sent their type in time
             */
            $this->socket->closeUntypedConnections();

            /**
             *  Close the connections of the host agents that have stopped sending their heartbeat (connection lost)
             */
            $this->socket->closeSilentHostConnections();
        });

        $this->log('Server successfully started on port ' . $port);
        $server->run();
    }

    /**
     *  Clean websocket connections from database
     */
    protected function cleanWsConnections()
    {
        $this->model->cleanWsConnections();
    }

    /**
     *  Add new websocket connection in database
     */
    public function newWsConnection(int $connectionId)
    {
        $this->model->newWsConnection($connectionId);
    }

    /**
     *  Set websocket connection type
     */
    public function setWsConnectionType(int $connectionId, string $type)
    {
        $this->model->setWsConnectionType($connectionId, $type);
    }

    /**
     *  Update websocket connection in database
     */
    public function updateWsConnection(int $connectionId, int $hostId, string $authenticated)
    {
        $this->model->updateWsConnection($connectionId, $hostId, $authenticated);
    }

    /**
     *  Return the host Id of an authenticated connection, or null if the connection is not authenticated
     */
    public function getAuthenticatedWsHostId(int $connectionId): null|int
    {
        return $this->model->getAuthenticatedWsHostId($connectionId);
    }

    /**
     *  Return all authenticated websocket connections from database
     */
    public function getAuthenticatedWsConnections()
    {
        return $this->model->getAuthenticatedWsConnections();
    }

    /**
     *  Return all websocket connections from database
     */
    public function getWsConnections(string $type = '')
    {
        return $this->model->getWsConnections($type);
    }

    /**
     *  Return websocket connection Id by host Id (the newest connection if the host has several)
     */
    public function getWsConnectionIdByHostId(int $hostId): null|int
    {
        return $this->model->getWsConnectionIdByHostId($hostId);
    }

    /**
     *  Return the Ids of all the websocket connections of a host, from the oldest to the newest
     */
    public function getWsConnectionIdsByHostId(int $hostId): array
    {
        return $this->model->getWsConnectionIdsByHostId($hostId);
    }

    /**
     *  Delete websocket connection from database
     */
    public function deleteWsConnection(int $connectionId): void
    {
        $this->model->deleteWsConnection($connectionId);
    }

    /**
     *  Broadcast a message to all clients
     */
    protected function broadcast($socket, $connectionType, array $message)
    {
        $this->log('[server] Broadcasting message to ' . $connectionType . ' clients: ' . print_r($message, true));

        /**
         *  Retrieve all browser-client connections
         */
        $connections = $this->getWsConnections('browser-client');

        /**
         *  Retrieve all socket connections
         */
        $socketConnections = $socket->getClients();

        foreach ($socketConnections as $socketConnection) {
            // Search in $connections subarrays if a Connection_id corresponds to the current resourceId
            $key = array_search($socketConnection->resourceId, array_column($connections, 'Connection_id'));

            if ($key !== false) {
                $this->log('[server] Message sent to connection #' . $socketConnection->resourceId);
                $socketConnection->send(json_encode($message));
            }
        }
    }

    /**
     *  Log a message to the service unit log file
     */
    protected function log($message)
    {
        FileLog::log(SERVICE_LOGS_DIR . '/wss/' . DATE_YMD . '-wss.log', $message);
    }

    /**
     *  Log an error message to the service unit log file
     */
    protected function logError($message)
    {
        FileLog::error(SERVICE_LOGS_DIR . '/wss/' . DATE_YMD . '-wss.log', $message);
    }
}

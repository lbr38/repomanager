<?php

define('ROOT', '/var/www/repomanager');

const HTTP_OK = 200;
const HTTP_BAD_REQUEST = 400;
const HTTP_FORBIDDEN = 403;
const HTTP_METHOD_NOT_ALLOWED = 405;

function response($responseCode, $message)
{
    header('Content-Type: application/json');
    http_response_code($responseCode);

    $response = [
        "response_code" => $responseCode,
        "message" => $message
    ];

    // An invalid character (e.g. in the output of a command) must not prevent the whole response from being sent
    echo json_encode($response, JSON_INVALID_UTF8_SUBSTITUTE);

    exit;
}

if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) and strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == "xmlhttprequest" and !empty($_POST['controller'])) {
    require_once(ROOT . "/controllers/Autoloader.php");
    new \Controllers\Autoloader();
    new \Controllers\App\Main();

    /**
     *  Get target controller
     */
    $controller = $_POST['controller'];

    /**
     *  Get target action
     */
    $action = $_POST['action'] ?? '';

    if (empty($action) or !is_string($action)) {
        response(HTTP_BAD_REQUEST, 'Unspecified action');
    }

    /**
     *  Controller name must only contain lowercase letters, numbers, hyphens and slashes (for subdirectories)
     *  Prevents path traversal (e.g. '../../') and the inclusion of any file outside the ajax controllers directory
     */
    if (!is_string($controller) or !preg_match('#^[a-z0-9-]+(/[a-z0-9-]+)*$#', $controller)) {
        response(HTTP_BAD_REQUEST, 'Bad controller.');
    }

    /**
     *  The hosts controllers (hosts pages) are refused while hosts management is disabled, as the hosts pages
     *  The hosts profiles controller is not concerned, the profiles are used by linupdate to configure the hosts repositories
     */
    if (MANAGE_HOSTS != 'true' and preg_match('#^hosts?(/|$)#', $controller)) {
        response(HTTP_FORBIDDEN, 'Hosts management is disabled');
    }

    /**
     *  Check if a controller file exists and is located inside the ajax controllers directory, then include it
     */
    $controllerFile = realpath(ROOT . '/controllers/ajax/' . $controller . '.php');

    if ($controllerFile === false or !str_starts_with($controllerFile, ROOT . '/controllers/ajax/')) {
        response(HTTP_BAD_REQUEST, 'Bad controller.');
    }

    include_once($controllerFile);
}

response(HTTP_METHOD_NOT_ALLOWED, 'Method not allowed');

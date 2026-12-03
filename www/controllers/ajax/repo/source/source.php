<?php
use Controllers\User\Permission\Repo as RepoPermission;
use Controllers\Exception\AppException;

/**
 *  Only users allowed to edit source repositories can modify them
 *  Predefined values can be retrieved by any user, they are used in tasks forms
 */
if (!str_starts_with($action, 'get-predefined') and !RepoPermission::allowedAction('edit-source')) {
    response(HTTP_BAD_REQUEST, 'You are not allowed to perform this action');
}

/**
 *  Add a new source repo
 */
if ($_POST['action'] == 'new' and !empty($_POST['params'])) {
    $mysource = new \Controllers\Repo\Source\Source();

    try {
        $mysource->new('manual', $_POST['params']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Source repository added');
}

/**
 *  Edit a source repo
 */
if ($_POST['action'] == 'edit' and !empty($_POST['id']) and !empty($_POST['params'])) {
    $mysource = new \Controllers\Repo\Source\Source();

    try {
        $mysource->edit($_POST['id'], $_POST['params']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Source repository edited');
}

/**
 *  Delete a source repo
 */
if ($_POST['action'] == 'delete' and !empty($_POST['id'])) {
    $mysource = new \Controllers\Repo\Source\Source();

    try {
        $mysource->delete($_POST['id']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    $count = count($_POST['id']);

    response(HTTP_OK, $count > 1 ? $count . ' source repositories deleted' : 'Source repository deleted');
}

/**
 *  Import source repositories lists, each one entirely or not at all
 *  The result of each list is returned (number of source repositories imported, or the errors), the errors are displayed in the panel
 */
if ($_POST['action'] == 'import' and !empty($_POST['list'])) {
    if (!is_array($_POST['list'])) {
        response(HTTP_BAD_REQUEST, 'Invalid list');
    }

    $mysource = new \Controllers\Repo\Source\Source();
    $results = [];
    $imported = 0;
    $failed = 0;

    foreach ($_POST['list'] as $list) {
        $result = ['list' => is_string($list) ? $list : '', 'imported' => 0, 'errors' => []];

        try {
            if (!is_string($list)) {
                throw new Exception('Invalid list name');
            }

            $result['imported'] = $mysource->importList($list);
            $imported += $result['imported'];
        } catch (AppException $e) {
            $result['errors'] = $e->getDetails() ?: [$e->getMessage()];
            $failed++;
        } catch (Exception $e) {
            $result['errors'] = [$e->getMessage()];
            $failed++;
        } catch (Throwable $e) {
            // Unexpected error (bug): reported with the list instead of an empty response, details in the web interface logs
            (new \Controllers\Log\Log())->log('error', 'Source repositories', 'Unexpected error while importing source repositories list ' . $result['list'], $e->getMessage() . PHP_EOL . $e->getTraceAsString());
            $result['errors'] = ['Unexpected error: ' . htmlspecialchars($e->getMessage()) . ' (see the logs of Repomanager)'];
            $failed++;
        }

        $results[] = $result;
    }

    $message = $imported . ' source ' . ($imported > 1 ? 'repositories' : 'repository') . ' imported';

    if ($failed > 0) {
        $message = $failed . ' list' . ($failed > 1 ? 's' : '') . ' could not be imported' . ($imported > 0 ? ', ' . $message . ' from the other lists' : '');
    }

    response($failed > 0 ? HTTP_BAD_REQUEST : HTTP_OK, ['message' => $message, 'imported' => $imported, 'results' => $results]);
}

/**
 *  Upload a custom source repositories list: it is checked, then saved with the custom lists
 *  If it is invalid, nothing is saved and all its errors are returned, to be displayed in the panel
 */
if ($_POST['action'] == 'upload-list') {
    $file = $_FILES['list'] ?? null;
    $fileName = is_array($file) && is_string($file['name'] ?? null) ? htmlspecialchars(basename($file['name'])) : 'The file';

    try {
        $result = (new \Controllers\Repo\Source\Lists())->upload($file);
    } catch (AppException $e) {
        response(HTTP_BAD_REQUEST, ['title' => $fileName . ' was not added: fix the following errors and upload it again', 'errors' => $e->getDetails() ?: [$e->getMessage()]]);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, ['title' => $fileName . ' was not added', 'errors' => [$e->getMessage()]]);
    } catch (Throwable $e) {
        // Unexpected error (bug): reported instead of an empty response, details in the web interface logs
        (new \Controllers\Log\Log())->log('error', 'Source repositories', 'Unexpected error while uploading source repositories list ' . $fileName, $e->getMessage() . PHP_EOL . $e->getTraceAsString());
        response(HTTP_BAD_REQUEST, ['title' => $fileName . ' was not added', 'errors' => ['Unexpected error: ' . htmlspecialchars($e->getMessage()) . ' (see the logs of Repomanager)']]);
    }

    $list = $result['list'];
    $count = $list['count'] . ' source ' . ($list['count'] > 1 ? 'repositories' : 'repository');

    response(HTTP_OK, [
        'message' => htmlspecialchars($list['path']) . ($result['replaced'] ? ' replaced' : ' added') . ' (' . $count . '), ready to import',
        'list' => $list['name']
    ]);
}

/**
 *  Delete a custom source repositories list
 */
if ($_POST['action'] == 'delete-list' and !empty($_POST['path'])) {
    try {
        (new \Controllers\Repo\Source\Lists())->delete($_POST['path']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'List deleted');
}

/**
 *  Delete GPG keys from the trusted keyring (signing keys panel)
 */
if ($_POST['action'] == 'delete-gpgkey' and !empty($_POST['id'])) {
    $myGpg = new \Controllers\Gpg();

    try {
        $myGpg->delete($_POST['id']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'GPG key(s) deleted');
}

response(HTTP_BAD_REQUEST, 'Invalid action');

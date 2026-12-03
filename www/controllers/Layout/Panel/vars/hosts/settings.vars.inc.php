<?php
use \Controllers\User\Permission\Host as HostPermission;
use \Controllers\Host\Host;

// Check if session is valid
if (empty($_SESSION['id'])) {
    throw new Exception('Session id is empty.');
}

// Get user preferences (display settings, available to every user)
$preferences = (new \Controllers\User\Preference\Preference())->get($_SESSION['id']);

// Get hosts compliance settings, only for users allowed to edit them
$editSettings = HostPermission::allowedAction('edit-settings');

if ($editSettings) {
    $hostController = new Host();
    $settings = $hostController->getSettings();
    unset($hostController);
}

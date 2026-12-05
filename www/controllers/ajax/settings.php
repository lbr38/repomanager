<?php

/**
 *  Send a test email
 */
if ($action == "sendTestEmail") {
    // Only administrators can send a test email (settings tab)
    if (!IS_ADMIN) {
        response(HTTP_FORBIDDEN, 'You are not allowed to execute this action.');
    }

    try {
        new \Controllers\Mail(implode(',', EMAIL_RECIPIENT), 'Test email', \Controllers\Mail::render('test'), __SERVER_PROTOCOL__ . '://' . WWW_HOSTNAME, 'Open Repomanager');
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Email sent');
}

/**
 *  Apply settings
 */
if ($action == "applySettings" and !empty($_POST['settings_params'])) {
    $mysettings = new \Controllers\Settings();

    try {
        $mysettings->apply(json_decode($_POST['settings_params'], true, 512, JSON_THROW_ON_ERROR));
    } catch (JsonException $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Settings have been saved');
}

response(HTTP_BAD_REQUEST, 'Invalid action');

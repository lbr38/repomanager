<?php

namespace Controllers;

use Exception;
use JsonException;
use Controllers\Utils\Validate;

class Notification
{
    private $model;

    public function __construct()
    {
        $this->model = new \Models\Notification();
    }

    /**
     *  Retrieve all notifications from github
     */
    public function retrieve(): void
    {
        $notifications = file_get_contents('https://raw.githubusercontent.com/lbr38/repomanager/main/notifications/notifications.json');

        if ($notifications === false) {
            throw new Exception('Unable to retrieve notifications from Github. Resource may be temporarily unavailable.');
        }

        try {
            $notifications = json_decode($notifications, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Unable to decode notifications JSON data: ' . $e->getMessage());
        }

        if (!empty($notifications)) {
            foreach ($notifications as $id => $notification) {
                $title = Validate::string($notification['title']);
                $message = Validate::string($notification['message']);

                // Audience: 'all' (default) or 'admin' (only visible to administrators)
                $audience = 'all';

                if (isset($notification['audience']) and $notification['audience'] === 'admin') {
                    $audience = 'admin';
                }

                // Insert notification in database if not already exists
                if (!$this->exists($id)) {
                    $this->add($id, $title, $message, $audience);
                }
            }
        }
    }

    /**
     *  Get all notifications
     */
    public function get()
    {
        return $this->model->get();
    }

    /**
     *  Get unread notifications for the specified user
     *  Admin only notifications are excluded if the user is not an admin
     */
    public function getUnread(int $userId, bool $isAdmin) : array
    {
        return $this->model->getUnread($userId, $isAdmin);
    }

    /**
     *  Add a notification
     */
    public function add(string $id, string $title, string $message, string $audience = 'all') : void
    {
        if (!in_array($audience, ['all', 'admin'])) {
            throw new Exception('Invalid notification audience');
        }

        $this->model->add($id, $title, $message, $audience);
    }

    /**
     *  Mark a notification as read for the specified user
     */
    public function acquit(string $id, int $userId, bool $isAdmin) : void
    {
        if (!is_numeric($id)) {
            throw new Exception('Invalid notification id');
        }

        $audience = $this->model->getAudience($id);

        // A user cannot acquit a notification that is not visible to them
        if ($audience === null or ($audience === 'admin' and !$isAdmin)) {
            throw new Exception('Invalid notification id');
        }

        $this->model->acquit($id, $userId);
    }

    /**
     *  Check if a notification exists
     */
    public function exists(string $id)
    {
        return $this->model->exists($id);
    }
}

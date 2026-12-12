<?php

namespace Models;

use Exception;
use Controllers\Database\Log as DbLog;

class Notification extends Model
{
    public function __construct()
    {
        $this->getConnection('main');
    }

    /**
     *  Get all notifications
     */
    public function get()
    {
        $notifications = [];

        try {
            $result = $this->db->query("SELECT * FROM notifications");
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $notifications[] = $row;
        }

        return $notifications;
    }

    /**
     *  Get unread notifications for the specified user
     *  Admin only notifications are excluded if the user is not an admin
     */
    public function getUnread(int $userId, bool $isAdmin) : array
    {
        $notifications = [];

        try {
            $query = "SELECT Id, Title, Message FROM notifications
            WHERE Id NOT IN (SELECT Id_notification FROM notifications_read WHERE Id_user = :userId)";

            if (!$isAdmin) {
                $query .= " AND Audience = 'all'";
            }

            $stmt = $this->db->prepare($query);
            $stmt->bindValue(':userId', $userId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $notifications[] = $row;
        }

        return $notifications;
    }

    /**
     *  Add a notification
     */
    public function add(string $id, string $title, string $message, string $audience) : void
    {
        try {
            $stmt = $this->db->prepare("INSERT INTO notifications ('Id_notification', 'Title', 'Message', 'Audience') VALUES (:id, :title, :message, :audience)");
            $stmt->bindValue(':id', $id);
            $stmt->bindValue(':title', $title);
            $stmt->bindValue(':message', $message);
            $stmt->bindValue(':audience', $audience);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Mark a notification as read for the specified user
     */
    public function acquit(int $id, int $userId) : void
    {
        try {
            $stmt = $this->db->prepare("INSERT OR IGNORE INTO notifications_read ('Id_notification', 'Id_user') VALUES (:id, :userId)");
            $stmt->bindValue(':id', $id);
            $stmt->bindValue(':userId', $userId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Return the audience of a notification (all, admin), or null if the notification does not exist
     */
    public function getAudience(int $id) : string|null
    {
        try {
            $stmt = $this->db->prepare("SELECT Audience FROM notifications WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        $row = $result->fetchArray(SQLITE3_ASSOC);

        if (empty($row)) {
            return null;
        }

        return $row['Audience'];
    }

    /**
     *  Check if a notification exists
     */
    public function exists(string $id)
    {
        try {
            $stmt = $this->db->prepare("SELECT Id FROM notifications WHERE Id_notification = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        if ($this->db->isempty($result)) {
            return false;
        }

        return true;
    }
}

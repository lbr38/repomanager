<?php

namespace Models\User;

use Exception;
use Controllers\Database\Log as DbLog;

class User extends \Models\Model
{
    public function __construct()
    {
        $this->getConnection('main');
    }

    /**
     *  Return user informations
     */
    public function get(int $id) : array
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT users.Id as userId, users.Username, users.Api_key, users.First_name, users.Last_name, users.Email, user_role.Name as Role_name
            FROM users JOIN user_role ON users.Role = user_role.Id
            WHERE users.Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row;
        }

        return $data;
    }

    /**
     *  Return user role and hashed password, or null if the user does not exist
     */
    public function getCredentials(int $id) : array|null
    {
        $data = null;

        try {
            $stmt = $this->db->prepare("SELECT users.Password, user_role.Name as Role_name
            FROM users JOIN user_role ON users.Role = user_role.Id
            WHERE users.Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row;
        }

        return $data;
    }

    /**
     *  Return users list from database
     */
    public function getUsers() : array
    {
        $users = [];

        try {
            $result = $this->db->query("SELECT users.Id, users.Username, users.Api_key, users.First_name, users.Last_name, users.Email, users.Type, user_role.Name as Role_name FROM users JOIN user_role ON users.Role = user_role.Id ORDER BY Username ASC");
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $users[] = $row;
        }

        return $users;
    }

    /**
     *  Get all users email from database
     *  Users without email (e.g. the default admin account) are ignored: an empty value would be offered as a recipient, and select2
     *  selects it when the recipients field is cleared, so the scheduling would be refused ('Invalid recipient email')
     */
    public function getEmails() : array
    {
        $emails = [];

        try {
            $result = $this->db->query("SELECT Email FROM users WHERE Email IS NOT NULL AND Email != ''");
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $emails[] = $row['Email'];
        }

        return $emails;
    }

    /**
     *  Get user Id by username and type (optional)
     */
    public function getIdByUsername(string $username, string|null $type) : int|null
    {
        $data = null;

        try {
            $query = "SELECT Id FROM users WHERE Username = :username";

            // If a type is specified, add it to the query
            if (!empty($type)) {
                $query .= " AND Type = :type";
            }

            $stmt = $this->db->prepare($query);
            $stmt->bindValue(':username', $username);
            $stmt->bindValue(':type', $type);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row['Id'];
        }

        return $data;
    }

    /**
     *  Get username by user Id
     */
    public function getUsernameById(string $id) : string
    {
        $username = '';

        try {
            $stmt = $this->db->prepare("SELECT Username FROM users WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $username = $row['Username'];
        }

        return $username;
    }

    /**
     *  Get role by user Id
     */
    public function getRoleById(string $id) : string
    {
        $data = '';

        try {
            $stmt = $this->db->prepare("SELECT Role FROM users WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row['Role'];
        }

        return $data;
    }

    /**
     *  Return specified user hashed password from db
     */
    public function getHashedPasswordFromDb(int $id) : string
    {
        $data = '';

        try {
            $stmt = $this->db->prepare("SELECT Password FROM users WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row['Password'];
        }

        return $data;
    }

    /**
     *  Return true if user exists in database
     */
    public function exists(string $username, string $type = ''): bool
    {
        try {
            $query = "SELECT * FROM users WHERE Username = :username";

            if (!empty($type)) {
                $query .= " AND Type = :type";
            }

            $stmt = $this->db->prepare($query);
            $stmt->bindValue(':username', $username);

            if (!empty($type)) {
                $stmt->bindValue(':type', $type);
            }
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        if ($this->db->isempty($result) === true) {
            return false;
        }

        return true;
    }

    /**
     *  Return true if user Id exists in database
     */
    public function existsId(int $id) : bool
    {
        try {
            $stmt = $this->db->prepare("SELECT Id FROM users WHERE Id = :id");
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

    /**
     *  Update user API key in database
     */
    public function updateApiKey(string $username, string $apiKey) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE users SET Api_key = :apikey WHERE Username = :username");
            $stmt->bindValue(':username', $username);
            $stmt->bindValue(':apikey', $apiKey);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update user API key in database, by user Id
     */
    public function updateApiKeyById(int $id, string $apiKey) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE users SET Api_key = :apikey WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $stmt->bindValue(':apikey', $apiKey);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update user password in database
     */
    public function updatePassword(int $id, string $hashedPassword) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE users SET Password = :password WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $stmt->bindValue(':password', $hashedPassword);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }
}

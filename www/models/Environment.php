<?php

namespace Models;

use Exception;
use Controllers\Database\Log as DbLog;

class Environment extends Model
{
    public function __construct()
    {
        /**
         *  Open database
         */
        $this->getConnection('main');
    }

    /**
     *  Return all environments name
     */
    public function getAllByName(): array
    {
        $data = [];

        $result = $this->db->query("SELECT Name FROM env");

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row['Name'];
        }

        return $data;
    }

    /**
     *  Add new environment in database
     */
    public function add(string $name, string $color, string $protected): void
    {
        try {
            $stmt = $this->db->prepare("INSERT INTO env (Name, Color, Protected) VALUES (:name, :color, :protected)");
            $stmt->bindValue(':name', $name);
            $stmt->bindValue(':color', $color);
            $stmt->bindValue(':protected', $protected);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Delete env from database
     */
    public function delete(int $id): void
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM env WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Set the protected state of an environment
     */
    public function setProtected(int $id, string $protected): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE env SET Protected = :protected WHERE Id = :id");
            $stmt->bindValue(':protected', $protected);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Return the name of an environment by its Id
     */
    public function getNameById(int $id): string
    {
        try {
            $stmt = $this->db->prepare("SELECT Name FROM env WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        $name = '';

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $name = $row['Name'];
        }

        return $name;
    }

    /**
     *  Replace all environments in a single transaction: the list is never read empty or incomplete, and the previous one
     *  is kept on error
     */
    public function replaceAll(array $envs): void
    {
        try {
            $this->beginTransaction();
            $this->db->exec("DELETE FROM env");

            $stmt = $this->db->prepare("INSERT INTO env (Name, Color, Protected) VALUES (:name, :color, :protected)");

            foreach ($envs as $env) {
                $stmt->bindValue(':name', $env['name']);
                $stmt->bindValue(':color', $env['color']);
                $stmt->bindValue(':protected', $env['protected']);
                $stmt->execute();
                $stmt->reset();
            }

            $this->commit();
        } catch (Exception $e) {
            $this->rollback();
            DbLog::error($e);
        }
    }

    /**
     *  List all environments
     */
    public function listAll(): array
    {
        $data = [];

        $result = $this->db->query("SELECT * FROM env");

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row;
        }

        return $data;
    }

    /**
     *  Return the list of protected environments
     */
    public function getProtected(): array
    {
        $data = [];

        $result = $this->db->query("SELECT Name FROM env WHERE Protected = 'true'");

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row['Name'];
        }

        return $data;
    }

    /**
     *  List default environment
     */
    public function default(): string
    {
        $default = '';

        $result = $this->db->query("SELECT Name FROM env LIMIT 1");

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $default = $row['Name'];
        }

        return $default;
    }

    /**
     *  List last environment name
     */
    public function last()
    {
        $last = '';

        $result = $this->db->query("SELECT Id, Name FROM env ORDER BY Id DESC LIMIT 1");

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $last = $row['Name'];
        }

        return $last;
    }

    /**
     *  Return true if env Id exists in database
     */
    public function existsId(int $id): bool
    {
        try {
            $stmt = $this->db->prepare("SELECT Id FROM env WHERE Id = :id");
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
     *  Return true if env exists in database
     */
    public function exists(string $name): bool
    {
        try {
            $stmt = $this->db->prepare("SELECT Id FROM env WHERE Name = :env");
            $stmt->bindValue(':env', $name);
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

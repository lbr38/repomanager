<?php

namespace Models;

abstract class Model
{
    protected $db;
    // protected $dedicatedDb;

    /**
     *  Open a new connection to the database
     */
    public function getConnection(string $database, int|null $databaseId = null)
    {
        $this->db = new Connection($database, $databaseId);
    }

    /**
     *  Return the Id of the last inserted row in the database
     */
    public function getLastInsertRowID()
    {
        return $this->db->lastInsertRowID();
    }

    /**
     *  Use the connection of another model of the same database: the changes of both are then part of the same transaction
     */
    public function useConnection(Model $model): void
    {
        $this->db = $model->db;
    }

    /**
     *  Start a transaction: the next changes are saved all together by commit(), or none of them (see rollback())
     *  Another process writing in the database waits for the end of the transaction, before reading what it is about to change
     */
    public function beginTransaction(): void
    {
        $this->db->exec("BEGIN IMMEDIATE TRANSACTION");
    }

    /**
     *  Save the changes of the transaction
     */
    public function commit(): void
    {
        $this->db->exec("COMMIT");
    }

    /**
     *  Cancel the changes of the transaction
     */
    public function rollback(): void
    {
        try {
            $this->db->exec("ROLLBACK");
        } catch (\Exception) {
            // No transaction to roll back (e.g. already rolled back by SQLite on error)
        }
    }

    public function closeConnection()
    {
        if (!is_null($this->db)) {
            $this->db->close();
        }
    }
}

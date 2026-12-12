<?php

namespace Models\Host\Package;

use Controllers\Database\Log as DbLog;
use Exception;

class Event extends \Models\Model
{
    public function __construct(int $hostId)
    {
        // Open database
        $this->getConnection('host', $hostId);
    }

    /**
     *  Get event by its ID
     */
    public function get(int $id) : array
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT * FROM events WHERE Id = :id");
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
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
     *  Get list of all events date
     */
    public function getDates(bool $withOffset, int $offset) : array
    {
        $data = [];

        try {
            $query = "SELECT DISTINCT Date FROM events ORDER BY Date DESC";

            // Add offset if needed
            if ($withOffset === true) {
                $query .= " LIMIT 10 OFFSET :offset";
            }

            $stmt = $this->db->prepare($query);
            $stmt->bindValue(':offset', $offset, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row['Date'];
        }

        return $data;
    }

    /**
     *  Retrieve informations about all actions performed on host packages (install, update, remove...)
     *  It is possible to add an offset to the request
     */
    public function getHistory(bool $withOffset, int $offset) : array
    {
        $data = [];

        try {
            $query = "SELECT * FROM events ORDER BY Date DESC, Time DESC";

            /**
             *  Add offset if needed
             */
            if ($withOffset === true) {
                $query .= " LIMIT 10 OFFSET :offset";
            }

            /**
             *  Prepare query
             */
            $stmt = $this->db->prepare($query);
            $stmt->bindValue(':offset', $offset, SQLITE3_INTEGER);

            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            /**
             *  Add a column Event_type to the result to define that it is an 'event'. Will be useful when displaying data.
             */
            $row['Event_type'] = 'event';
            $data[] = $row;
        }

        return $data;
    }

    /**
     *  Add a new event in database
     */
    public function add(string $dateStart, string $dateEnd, string $timeStart, string $timeEnd, string $command) : void
    {
        try {
            $stmt = $this->db->prepare("INSERT INTO events ('Date', 'Date_end', 'Time', 'Time_end', 'Command', 'Status') VALUES (:date_start, :date_end, :time_start, :time_end, :command, 'done')");
            $stmt->bindValue(':date_start', $dateStart);
            $stmt->bindValue(':date_end', $dateEnd);
            $stmt->bindValue(':time_start', $timeStart);
            $stmt->bindValue(':time_end', $timeEnd);
            $stmt->bindValue(':command', $command);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Return true if event exists
     */
    public function exists(int $id) : bool
    {
        try {
            $stmt = $this->db->prepare("SELECT Id FROM events WHERE Id = :id");
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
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
     *  Return true if an event exists at the specified date and time
     */
    public function existsByDateTime(string $dateStart, string $timeStart) : bool
    {
        try {
            $stmt = $this->db->prepare("SELECT Id FROM events WHERE Date = :date_start and Time = :time_start");
            $stmt->bindValue(':date_start', $dateStart);
            $stmt->bindValue(':time_start', $timeStart);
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
     *  Return the start date and time of the last event added (Date and Time columns), an empty array if none
     */
    public function getLatest() : array
    {
        try {
            $result = $this->db->query("SELECT Date, Time FROM events ORDER BY Id DESC LIMIT 1");
        } catch (Exception $e) {
            DbLog::error($e);
        }

        $row = $result->fetchArray(SQLITE3_ASSOC);

        if ($row === false) {
            return [];
        }

        return $row;
    }

    /**
     *  Return the last insert row ID in the dedicated database for a host
     */
    public function getHostLastInsertRowID()
    {
        return $this->db->lastInsertRowID();
    }
}

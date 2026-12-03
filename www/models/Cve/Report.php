<?php

namespace Models\Cve;

use Exception;

/**
 *  History of the vulnerabilities of the hosts, recorded every day for the vulnerability report and the history charts of the
 *  vulnerabilities page (see Controllers\Cve\Scan\Report)
 */
class Report extends \Models\Model
{
    public function __construct()
    {
        // Open database
        $this->getConnection('cve');
    }

    /**
     *  Return true if the vulnerabilities have been recorded on this date
     */
    public function recorded(string $date) : bool
    {
        $stmt = $this->db->prepare("SELECT Date FROM history WHERE Date = :date");
        $stmt->bindValue(':date', $date);

        return $stmt->execute()->fetchArray(SQLITE3_ASSOC) !== false;
    }

    /**
     *  Return the record a report of a date is compared with: the last record on or before a target date (the day before for a daily
     *  report, the same day of the previous week for a weekly one), or else the first record before the date of the report (history
     *  shorter than the period of the report, e.g. weekly report enabled a few days after the scan). The vulnerabilities of all the
     *  hosts are those of the history table, those of each host are in Hosts_history by host Id (see the hosts_history table)
     *  Empty if there is no record before the date of the report
     */
    public function getComparedRecord(string $date, string $target) : array
    {
        $stmt = $this->db->prepare("SELECT * FROM history WHERE Date <= :target ORDER BY Date DESC LIMIT 1");
        $stmt->bindValue(':target', $target);
        $record = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

        if ($record === false) {
            $stmt = $this->db->prepare("SELECT * FROM history WHERE Date < :date ORDER BY Date ASC LIMIT 1");
            $stmt->bindValue(':date', $date);
            $record = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        }

        if ($record === false) {
            return [];
        }

        $record['Hosts_history'] = [];
        $stmt = $this->db->prepare("SELECT * FROM hosts_history WHERE Date = :date");
        $stmt->bindValue(':date', $record['Date']);
        $result = $stmt->execute();

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $record['Hosts_history'][(int) $row['Host_id']] = $row;
        }

        return $record;
    }

    /**
     *  Return the records of the vulnerabilities of all the hosts taken over a period (dates and times as 'Y-m-d H:i:s'), oldest first
     */
    public function getHistory(string $start, string $end) : array
    {
        $records = [];
        $stmt = $this->db->prepare("SELECT * FROM history WHERE Date || ' ' || Time BETWEEN :start AND :end ORDER BY Date ASC");
        $stmt->bindValue(':start', $start);
        $stmt->bindValue(':end', $end);
        $result = $stmt->execute();

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $records[] = $row;
        }

        return $records;
    }

    /**
     *  Return the number of records of the vulnerabilities of all the hosts (one a day)
     */
    public function countRecords() : int
    {
        return (int) $this->db->querySingle("SELECT COUNT(*) FROM history");
    }

    /**
     *  Record the vulnerabilities of all the hosts (Hosts, Vulnerable_hosts and the columns of the history table) and of each host
     *  scanned (by host Id, columns of the hosts_history table) on a date, and delete the records older than a date
     */
    public function record(string $date, string $time, array $summary, array $hosts, string $deleteBefore) : void
    {
        $this->db->exec("BEGIN IMMEDIATE TRANSACTION");

        try {
            $stmt = $this->db->prepare("INSERT OR REPLACE INTO history (Date, Time, Hosts, Vulnerable_hosts, Critical, High, Medium, Low, Unknown, Fixable)
                                        VALUES (:date, :time, :hosts, :vulnerableHosts, :critical, :high, :medium, :low, :unknown, :fixable)");
            $stmt->bindValue(':date', $date);
            $stmt->bindValue(':time', $time);
            $stmt->bindValue(':hosts', $summary['Hosts']);
            $stmt->bindValue(':vulnerableHosts', $summary['Vulnerable_hosts']);
            $stmt->bindValue(':critical', $summary['Critical']);
            $stmt->bindValue(':high', $summary['High']);
            $stmt->bindValue(':medium', $summary['Medium']);
            $stmt->bindValue(':low', $summary['Low']);
            $stmt->bindValue(':unknown', $summary['Unknown']);
            $stmt->bindValue(':fixable', $summary['Fixable']);
            $stmt->execute();

            $stmt = $this->db->prepare("INSERT OR REPLACE INTO hosts_history (Date, Host_id, Critical, High, Medium, Low, Unknown, Fixable)
                                        VALUES (:date, :hostId, :critical, :high, :medium, :low, :unknown, :fixable)");

            foreach ($hosts as $hostId => $host) {
                $stmt->bindValue(':date', $date);
                $stmt->bindValue(':hostId', $hostId);
                $stmt->bindValue(':critical', $host['Critical']);
                $stmt->bindValue(':high', $host['High']);
                $stmt->bindValue(':medium', $host['Medium']);
                $stmt->bindValue(':low', $host['Low']);
                $stmt->bindValue(':unknown', $host['Unknown']);
                $stmt->bindValue(':fixable', $host['Fixable']);
                $stmt->execute();
                $stmt->reset();
            }

            foreach (['history', 'hosts_history'] as $table) {
                $stmt = $this->db->prepare("DELETE FROM " . $table . " WHERE Date < :date");
                $stmt->bindValue(':date', $deleteBefore);
                $stmt->execute();
            }

            $this->db->exec("COMMIT");
        } catch (Exception $e) {
            $this->db->exec("ROLLBACK");
            throw $e;
        }
    }
}

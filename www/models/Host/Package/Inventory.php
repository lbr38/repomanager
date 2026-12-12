<?php

namespace Models\Host\Package;

use Controllers\Database\Log as DbLog;
use Exception;

class Inventory extends \Models\Model
{
    public function __construct(int $hostId)
    {
        // Open database
        $this->getConnection('host', $hostId);
    }

    /**
     *  Replace the inventory and its information in a single transaction: the previous inventory is kept on error
     */
    public function replace(array $packages, string $format) : void
    {
        try {
            $this->db->exec("BEGIN IMMEDIATE TRANSACTION");
            $this->db->exec("DELETE FROM packages_inventory");

            $stmt = $this->db->prepare("INSERT INTO packages_inventory (Name, Arch, Version, Source_name, Source_version, Maintainer, Vendor, Modularity_label) VALUES (:name, :arch, :version, :source_name, :source_version, :maintainer, :vendor, :modularity_label)");

            foreach ($packages as $package) {
                $stmt->bindValue(':name', $package['name']);
                $stmt->bindValue(':arch', $package['arch']);
                $stmt->bindValue(':version', $package['version']);
                $stmt->bindValue(':source_name', $package['source_name']);
                $stmt->bindValue(':source_version', $package['source_version']);
                $stmt->bindValue(':maintainer', $package['maintainer']);
                $stmt->bindValue(':vendor', $package['vendor']);
                $stmt->bindValue(':modularity_label', $package['modularity_label']);
                $stmt->execute();
                $stmt->reset();
            }

            $this->db->exec("DELETE FROM packages_inventory_info");

            $stmt = $this->db->prepare("INSERT INTO packages_inventory_info (Format, Date, Time) VALUES (:format, :date, :time)");
            $stmt->bindValue(':format', $format);
            $stmt->bindValue(':date', date('Y-m-d'));
            $stmt->bindValue(':time', date('H:i:s'));
            $stmt->execute();

            $this->db->exec("COMMIT");
        } catch (Exception $e) {
            try {
                $this->db->exec("ROLLBACK");
            } catch (Exception) {
                // No transaction to roll back (BEGIN failed)
            }

            DbLog::error($e);

            throw new Exception('could not save the packages inventory');
        }
    }

    /**
     *  Return the information of the current inventory (Format, Date, Time), empty if no inventory has been received
     */
    public function getInfo() : array
    {
        $data = [];

        try {
            $result = $this->db->query("SELECT Format, Date, Time FROM packages_inventory_info");
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row;
        }

        return $data;
    }

    /**
     *  Return the packages of the current inventory, sorted by name
     */
    public function get() : array
    {
        $data = [];

        try {
            $result = $this->db->query("SELECT * FROM packages_inventory ORDER BY Name, Arch, Version");
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row;
        }

        return $data;
    }
}

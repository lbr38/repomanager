<?php

namespace Models\Host;

use Controllers\Database\Log as DbLog;
use Exception;

class Update extends \Models\Model
{
    public function __construct()
    {
        $this->getConnection('hosts');
    }

    /**
     *  Update hostname in database
     */
    public function updateHostname(int $id, string $hostname) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Hostname = :hostname WHERE Id = :id");
            $stmt->bindValue(':hostname', $hostname);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update OS in database
     */
    public function updateOS(int $id, string $os) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Os = :os WHERE Id = :id");
            $stmt->bindValue(':os', $os);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update the os-release fields (JSON) in database
     */
    public function updateOsRelease(int $id, string|null $osRelease) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Os_release = :os_release WHERE Id = :id");
            $stmt->bindValue(':os_release', $osRelease);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update OS version in database
     */
    public function updateOsVersion(int $id, string $osVersion) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Os_version = :os_version WHERE Id = :id");
            $stmt->bindValue(':os_version', $osVersion);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update OS family in database
     */
    public function updateOsFamily(int $id, string $osFamily) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Os_family = :os_family WHERE Id = :id");
            $stmt->bindValue(':os_family', $osFamily);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update virtualization type in database
     */
    public function updateType(int $id, string $type) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Type = :type WHERE Id = :id");
            $stmt->bindValue(':type', $type);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update CPU in database
     */
    public function updateCpu(int $id, string $cpu) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Cpu = :cpu WHERE Id = :id");
            $stmt->bindValue(':cpu', $cpu);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update RAM in database
     */
    public function updateRam(int $id, string $ram) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Ram = :ram WHERE Id = :id");
            $stmt->bindValue(':ram', $ram);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update network in database
     */
    public function updateNetwork(int $id, string $network) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Network = :network WHERE Id = :id");
            $stmt->bindValue(':network', $network);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update IP in database
     */
    public function updateIp(int $id, string $ip) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Ip = :ip WHERE Id = :id");
            $stmt->bindValue(':ip', $ip);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update public IP in database
     */
    public function updatePublicIp(int $id, string $ip) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Public_ip = :ip WHERE Id = :id");
            $stmt->bindValue(':ip', $ip);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update kernel version in database
     */
    public function updateKernel(int $id, string $kernel) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Kernel = :kernel WHERE Id = :id");
            $stmt->bindValue(':kernel', $kernel);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update arch in database
     */
    public function updateArch(int $id, string $arch) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Arch = :arch WHERE Id = :id");
            $stmt->bindValue(':arch', $arch);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update profile in database
     */
    public function updateProfile(int $id, string $profile) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Profile = :profile WHERE Id = :id");
            $stmt->bindValue(':profile', $profile);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update environment in database
     */
    public function updateEnv(int $id, string $env) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Env = :env WHERE Id = :id");
            $stmt->bindValue(':env', $env);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update agent status in database
     */
    public function updateAgentStatus(int $id, string $status) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Online_status = :onlineStatus, Online_status_date = :onlineStatusDate, Online_status_time = :OnlineStatusTime WHERE Id = :id");
            $stmt->bindValue(':onlineStatus', $status);
            $stmt->bindValue(':onlineStatusDate', date('Y-m-d'));
            $stmt->bindValue(':OnlineStatusTime', date('H:i:s'));
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update agent version in database
     */
    public function updateAgentVersion(int $id, string $version) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Agent_version = :version WHERE Id = :id");
            $stmt->bindValue(':version', $version);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update host's reboot required status in database
     */
    public function updateRebootRequired(int $id, string $status) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Reboot_required = :reboot WHERE Id = :id");
            $stmt->bindValue(':reboot', $status);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update host's uptime in database
     */
    public function updateUptime(int $id, float $uptime) : void
    {
        try {
            $stmt = $this->db->prepare("UPDATE hosts SET Uptime = :uptime WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $stmt->bindValue(':uptime', $uptime);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }
}

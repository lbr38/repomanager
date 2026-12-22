<?php

namespace Controllers\System\Monitoring;

use Exception;

class Monitoring
{
    private $model;

    public function __construct()
    {
        $this->model = new \Models\System\Monitoring\Monitoring();
    }

    /**
     *  Get monitoring data between two timestamps
     */
    public function get(string $timestampStart, string $timestampEnd) : array
    {
        return $this->model->get($timestampStart, $timestampEnd);
    }

    /**
     *  Get the last CPU usage measured by the monitoring service (%)
     *  Return null if there is no recent measure (e.g. the service is stopped)
     */
    public function getLastCpuUsage() : float|null
    {
        $file = DATA_DIR . '/monitoring/cpu-usage';

        if (!is_file($file) or filemtime($file) < time() - 60) {
            return null;
        }

        return (float) file_get_contents($file);
    }

    /**
     *  Set monitoring data (%) in the database
     */
    public function set(float $cpuUsage, float $memoryUsage, float $diskUsage) : void
    {
        $this->model->set($cpuUsage, $memoryUsage, $diskUsage);
    }

    /**
     *  Clean old monitoring data (older than X days)
     */
    public function clean(int $days) : void
    {
        // Calculate the cutoff timestamp
        $timestamp = time() - ($days * 24 * 60 * 60);

        $this->model->clean($timestamp);
    }
}

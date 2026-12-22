<?php

namespace Controllers\Service\Unit;

use Exception;
use Error;
use Controllers\System\Monitoring\Cpu as Cpu;
use Controllers\System\Monitoring\Memory as Memory;
use Controllers\System\Monitoring\Disk as Disk;

class Monitoring extends \Controllers\Service\Service
{
    // Number of seconds between two measures of the CPU usage
    private const INTERVAL = 5;

    private $monitoringController;

    public function __construct(string $unit)
    {
        parent::__construct($unit);

        $this->monitoringController = new \Controllers\System\Monitoring\Monitoring();
    }

    /**
     *  Monitor CPU, memory and disk usage and log it
     */
    public function monitor() : void
    {
        parent::log('Starting system monitoring');

        // The CPU usage is the average between two readings of the CPU times: since the last measure for the current value,
        // and since the last minute for the database
        $lastCpuTimes = Cpu::getTimes();
        $minuteCpuTimes = $lastCpuTimes;
        $minute = date('H:i');

        while (true) {
            // Sleep to the next interval
            sleep(self::INTERVAL - (time() % self::INTERVAL));

            $now = time();
            $isNewMinute = date('H:i', $now) != $minute;
            $minute = date('H:i', $now);

            try {
                // Always measure the CPU usage first, so that it does not depend on the other measures
                $cpuTimes = Cpu::getTimes();
                $this->write('cpu-usage', Cpu::getAverageUsage($lastCpuTimes, $cpuTimes));
                $lastCpuTimes = $cpuTimes;

                // Every minute, log to database
                if ($isNewMinute) {
                    parent::log('Logging system usage');

                    $memoryUsage = Memory::getUsage();
                    $diskUsage   = Disk::getUsage(REPOS_DIR);

                    // Add to database
                    $this->monitoringController->set(Cpu::getAverageUsage($minuteCpuTimes, $cpuTimes), $memoryUsage, $diskUsage);

                    $minuteCpuTimes = $cpuTimes;

                    // Delete old monitoring data (older than 30 days)
                    $this->monitoringController->clean(30);
                }
            } catch (Exception | Error $e) {
                // Do not stop monitoring. What could not be logged to database is retried at the next minute only, to avoid
                // flooding the logs
                parent::logError('Error while monitoring system usage: ' . $e->getMessage());
            }
        }
    }

    /**
     *  Write a measure to its file, see \Controllers\System\Monitoring\Monitoring::getLastCpuUsage()
     *  The file is replaced in a single operation, so that it is never read while it is empty
     */
    private function write(string $name, string $value) : void
    {
        $dir = DATA_DIR . '/monitoring';

        // PHP keeps the result of is_dir() in cache, while the directory may have been deleted since the last measure
        clearstatcache();

        // Create monitoring directory if not exists
        if (!is_dir($dir)) {
            if (!mkdir($dir, 0770, true)) {
                parent::logError('Could not create monitoring directory');
                return;
            }
        }

        if (file_put_contents($dir . '/.' . $name, $value) === false or !rename($dir . '/.' . $name, $dir . '/' . $name)) {
            parent::logError('Could not write ' . $name . ' to file');
        }
    }
}

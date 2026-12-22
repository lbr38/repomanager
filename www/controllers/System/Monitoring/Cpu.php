<?php

namespace Controllers\System\Monitoring;

use Exception;

class Cpu
{
    /**
     *  Get CPU usage (%)
     *  Use a python library to get the CPU usage
     */
    public static function getUsage() : string
    {
        $processController = new \Controllers\Process('/usr/bin/python3 ' . ROOT . '/bin/get-cpu-usage.py');
        $processController->execute();
        $output = trim($processController->getOutput());
        $processController->close();

        if ($processController->getExitCode() != 0) {
            throw new Exception('Failed to get CPU usage: ' . $output);
        }

        if (empty($output)) {
            throw new Exception('No CPU usage data returned.');
        }

        return $output;
    }

    /**
     *  Get the time spent by the CPU in each state since the system has booted (all cores together)
     *  Compare two readings with getAverageUsage() to get the CPU usage between them
     */
    public static function getTimes() : array
    {
        // First line of the file, e.g: cpu  385348 1229 160746 24423621 6725 0 16361 0 0 0
        // The last two values (guest times) are ignored, as they are already included in the user and nice times
        $times = sscanf((string) file_get_contents('/proc/stat'), 'cpu %d %d %d %d %d %d %d %d');

        if (!is_array($times) or in_array(null, $times, true)) {
            throw new Exception('Failed to get CPU times from /proc/stat');
        }

        return array_combine(['user', 'nice', 'system', 'idle', 'iowait', 'irq', 'softirq', 'steal'], $times);
    }

    /**
     *  Get the average CPU usage (%) between two readings of the CPU times (see getTimes())
     *  Same calculation as getUsage(), but over the whole period instead of a short sample
     */
    public static function getAverageUsage(array $from, array $to) : float
    {
        $elapsed = [];

        foreach ($to as $state => $time) {
            // Ignore the times going backwards, this can happen (e.g. iowait)
            $elapsed[$state] = max(0, $time - $from[$state]);
        }

        $total = array_sum($elapsed);

        // The two readings are identical
        if ($total == 0) {
            return 0;
        }

        // The CPU is not used during the idle and iowait times
        return round(($total - $elapsed['idle'] - $elapsed['iowait']) / $total * 100, 1);
    }
}

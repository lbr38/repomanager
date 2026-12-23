<?php

namespace Controllers\Service\Unit;

use Exception;

class Main extends \Controllers\Service\Service
{
    private $taskController;
    private $signalHandler;
    private $units;

    public function __construct(string $unit)
    {
        parent::__construct($unit);

        $this->taskController = new \Controllers\Task\Task();
        $this->signalHandler = new \Controllers\SignalHandler();

        // Load service units configuration
        include(ROOT . '/config/service-units.php');
        $this->units = $units;
    }

    /**
     *  Run main service
     */
    public function run() : void
    {
        $startup = true;

        // Main loop, every minute
        while (true) {
            $launchedUnits = [];
            $currentTime   = date('H:i');
            $minutesNow    = date('i');

            // Check signals and shutdown
            pcntl_signal_dispatch();

            // If signal handler received a shutdown signal (either SIGTERM or SIGINT), then stop main service
            if ($this->signalHandler->shutdown) {
                parent::logDebug('Shutting down main service');
                // This could be used to gracefully shutdown child processes in the future
                // $this->signalHandler->gracefulShutdown(30);
                exit(0);
            }

            /**
             *  If current minute is 0 (beginning of the hour) or if we are at startup, run hourly tasks
             */
            if ($minutesNow == '00' || $startup === true) {
                // Run hourly unit tasks
                foreach ($this->units as $unitName => $unit) {
                    if ($unit['frequency'] == 'every-hour') {
                        // Check if the unit has not already been launched
                        if (!in_array($unitName, $launchedUnits)) {
                            $this->runUnit($unitName, isset($unit['force']) ? $unit['force'] : false);

                            // Add the unit to the list of launched units, to avoid launching it twice in this loop
                            $launchedUnits[] = $unitName;
                        }
                    }
                }
            }

            /**
             *  Run tasks scheduled to run every days at a specific time
             *  If we are at startup, also run the ones that have been missed while the service was stopped
             */
            foreach ($this->units as $unitName => $unit) {
                if ($unit['frequency'] == 'every-day' && ($unit['time'] == $currentTime || ($startup === true && $this->isMissed($unitName, $unit)))) {
                    // Check if the unit has not already been launched
                    if (!in_array($unitName, $launchedUnits)) {
                        $this->runUnit($unitName, isset($unit['force']) ? $unit['force'] : false);

                        // Add the unit to the list of launched units, to avoid launching it twice in this loop
                        $launchedUnits[] = $unitName;
                    }
                }
            }

            /**
             *  Run tasks scheduled to run every weeks on a specific day at a specific time
             */
            foreach ($this->units as $unitName => $unit) {
                if ($unit['frequency'] == 'every-week' && isset($unit['day']) && $unit['day'] == strtolower(date('l')) && isset($unit['time']) && $unit['time'] == $currentTime) {
                    // Check if the unit has not already been launched
                    if (!in_array($unitName, $launchedUnits)) {
                        $this->runUnit($unitName, isset($unit['force']) ? $unit['force'] : false);

                        // Add the unit to the list of launched units, to avoid launching it twice in this loop
                        $launchedUnits[] = $unitName;
                    }
                }
            }

            /**
             *  Finally, run tasks scheduled to run every minutes
             */
            foreach ($this->units as $unitName => $unit) {
                if ($unit['frequency'] == 'every-minute' or $unit['frequency'] == 'forever') {
                    // Check if the unit has not already been launched
                    if (!in_array($unitName, $launchedUnits)) {
                        $this->runUnit($unitName, isset($unit['force']) ? $unit['force'] : false);

                        // Add the unit to the list of launched units, to avoid launching it twice in this loop
                        $launchedUnits[] = $unitName;
                    }
                }
            }

            // This is not the first loop anymore, set startup to false
            $startup = false;

            // Check signals and shutdown
            pcntl_signal_dispatch();

            // Calculate sleep time to wake up at the beginning of the next minute
            sleep(60 - (date('s')));
        }
    }

    /**
     *  Return true if the last scheduled execution of a daily unit has been missed (e.g. the container was stopped at that time)
     *  Only for the units with the 'catch-up' parameter
     */
    private function isMissed(string $unitName, array $unit) : bool
    {
        if (empty($unit['catch-up'])) {
            return false;
        }

        // Last time the unit had to be executed: today, or yesterday if it is not time yet
        $lastSchedule = strtotime('today ' . $unit['time']);

        if ($lastSchedule > time()) {
            $lastSchedule = strtotime('yesterday ' . $unit['time']);
        }

        // Each execution writes to the log file of the unit (see Service::getLogFile())
        foreach (glob(SERVICE_LOGS_DIR . '/' . ($unit['log-dir'] ?? $unitName) . '/*-' . $unitName . '.log') as $log) {
            if (filemtime($log) >= $lastSchedule) {
                return false;
            }
        }

        return true;
    }

    /**
     *  Run this service with the specified unit name
     */
    public function runUnit(string $unit, bool $force = false) : void
    {
        try {
            /**
             *  Check if the service with specified name is already running to avoid running it twice
             *  A php process must be running
             *
             *  If force != false, then the service will be run even if it is already running (e.g: for running multiple scheduled tasks at the same time)
             */
            if ($force === false) {
                $myprocess = new \Controllers\Process('/usr/bin/ps -eo command | grep "^repomanager.' . $unit . '" | grep -v grep');
                $myprocess->execute();
                $myprocess->close();

                // Quit if there is already a process running
                if ($myprocess->getExitCode() == 0) {
                    return;
                }
            }

            /**
             *  Else, run the service with the specified unit name
             */
            parent::logDebug('Running: ' . $this->units[$unit]['title'] . '...');

            $myprocess = new \Controllers\Process("/usr/bin/php " . ROOT . "/tools/service.php '" . $unit . "' >/dev/null 2>/dev/null &");
            $myprocess->execute();
            $output = $myprocess->getOutput();
            $myprocess->close();

            if ($myprocess->getExitCode() != 0) {
                throw new Exception($output);
            }
        } catch (Exception $e) {
            parent::logError('Error while launching ' . $this->units[$unit]['title'] . ' (service unit ' . $unit . '): ' . $e->getMessage());
        }
    }
}

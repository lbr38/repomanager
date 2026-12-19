<?php

namespace Controllers\Cve\Scan;

use Controllers\Cve\Vulnerability;
use Exception;

/**
 *  Report of the vulnerabilities of the hosts, run by the cve-scan service unit after each scan (it reads its results)
 *  - once a day, from the time set in the settings, the vulnerabilities of all the hosts and of each host scanned are recorded
 *    (history), even when the report is disabled: the first report sent can be compared with a previous record, and the
 *    vulnerabilities page shows their history
 *  - when the report is enabled, they are emailed to the recipients of the vulnerability notifications every day, or every week
 *    on the day set, compared with the record of the previous day or week, with their trend
 *  Nothing is recorded before the vulnerability database is downloaded (the hosts are scanned in the same run)
 */
class Report
{
    // Frequencies of the report (setting): every day, or every week on a day (name of the day as returned by date('l'), in lowercase)
    public const FREQUENCIES = [
        'daily'     => 'Every day',
        'monday'    => 'Every Monday',
        'tuesday'   => 'Every Tuesday',
        'wednesday' => 'Every Wednesday',
        'thursday'  => 'Every Thursday',
        'friday'    => 'Every Friday',
        'saturday'  => 'Every Saturday',
        'sunday'    => 'Every Sunday'
    ];
    // Days of history kept
    private const HISTORY_DAYS = 366;
    // Maximum number of vulnerable hosts listed in the email, the most vulnerable first
    private const MAX_HOSTS = 50;
    // Hosts whose last packages inventory is older than this number of days are flagged, their vulnerabilities may be outdated
    // (the agent sends the inventory every hour: e.g. the agent or the host is stopped)
    private const OUTDATED_INVENTORY_DAYS = 7;
    // Severities, from the highest (columns of hosts_scan and of the history tables)
    private const SEVERITIES = ['Critical', 'High', 'Medium', 'Low', 'Unknown'];

    private $model;
    private $log;

    /**
     *  The log function receives the messages to log (e.g. the log of the service unit)
     */
    public function __construct(callable|null $log = null)
    {
        $this->model = new \Models\Cve\Report();
        $this->log = $log;
    }

    /**
     *  Record the vulnerabilities of the hosts once a day from the time set in the settings (or at the first run after it, e.g. when
     *  Repomanager was stopped at that time), and send the report on the days set
     */
    public function run() : void
    {
        $date = date('Y-m-d');

        if (date('H:i') < CVE_SCAN_REPORT_TIME or empty(Trivy::getDbMetadata()) or $this->model->recorded($date)) {
            return;
        }

        $vulnerabilities = $this->get();

        // No host checked yet (e.g. vulnerabilities database just created again): the hosts are checked by the next scan
        if ($vulnerabilities === null) {
            return;
        }

        $this->model->record($date, date('H:i:s'), $vulnerabilities['summary'], $vulnerabilities['hosts'], date('Y-m-d', strtotime('-' . self::HISTORY_DAYS . ' days')));
        $this->log('Vulnerabilities of the hosts recorded (history of the vulnerability report)');

        // Sent every day, or on the day of the weekly report
        if (CVE_SCAN_REPORT != 'true' or (CVE_SCAN_REPORT_FREQUENCY != 'daily' and CVE_SCAN_REPORT_FREQUENCY != strtolower(date('l')))) {
            return;
        }

        if (empty(CVE_SCAN_NOTIFY_RECIPIENT)) {
            $this->log('Vulnerability report not sent: no recipient is set');
            return;
        }

        try {
            $this->send($vulnerabilities);
            $this->log('Vulnerability report sent');
        } catch (Exception $e) {
            $this->log('Could not send the vulnerability report: ' . $e->getMessage());
            (new \Controllers\Log\Log())->log('error', 'Vulnerability scan', 'Could not send the vulnerability report: ' . $e->getMessage());
        }
    }

    /**
     *  Send the report now (settings): the current vulnerabilities of the hosts, compared as by the next report. Nothing is recorded
     *  The vulnerability scan must be enabled: check it before (the vulnerability database must not be opened when it is disabled)
     */
    public function sendNow() : void
    {
        if (empty(CVE_SCAN_NOTIFY_RECIPIENT)) {
            throw new Exception('No recipient is set');
        }

        if (empty(Trivy::getDbMetadata())) {
            throw new Exception('The vulnerability database has not been downloaded yet');
        }

        $vulnerabilities = $this->get();

        if ($vulnerabilities === null) {
            throw new Exception('No host has been scanned yet');
        }

        $this->send($vulnerabilities);
    }

    /**
     *  Return the records of the vulnerabilities of all the hosts taken over a period (timestamps), oldest first (see the history table),
     *  with the time of the record in milliseconds (Timestamp, for the charts) and the number of vulnerabilities of all severities (Total)
     */
    public function getHistory(int $timeStart, int $timeEnd) : array
    {
        $history = [];

        foreach ($this->model->getHistory(date('Y-m-d H:i:s', $timeStart), date('Y-m-d H:i:s', $timeEnd)) as $record) {
            $record['Timestamp'] = strtotime($record['Date'] . ' ' . $record['Time']) * 1000;
            $record['Total'] = self::total($record);
            $history[] = $record;
        }

        return $history;
    }

    /**
     *  Return the number of records of the vulnerabilities of the hosts (one a day)
     */
    public function countRecords() : int
    {
        return $this->model->countRecords();
    }

    /**
     *  Return the current vulnerabilities of the hosts: of all the hosts (summary, as recorded in the history table), of each host
     *  scanned (hosts, rows of hosts_scan by host Id), the hostnames by host Id, and the hostnames of the hosts not scanned by reason
     *  Null if no host has been checked yet
     */
    private function get() : array|null
    {
        $vulnerabilityController = new Vulnerability();
        $hostsScan = $vulnerabilityController->getHostsScan();
        $hosts = [];
        $hostnames = [];
        $notScanned = [];

        if (empty($hostsScan)) {
            return null;
        }

        foreach ((new \Controllers\Host\Listing())->get() as $host) {
            $hostScan = $hostsScan[$host['Id']] ?? [];
            $hostnames[(int) $host['Id']] = (string) $host['Hostname'];

            if (!Vulnerability::scanned($hostScan)) {
                $notScanned[Vulnerability::notScannedReason($hostScan)][] = (string) $host['Hostname'];
                continue;
            }

            $hosts[(int) $host['Id']] = $hostScan;
        }

        if (empty($hostnames)) {
            return null;
        }

        $summary = $vulnerabilityController->getSummary();

        return [
            'summary' => [
                'Hosts'            => count($hosts),
                'Vulnerable_hosts' => count(array_filter($hosts, fn ($host) => self::total($host) > 0)),
                'Critical'         => $summary['levels'][4],
                'High'             => $summary['levels'][3],
                'Medium'           => $summary['levels'][2],
                'Low'              => $summary['levels'][1],
                'Unknown'          => $summary['levels'][0],
                'Fixable'          => $summary['fixable']
            ],
            'hosts'      => $hosts,
            'hostnames'  => $hostnames,
            'notScanned' => $notScanned
        ];
    }

    /**
     *  Email the report: the vulnerabilities of all the hosts (as on the vulnerabilities page) and of each vulnerable host, compared
     *  with the record of the previous day, or of the previous week for a weekly report (see \Models\Cve\Report::getComparedRecord())
     */
    private function send(array $vulnerabilities) : void
    {
        $date = date('Y-m-d');
        $previous = $this->model->getComparedRecord($date, date('Y-m-d', strtotime($date . (CVE_SCAN_REPORT_FREQUENCY == 'daily' ? ' -1 day' : ' -7 days'))));
        $outdatedBefore = time() - self::OUTDATED_INVENTORY_DAYS * 86400;
        $vulnerableHosts = [];
        $fixedHosts = [];
        $outdatedHosts = [];

        foreach ($vulnerabilities['hosts'] as $hostId => $hostScan) {
            $hostname = $vulnerabilities['hostnames'][$hostId];
            $before = $previous['Hosts_history'][$hostId] ?? null;
            $inventoryTime = empty($hostScan['Inventory_date']) ? null : strtotime($hostScan['Inventory_date'] . ' ' . $hostScan['Inventory_time']);
            // Date of the last packages inventory if it is outdated, empty otherwise
            $outdated = ($inventoryTime !== null and $inventoryTime < $outdatedBefore) ? date('d-m-Y', $inventoryTime) : '';

            if ($outdated !== '') {
                $outdatedHosts[] = ['Hostname' => $hostname, 'Date' => $outdated, 'Time' => $inventoryTime];
            }

            if (self::total($hostScan) == 0) {
                // Vulnerable in the previous record, not anymore
                if ($before !== null and self::total($before) > 0) {
                    $fixedHosts[] = $hostname;
                }

                continue;
            }

            $vulnerableHosts[] = [
                'Id'        => $hostId,
                'Hostname'  => $hostname,
                'Counts'    => self::counts($hostScan),
                // Null if the host was not scanned at the time of the previous record (e.g. new host)
                'Previous'  => $before === null ? null : self::counts($before),
                'Fixable'   => (int) $hostScan['Fixable'],
                'Updatable' => (int) $hostScan['Updatable'],
                'Reboot'    => (int) $hostScan['Reboot'],
                'Outdated'  => $outdated
            ];
        }

        // The most vulnerable hosts first: by number of vulnerabilities of each severity, from the highest
        usort($vulnerableHosts, fn ($a, $b) => [...array_values($b['Counts']), $a['Hostname']] <=> [...array_values($a['Counts']), $b['Hostname']]);

        // The oldest inventories first
        usort($outdatedHosts, fn ($a, $b) => [$a['Time'], $a['Hostname']] <=> [$b['Time'], $b['Hostname']]);

        $summary = $vulnerabilities['summary'];
        $total = self::total($summary);
        $previousTotal = empty($previous) ? null : self::total($previous);
        $trend = match (true) {
            $previousTotal === null  => '',
            $total < $previousTotal  => 'decreasing',
            $total > $previousTotal  => 'increasing',
            default                  => 'stable'
        };

        $listed = array_slice($vulnerableHosts, 0, self::MAX_HOSTS);
        $subject = 'Vulnerability report: ' . count($vulnerableHosts) . ' vulnerable host' . (count($vulnerableHosts) == 1 ? '' : 's') . ', '
                 . $total . ' vulnerabilit' . ($total == 1 ? 'y' : 'ies') . ($trend !== '' ? ', ' . $trend : '');

        new \Controllers\Mail(
            implode(',', CVE_SCAN_NOTIFY_RECIPIENT),
            $subject,
            \Controllers\Mail::render('vulnerabilities-report', [
                'dateTime'         => date('d-m-Y H:i'),
                'previousDateTime' => empty($previous) ? '' : date('d-m-Y H:i', strtotime($previous['Date'] . ' ' . $previous['Time'])),
                'period'           => CVE_SCAN_REPORT_FREQUENCY == 'daily' ? 'day' : 'week',
                'trend'            => $trend,
                'summary'          => $summary + ['Total' => $total],
                'previousSummary'  => empty($previous) ? [] : ['Total' => $previousTotal] + $previous,
                'hosts'            => $listed,
                'more'             => count($vulnerableHosts) - count($listed),
                'fixedHosts'       => $fixedHosts,
                'notScanned'       => $vulnerabilities['notScanned'],
                'outdatedHosts'    => $outdatedHosts,
                'outdatedDays'     => self::OUTDATED_INVENTORY_DAYS
            ]),
            __SERVER_PROTOCOL__ . '://' . WWW_HOSTNAME . '/cves',
            'See the vulnerabilities'
        );
    }

    /**
     *  Return the number of vulnerabilities by severity of a host or of all the hosts (row of hosts_scan or of the history tables)
     */
    private static function counts(array $row) : array
    {
        $counts = [];

        foreach (self::SEVERITIES as $severity) {
            $counts[$severity] = (int) $row[$severity];
        }

        return $counts;
    }

    /**
     *  Return the number of vulnerabilities of a host or of all the hosts (row of hosts_scan or of the history tables)
     */
    private static function total(array $row) : int
    {
        return array_sum(self::counts($row));
    }

    private function log(string $message) : void
    {
        if ($this->log !== null) {
            ($this->log)($message);
        }
    }
}

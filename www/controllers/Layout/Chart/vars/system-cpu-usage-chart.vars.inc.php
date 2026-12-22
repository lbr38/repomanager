<?php
$systemMonitoringController = new \Controllers\System\Monitoring\Monitoring();
$datasets = [];
$labels = [];
$options = [];

/**
 *  Get CPU usage data
 *  This will fetch the last 60 minutes of CPU usage data
 */
$cpuUsageStats = $systemMonitoringController->get($timeStart, $timeEnd);

foreach ($cpuUsageStats as $stat) {
    $labels[] = $stat['Timestamp'] * 1000;
    $datasets[0]['data'][] = $stat['Cpu_usage'];
}

/**
 *  Add current CPU usage to the list, if the period includes the current time (1 minute tolerance for client/server clock difference)
 */
if ($timeEnd >= time() - 60) {
    $labels[] = time() * 1000;
    $datasets[0]['data'][] = $systemMonitoringController->getLastCpuUsage() ?? \Controllers\System\Monitoring\Cpu::getUsage();
}

/**
 *  Prepare chart data
 */
$options['title']['text'] = 'CPU usage (%)';
$options['init-zoom'] = 60;
$options['yaxis']['min'] = 0;
$options['yaxis']['max'] = 100;
// Measures are taken every minute: beyond 5 minutes, the service was stopped
$options['max-gap'] = 300;
$datasets[0]['color'] = '#F32F63';
$datasets[0]['name'] = 'CPU usage';

unset($systemMonitoringController, $cpuUsageStats, $stat);

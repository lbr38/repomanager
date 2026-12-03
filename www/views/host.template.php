<?php
\Controllers\Layout\Container\Render::render('host/summary');
\Controllers\Layout\Container\Render::render('host/packages');
\Controllers\Layout\Container\Render::render('host/history');
\Controllers\Layout\Container\Render::render('host/requests');

// Vulnerabilities of the host packages, when the vulnerability scan is enabled
if (\Controllers\Cve\Vulnerability::enabled()) {
    \Controllers\Layout\Container\Render::render('host/vulnerabilities');
}

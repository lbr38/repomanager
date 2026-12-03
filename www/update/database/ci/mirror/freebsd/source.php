<?php
/**
 *  Import the FreeBSD source repository, used by the freebsd mirror
 */
$sourceController = new \Controllers\Repo\Source\Source();
$sourceController->import(['github/freebsd/freebsd']);

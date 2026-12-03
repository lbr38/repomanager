<?php

namespace Controllers\Layout\Kpi;

use Exception;

class Kpi
{
    public static function get(string $id) : array
    {
        try {
            // Only allow safe characters in the chart ID to prevent path traversal / local file inclusion
            if (!preg_match('/^[a-z0-9-]+$/', $id)) {
                throw new Exception('could not retrieve KPI data for KPI ID ' . $id);
            }

            // Check that the user is allowed to access the KPI (same permission as the tab displaying it)
            if (!\Controllers\User\Permission\Layout::allowed($id)) {
                throw new Exception('You are not allowed to access this KPI');
            }

            if (!file_exists(ROOT . '/controllers/Layout/Kpi/vars/' . $id . '.vars.inc.php')) {
                throw new Exception('could not retrieve KPI data for KPI ID ' . $id . ' (file does not exist)');
            }

            // Default values that the vars file may override
            $value = null;
            $options = [];

            include(ROOT . '/controllers/Layout/Kpi/vars/' . $id . '.vars.inc.php');

            /**
             *  Return KPI data
             */
            return [
                'value' => $value,
                'options' => $options
            ];
        } catch (Exception $e) {
            throw new Exception('Error rendering KPI #' . $id . ': ' . $e->getMessage());
        }
    }
}

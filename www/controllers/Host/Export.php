<?php

namespace Controllers\Host;

use Exception;
use JsonException;

class Export extends Host
{
    /**
     *  Export a list of hosts to a CSV format
     */
    public function export(array $hosts): string
    {
        $csv = [];

        if (empty($hosts)) {
            throw new Exception('No hosts provided for export');
        }

        // First check that hosts Id are valid and exist
        foreach ($hosts as $id) {
            if (!is_numeric($id)) {
                // The value is not repeated in the message: it comes from the request and the error messages are displayed as HTML
                throw new Exception('Invalid host Id');
            }

            if (!$this->existsId($id)) {
                throw new Exception('Host with Id ' . $id . ' does not exist');
            }
        }

        // Generate the CSV header
        $csv[] = [
            'Id',
            'Hostname',
            'IP address',
            'OS',
            'OS Version',
            'OS Family',
            'Kernel',
            'Architecture',
            'Type',
            'Profile',
            'Environment',
            'Agent status',
            'Agent status date',
            'Agent status time',
            'Agent version',
            'Reboot required',
            'Description',
            'Tags',
        ];

        // For each host, get its information and add it to the CSV array
        foreach ($hosts as $id) {
            $data = $this->get($id);

            // Most values are sent by the hosts: neutralize the ones a spreadsheet software would read as a formula
            $csv[] = array_map([$this, 'neutralizeFormula'], [
                $data['Id'],
                $data['Hostname'],
                $data['Ip'],
                $data['Os'],
                $data['Os_version'],
                $data['Os_family'],
                $data['Kernel'],
                $data['Arch'],
                $data['Type'],
                $data['Profile'],
                $data['Env'],
                $data['Online_status'],
                $data['Online_status_date'],
                $data['Online_status_time'],
                $data['Agent_version'],
                $data['Reboot_required'],
                htmlspecialchars_decode($data['Description'] ?? ''),
                // Tags are separated by spaces as commas separate the CSV fields
                str_replace(',', ' ', $data['Tags'] ?? ''),
            ]);
        }

        // Encode to JSON and return the CSV data
        try {
            return json_encode($csv, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Error encoding CSV data: ' . $e->getMessage());
        }
    }

    /**
     *  Prefix with a single quote a CSV value starting with =, +, -, @, a tab or a carriage return,
     *  so that a spreadsheet software opening the file does not read it as a formula (CSV injection)
     */
    private function neutralizeFormula(mixed $value): mixed
    {
        if (is_string($value) and $value !== '' and in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}

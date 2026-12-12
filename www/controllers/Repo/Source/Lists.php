<?php

namespace Controllers\Repo\Source;

use Exception;
use Controllers\Exception\AppException;

/**
 *  Source repositories lists that can be imported (YAML files, see ListParser):
 *  - predefined lists, provided with Repomanager: templates/source-repositories/<type>/<file>.yml, named github/<type>/<file>
 *  - custom lists, made by the users: uploaded from the web interface or copied into the data volume,
 *    DATA_DIR/templates/source-repositories/<type>/<file>.yml, named custom/<type>/<file>
 */
class Lists
{
    // Maximum size of an uploaded list (the largest predefined list is about 30 KB)
    public const MAX_SIZE = 1048576;

    /**
     *  Return the predefined lists, sorted by file: name, path, type, description and number of source repositories
     */
    public function getPredefined(): array
    {
        $lists = [];

        foreach ($this->files(DEFAULT_SOURCES_REPOS_LISTS_DIR) as $path) {
            $list = $this->describe(DEFAULT_SOURCES_REPOS_LISTS_DIR, $path, 'github');

            // A predefined list is checked by the CI tests: an invalid one is a bug, not something the user can fix
            if (empty($list['errors'])) {
                $lists[] = $list;
            }
        }

        return $lists;
    }

    /**
     *  Return the custom lists, sorted by file: name, path, type, description, number of source repositories and errors
     *  A list that cannot be imported (e.g. YAML syntax error, unreadable file, .yaml extension) is returned with its errors,
     *  instead of being ignored, so that the user knows why it is not in the lists to import
     */
    public function getCustom(): array
    {
        $lists = [];

        foreach ($this->files(CUSTOM_SOURCES_REPOS_LISTS_DIR) as $path) {
            $lists[] = $this->describe(CUSTOM_SOURCES_REPOS_LISTS_DIR, $path, 'custom');
        }

        return $lists;
    }

    /**
     *  Read and check a list from its name, github/<type>/<file> (predefined list) or custom/<type>/<file> (custom list),
     *  return it ready to be imported (see ListParser::parse())
     */
    public function read(string $name): array
    {
        if (!preg_match('#^(github|custom)/([a-z0-9]+)/([^/]+)$#', $name, $matches) or str_contains($name, '..')) {
            throw new Exception('Invalid list name');
        }

        [, $origin, $directory, $file] = $matches;

        $path = $directory . '/' . $file . '.yml';
        $content = $this->readFile(($origin == 'github' ? DEFAULT_SOURCES_REPOS_LISTS_DIR : CUSTOM_SOURCES_REPOS_LISTS_DIR) . '/' . $path, $path);

        return (new ListParser())->parse($content);
    }

    /**
     *  Upload a custom list: the list is checked, then saved in the directory of its package type, replacing the custom list with the
     *  same file name. Return the list (see getCustom()) and whether it replaced a list
     *  Throw an AppException with all the errors of the list if it is invalid: nothing is saved
     */
    public function upload(mixed $file): array
    {
        // A single file is expected
        if (!is_array($file) or !isset($file['error'], $file['tmp_name'], $file['size'], $file['name']) or !is_int($file['error'])) {
            throw new Exception('Invalid file');
        }

        if ($file['error'] == UPLOAD_ERR_NO_FILE) {
            throw new Exception('No file selected');
        }

        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE]) or $file['size'] > self::MAX_SIZE) {
            throw new Exception('The file must not exceed 1 MB');
        }

        if ($file['error'] != UPLOAD_ERR_OK or !is_uploaded_file($file['tmp_name'])) {
            throw new Exception('The file could not be uploaded');
        }

        // The list is saved with the name of the uploaded file and the .yml extension, special characters are replaced by hyphens
        if (!is_string($file['name']) or !preg_match('/^(.+)\.(yml|yaml)$/i', basename($file['name']), $matches)) {
            throw new Exception('The file must be a YAML file, with the .yml or .yaml extension');
        }

        $fileName = trim(preg_replace('/[^a-zA-Z0-9._-]+/', '-', $matches[1]), '-.');

        if ($fileName === '') {
            throw new Exception('Invalid file name');
        }

        $fileName = substr($fileName, 0, 100);

        $content = file_get_contents($file['tmp_name']);

        if ($content === false) {
            throw new Exception('The file could not be read');
        }

        $list = (new ListParser())->parse($content);

        $directory = CUSTOM_SOURCES_REPOS_LISTS_DIR . '/' . $list['type'];

        if (!is_dir($directory) and !mkdir($directory, 0770, true)) {
            throw new Exception('Cannot create directory ' . $directory);
        }

        $path = $list['type'] . '/' . $fileName . '.yml';
        $target = CUSTOM_SOURCES_REPOS_LISTS_DIR . '/' . $path;
        $replaced = file_exists($target);

        // The file is saved as uploaded (with its comments), written in a temporary file first so that it is never read half written
        $temporary = $directory . '/.' . $fileName . '.yml.tmp';

        if (file_put_contents($temporary, $content) === false) {
            throw new Exception('Cannot save the list in ' . $directory);
        }

        if (!rename($temporary, $target)) {
            unlink($temporary);
            throw new Exception('Cannot save the list in ' . $directory);
        }

        return [
            'list' => $this->describe(CUSTOM_SOURCES_REPOS_LISTS_DIR, $path, 'custom'),
            'replaced' => $replaced
        ];
    }

    /**
     *  Delete a custom list, from its path in the custom lists directory (e.g. rpm/my-list.yml), valid or not
     */
    public function delete(mixed $path): void
    {
        if (!is_string($path) or !preg_match('#^([^/]+/)?[^/]+\.ya?ml$#i', $path) or str_contains($path, '..') or str_starts_with(basename($path), '.')) {
            throw new Exception('Invalid list');
        }

        $directory = realpath(CUSTOM_SOURCES_REPOS_LISTS_DIR);
        $file = realpath(CUSTOM_SOURCES_REPOS_LISTS_DIR . '/' . $path);

        // The file must be inside the custom lists directory
        if ($directory === false or $file === false or !is_file($file) or !str_starts_with($file, $directory . '/')) {
            throw new Exception('List ' . htmlspecialchars($path) . ' not found');
        }

        if (!unlink($file)) {
            throw new Exception('Cannot delete list ' . htmlspecialchars($path) . ': check the permissions of the file');
        }
    }

    /**
     *  Return the YAML files of a lists directory (paths relative to it, sorted): the files of its subdirectories (one per package type)
     *  and the files misplaced at its root. Hidden files are ignored (e.g. temporary files)
     */
    private function files(string $directory): array
    {
        $files = [];

        if (!is_dir($directory)) {
            return [];
        }

        foreach (array_merge(glob($directory . '/*/*') ?: [], glob($directory . '/*') ?: []) as $file) {
            if (!is_file($file) or str_starts_with(basename($file), '.') or !preg_match('/\.ya?ml$/i', $file)) {
                continue;
            }

            $files[] = substr($file, strlen($directory) + 1);
        }

        sort($files);

        return $files;
    }

    /**
     *  Return the description of a list file: its name to import it (null if it cannot be imported), path, type, description,
     *  number of source repositories and errors
     */
    private function describe(string $directory, string $path, string $origin): array
    {
        $parts = explode('/', $path);
        $fileName = end($parts);

        $list = [
            'name' => null,
            'path' => $path,
            'type' => count($parts) == 2 ? $parts[0] : '',
            'description' => $fileName,
            'count' => 0,
            'errors' => []
        ];

        // The file must be in the directory of its package type (e.g. rpm/my-list.yml)
        if (count($parts) != 2 or !preg_match('/^[a-z0-9]+$/', $parts[0])) {
            $list['errors'][] = 'The file must be in the directory of its package type, e.g. <code>rpm/' . htmlspecialchars($fileName) . '</code>: it is not in the lists to import';
            return $list;
        }

        // Only .yml files are imported, as the predefined lists
        if (!str_ends_with($fileName, '.yml')) {
            $list['errors'][] = 'Rename the file with the .yml extension (<code>' . htmlspecialchars(preg_replace('/\.ya?ml$/i', '', $fileName)) . '.yml</code>): only .yml files are in the lists to import. Uploading the file renames it';
            return $list;
        }

        try {
            $parsed = (new ListParser())->parse($this->readFile($directory . '/' . $path, $path));

            $list['name'] = $origin . '/' . substr($path, 0, -4);
            $list['type'] = $parsed['type'];
            $list['count'] = count($parsed['repositories']);

            if (!empty($parsed['description'])) {
                $list['description'] = $parsed['description'];
            }
        } catch (AppException $e) {
            $list['errors'] = $e->getDetails();
        } catch (Exception $e) {
            $list['errors'][] = $e->getMessage();
        }

        return $list;
    }

    /**
     *  Return the content of a list file, $path being its path displayed in the messages
     */
    private function readFile(string $file, string $path): string
    {
        if (!file_exists($file)) {
            throw new Exception('List ' . htmlspecialchars($path) . ' not found');
        }

        if (!is_readable($file)) {
            throw new Exception('Repomanager cannot read the file: check its permissions, it must be readable by the www-data user (UID 33)');
        }

        if (filesize($file) > self::MAX_SIZE) {
            throw new Exception('The file must not exceed 1 MB');
        }

        $content = file_get_contents($file);

        if ($content === false) {
            throw new Exception('Error while reading the file');
        }

        return $content;
    }
}

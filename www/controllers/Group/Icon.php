<?php

namespace Controllers\Group;

use Exception;
use finfo;
use Controllers\App\Session;
use Controllers\History\Save as History;

/**
 *  Icons uploaded by users for the repositories and hosts groups, in place of the default folder icon
 *  The library of icons is common to repositories and hosts groups
 *
 *  Every uploaded image is decoded and re-encoded by GD into a new 128x128 PNG: only the pixels are kept (no metadata,
 *  no hidden content). Icons are stored outside the web root and served by the application to authenticated users only.
 *  An icon is named after the hash of its content: uploading the same image twice gives the same icon.
 */
class Icon
{
    // Accepted image types, detected from the content of the file (never from its name or from the type sent by the browser)
    public const MIME_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    // Maximum size of an uploaded image, in bytes (1 MiB)
    public const MAX_SIZE = 1048576;

    // Width and height of the stored icons, in pixels: all the icons of the application are square
    public const SIZE = 128;

    // Minimum and maximum width and height of an uploaded image, in pixels (the image is decoded in memory before being resized)
    private const MIN_DIMENSION = 16;
    private const MAX_DIMENSION = 4096;

    // Maximum number of icons in the library
    private const MAX_ICONS = 100;

    // Default icon of the groups
    public const DEFAULT_ICON = '/assets/icons/folder.svg';

    /**
     *  Return true if the specified value is a valid icon name: the first 32 hexadecimal characters of the SHA-256 hash of the icon
     */
    public static function valid(mixed $icon): bool
    {
        return is_string($icon) and preg_match('/^[a-f0-9]{32}$/', $icon) === 1;
    }

    /**
     *  Return the path of an icon file
     */
    private static function path(string $icon): string
    {
        return GROUP_ICONS_DIR . '/' . $icon . '.png';
    }

    /**
     *  Return true if the specified icon exists in the library
     */
    public static function exists(mixed $icon): bool
    {
        return self::valid($icon) and is_file(self::path($icon));
    }

    /**
     *  Return the <img> tag of the icon of a group: its uploaded icon, or the default folder icon if it has none
     *  $class: classes of the <img> tag, the default icon is printed with low opacity as the other icons of the application
     */
    public static function html(?string $icon, string $class = ''): string
    {
        if (self::exists($icon)) {
            return '<img src="/group-icon/' . $icon . '" class="' . trim($class . ' group-custom-icon') . '" alt="" />';
        }

        return '<img src="' . self::DEFAULT_ICON . '" class="' . trim($class . ' lowopacity-cst') . '" alt="" />';
    }

    /**
     *  Return the icons of the library, oldest first
     */
    public function list(): array
    {
        $icons = [];

        foreach (glob(GROUP_ICONS_DIR . '/*.png') ?: [] as $file) {
            $icon = basename($file, '.png');

            if (self::valid($icon)) {
                $icons[$icon] = filemtime($file);
            }
        }

        asort($icons);

        return array_keys($icons);
    }

    /**
     *  Return the groups using each icon of the library, as an array icon => list of labels (e.g. 'Debian (repositories group)')
     */
    public function usage(): array
    {
        $usage = [];

        foreach (['repo' => 'repositories group', 'host' => 'hosts group'] as $type => $label) {
            foreach ((new \Models\Group\Group($type))->listAll() as $group) {
                if (self::valid($group['Icon'] ?? null)) {
                    $usage[$group['Icon']][] = $group['Name'] . ' (' . $label . ')';
                }
            }
        }

        return $usage;
    }

    /**
     *  Add an uploaded image to the library and return the name of the icon
     *  $file: the uploaded file, as an entry of $_FILES
     *  $type: type of the groups panel the image is uploaded from ('repo' or 'host'), for permission
     */
    public function upload(mixed $file, string $type): string
    {
        $this->checkEditPermission($type);

        if (!extension_loaded('gd')) {
            throw new Exception('The PHP GD extension is required to upload icons');
        }

        // A single file is expected
        if (!is_array($file) or !isset($file['error'], $file['tmp_name'], $file['size']) or !is_int($file['error'])) {
            throw new Exception('Invalid file');
        }

        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE]) or $file['size'] > self::MAX_SIZE) {
            throw new Exception('The image must not exceed 1 MB');
        }

        if ($file['error'] != UPLOAD_ERR_OK or !is_uploaded_file($file['tmp_name'])) {
            throw new Exception('The image could not be uploaded');
        }

        if ($file['size'] == 0 or filesize($file['tmp_name']) > self::MAX_SIZE) {
            throw new Exception('The image is empty or exceeds 1 MB');
        }

        if (count($this->list()) >= self::MAX_ICONS) {
            throw new Exception('The icons library is full (' . self::MAX_ICONS . ' icons), delete unused icons first');
        }

        // Type of the image, from its content
        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);

        if (!in_array($mimeType, self::MIME_TYPES, true)) {
            throw new Exception('Unsupported file type, accepted formats are PNG, JPEG, GIF and WEBP');
        }

        // The header of the image must be valid and of the same type
        $imageSize = getimagesize($file['tmp_name']);

        if ($imageSize === false or $imageSize['mime'] !== $mimeType) {
            throw new Exception('Invalid image file');
        }

        [$width, $height] = $imageSize;

        if ($width < self::MIN_DIMENSION or $height < self::MIN_DIMENSION) {
            throw new Exception('The image is too small, it must be at least ' . self::MIN_DIMENSION . 'x' . self::MIN_DIMENSION . ' pixels');
        }

        if ($width > self::MAX_DIMENSION or $height > self::MAX_DIMENSION) {
            throw new Exception('The image is too large, it must not exceed ' . self::MAX_DIMENSION . 'x' . self::MAX_DIMENSION . ' pixels');
        }

        $png = $this->resize($file['tmp_name'], $mimeType, $width, $height);

        // The icon is named after the hash of its content: the same image uploaded twice gives the same icon
        $icon = substr(hash('sha256', $png), 0, 32);

        if (self::exists($icon)) {
            return $icon;
        }

        // Write the icon to a temporary file first, so that a partially written icon is never served
        $tempFile = GROUP_ICONS_DIR . '/.tmp-' . $icon;

        if (file_put_contents($tempFile, $png, LOCK_EX) !== strlen($png) or !rename($tempFile, self::path($icon))) {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }

            throw new Exception('Could not save the icon');
        }

        History::set('Upload a new group icon', category: 'group');

        return $icon;
    }

    /**
     *  Decode an image, fit it into a transparent square without cropping nor stretching it, and return it as a new PNG
     */
    private function resize(string $file, string $mimeType, int $width, int $height): string
    {
        // GD emits warnings on corrupted images, the result is checked instead
        $source = match ($mimeType) {
            'image/png'  => @imagecreatefrompng($file),
            'image/jpeg' => @imagecreatefromjpeg($file),
            'image/gif'  => @imagecreatefromgif($file),
            'image/webp' => @imagecreatefromwebp($file)
        };

        if ($source === false) {
            throw new Exception('The image could not be read, it may be corrupted or animated');
        }

        // Palette images (GIF, some PNG): convert them to true color to keep their transparency when resizing
        imagepalettetotruecolor($source);

        // Transparent square
        $icon = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($icon, false);
        imagesavealpha($icon, true);
        imagefill($icon, 0, 0, imagecolorallocatealpha($icon, 0, 0, 0, 127));

        // Fit the image into the square, centered, keeping its proportions
        $scale = min(self::SIZE / $width, self::SIZE / $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        imagecopyresampled($icon, $source, intdiv(self::SIZE - $targetWidth, 2), intdiv(self::SIZE - $targetHeight, 2), 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        $encoded = imagepng($icon, null, 9);
        $png = ob_get_clean();

        if ($encoded === false or empty($png)) {
            throw new Exception('The image could not be converted');
        }

        return $png;
    }

    /**
     *  Delete an icon from the library, the groups using it get the default icon back
     *  $type: type of the groups panel the icon is deleted from ('repo' or 'host'), for permission
     */
    public function delete(mixed $icon, string $type): void
    {
        $this->checkEditPermission($type);

        if (!self::exists($icon)) {
            throw new Exception('Icon does not exist');
        }

        $models = [
            'repo' => new \Models\Group\Group('repo'),
            'host' => new \Models\Group\Group('host')
        ];

        // The icon may be used by groups of the other type: the user must be allowed to edit them too
        foreach ($models as $groupType => $model) {
            if (!empty($model->getNamesByIcon($icon)) and !Group::allowedToEdit($groupType)) {
                throw new Exception('This icon is used by ' . ($groupType == 'repo' ? 'repositories' : 'hosts') . ' groups that you are not allowed to edit');
            }
        }

        foreach ($models as $groupType => $model) {
            if (empty($model->getNamesByIcon($icon))) {
                continue;
            }

            $model->resetIcon($icon);

            // Print the default icon back to all users
            (new \Controllers\Layout\ContainerReload())->reload($groupType == 'repo' ? 'repos/list' : 'hosts/list');
        }

        if (!unlink(self::path($icon))) {
            throw new Exception('Could not delete the icon');
        }

        History::set('Delete a group icon', category: 'group');
    }

    /**
     *  Send an icon to the browser and exit, to authenticated users only
     *  Icons are named after the hash of their content, they never change: the browser can keep them in cache
     */
    public static function serve(string $icon): never
    {
        Session::start();
        // Same rules as Session::load(): logged in, the session has not reached its timeout and the user still exists
        $authenticated = (!empty($_SESSION['username']) and !empty($_SESSION['role']) and !(isset($_SESSION['start_time']) and time() - $_SESSION['start_time'] > SESSION_TIMEOUT) and Session::userExists());
        session_write_close();

        if (!$authenticated) {
            http_response_code(403);
            exit();
        }

        if (!self::exists($icon)) {
            http_response_code(404);
            exit();
        }

        header('Content-Type: image/png');
        header('Content-Length: ' . filesize(self::path($icon)));
        header('Cache-Control: private, max-age=31536000, immutable');
        // Forbid any active content, should the file be opened directly (X-Content-Type-Options: nosniff is sent by nginx)
        header("Content-Security-Policy: default-src 'none'; sandbox");

        readfile(self::path($icon));

        exit();
    }

    /**
     *  Throw an exception if the user is not allowed to edit the groups of the specified type
     */
    private function checkEditPermission(string $type): void
    {
        if (!Group::allowedToEdit($type)) {
            throw new Exception('You are not allowed to perform this action');
        }
    }
}

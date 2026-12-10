<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program. If not, see <http://www.gnu.org/licenses/>.
*/

namespace Gibbon;

use Gibbon\Contracts\Database\Connection;
use Gibbon\Contracts\Services\Session;
use Gibbon\Data\PasswordPolicy;
use Gibbon\Filesystem\FileValidator;
use ZipArchive;

/**
 * File Upload Class
 *
 * @version v14
 * @since   v14
 */
class FileUploader
{
    const FILE_SUFFIX_NONE = 0;
    const FILE_SUFFIX_INCREMENTAL = 1;
    const FILE_SUFFIX_ALPHANUMERIC = 2;

    /**
     * Gibbon\Contracts\Database\Connection
     */
    protected $pdo ;

    /**
     * Gibbon/session
     */
    protected $session ;

    /**
     * List of allowed file types from gibbonFileExtension table
     * @var  array
     */
    protected $fileExtensions;

    /**
     * Last error generates
     * @var  int
     */
    protected $errorCode = 0;

    /**
     * Should a suffix be added to filenames?
     * @var  bool
     */
    protected $fileSuffixType = self::FILE_SUFFIX_ALPHANUMERIC;

    /**
     * Internal hard-coded array of file types that should never be allowed
     * @var  array
     */
    protected static $illegalFileExtensions = array('js','htm','html','css','php','php3','php4','php5','php7','phtml','asp','jsp','py','svg');

    /**
     * Internal hard-coded string of characters that should be removed from filenames.
     * @var  array
     */
    protected static $illegalCharactersRegex = '/[\\\~`!@%#\$%\^&\*\(\)\+=\{\}\[\]\|\:;"\'<>,\?\\/\s]/';

    /**
     * @version  v14
     * @since    v14
     * @param    Connection  $pdo
     * @param    session     $session
     */
    public function __construct(Connection $pdo, Session $session)
    {
        $this->pdo = $pdo;
        $this->session = $session;
    }

    /**
     * Get the list of hard-coded illegal extensions.
     *
     * @version  v14
     * @since    v14
     * @return   array
     */
    public static function getIllegalFileExtensions()
    {
        return self::$illegalFileExtensions;
    }

    /**
     * Upload a file from a submitted form, checking file extensions and generating a randomized name.
     *
     * @version  v14
     * @since    v14
     * @param    string  $filename    Desired filename
     * @param    string  $sourcePath  Absolute path of the temp file to upload
     * @param    string  $destinationFolder  Relative to the /uploads folder
     * @return   string|bool          Resulting path of the uploaded file, FALSE on failure.
     */
    public function upload($filename, $sourcePath, $destinationFolder = '')
    {
        $absolutePath = $this->session->get('absolutePath');

        // Trim and remove excess path info
        $filename = basename($filename);
        $filename = preg_replace(static::$illegalCharactersRegex, '', $filename);

        $destinationFolder = FileValidator::trimPath($destinationFolder);

        // Check the existence of the temp file to upload
        if (empty($sourcePath) || !file_exists($sourcePath)) {
            $this->errorCode = UPLOAD_ERR_NO_FILE;
            return false;
        }

        // Validate the file extensions
        if (empty($filename) || !$this->isFileTypeValid($filename)) {
            $this->errorCode = UPLOAD_ERR_EXTENSION;
            return false;
        }

        // Generate a default folder based on date if one isn't provided
        if (empty($destinationFolder)) {
            $destinationFolder = $this->getUploadsFolderByDate();
        }

        // Create the destination folder if it doesn't exit
        if (is_dir($absolutePath.'/'.$destinationFolder) == false) {
            $folderCreated = mkdir($absolutePath.'/'.$destinationFolder, 0755, true);

            if (!$folderCreated) {
                $this->errorCode = UPLOAD_ERR_CANT_WRITE;
                return false;
            }
        }

        // Determine the uploaded file name and path
        $destinationName = $this->getRandomizedFilename($filename, $destinationFolder);
        $relativePath = $destinationFolder.'/'.$destinationName;
        $destinationPath = $absolutePath.'/'.$relativePath;

        // Perform the upload, return the relative uplaods path
        if (move_uploaded_file($sourcePath, $destinationPath)) {
            $this->errorCode = UPLOAD_ERR_OK;
            return $relativePath;
        } else {
            $this->errorCode = UPLOAD_ERR_CANT_WRITE;
            return false;
        }
    }

    /**
     * Convenience function for handling file uploads from $_FILES array. Also handles file upload errors from POST.
     *
     * @version  v14
     * @since    v14
     * @param    array  $file  Complete $_FILES['userfile'] array
     * @param    string $fileNameChange   Desired file name, minus extensions
     * @return   string|bool
     */
    public function uploadFromPost($file, $filenameChange = '')
    {
        // Check for empty data
        if (empty($file)) {
            return false;
        }

        // Pull any existing error code from the PHP upload
        $this->errorCode = (isset($file['error'])) ? $file['error'] : UPLOAD_ERR_OK;
        if ($this->errorCode != UPLOAD_ERR_OK) {
            return false;
        }

        // Get the file name and path for passing to upload method
        $filename = (isset($file['name']))? $file['name'] : '';
        $sourcePath = (isset($file['tmp_name']))? $file['tmp_name'] : '';

        // Optionally replace the filename, keeping the previous extension
        if (!empty($filenameChange) && is_string($filenameChange)) {
            $filenameChange =  preg_replace(static::$illegalCharactersRegex, '', $filenameChange);
            $filename = $filenameChange.mb_strrchr($filename, '.');
        }

        return $this->upload($filename, $sourcePath);
    }
    
    /**
     * Convenience function for handling file uploads from ZIP archives.
     *
     * @param string $file
     * @param string $destinationFolder
     * @param array $allowedExtensions
     * @return array  Returns an array of info about uploaded files
     */
    public function uploadFromZIP($path, $destinationFolder = '', $allowedExtensions = [])
    {
        // Check for empty data
        if (empty($path) || !is_file($path)) {
            return false;
        }

        // Generate a default folder based on date if one isn't provided
        if (empty($destinationFolder)) {
            $destinationFolder = $this->getUploadsFolderByDate();
        }

        $allowedExtensions = !empty($allowedExtensions) ? $allowedExtensions : $this->getFileExtensions();
        $destinationFolder = FileValidator::trimPath($destinationFolder);
        $absolutePath = $this->session->get('absolutePath');

        // Create the destination folder if it doesn't exit
        if (is_dir($absolutePath.'/'.$destinationFolder) == false) {
            $folderCreated = mkdir($absolutePath.'/'.$destinationFolder, 0755, true);
            if (!$folderCreated) {
                $this->errorCode = UPLOAD_ERR_CANT_WRITE;
                return false;
            }
        }

        $zip = new ZipArchive();
        $files = [];

        if ($zip->open($path) === true) {

            for ($i = 0; $i < $zip->numFiles; ++$i) {
                if (substr($zip->getNameIndex($i), 0, 8) == '__MACOSX') {
                    continue;
                }

                $filename = $zip->getNameIndex($i);
                $extension = mb_substr(mb_strrchr(strtolower($filename), '.'), 1);

                // Filter allowed files by extension
                if (empty($filename) || !in_array($extension, $allowedExtensions)) {
                    continue;
                }

                $destinationName = $this->getRandomizedFilename(basename($filename), $absolutePath.'/'.$destinationFolder);
                $relativePath = $destinationFolder.'/'.$destinationName;

                if (@copy('zip://'.$path.'#'.$filename, $absolutePath.'/'.$relativePath)) {
                    $files[] = [
                        'filename' => $destinationName,
                        'extension' => $extension,
                        'originalName' => basename($filename),
                        'relativePath' => $relativePath,
                        'absolutePath' => $absolutePath.'/'.$relativePath,
                    ];
                }
            }
        }

        return $files;
    }

    /**
     * Resize images on upload.
     *
     * @param array $file
     * @param string $filenameChange
     * @param int $maxSize
     * @param int $quality
     * @return string
     */
    public function uploadAndResizeImage($file, $filenameChange = '', $maxSize = 1024, $quality = 80)
    {
        // Check for empty data
        if (empty($file['tmp_name'])) {
            return false;
        }

        $file['tmp_name'] = $this->resizeImage($file['tmp_name'], $file['tmp_name'], $maxSize, $quality);

        return $this->uploadFromPost($file, $filenameChange);
    }

    /**
     * Resize an image from the sourcePath, placing the new image in the destPath.
     *
     * @param string $sourcePath
     * @param string $destPath
     * @param int $maxSize
     * @param int $quality
     * @return string|false
     */
    public function resizeImage($sourcePath, $destPath, $maxSize = 1024, $quality = 80, $zoom = 100, $focalX = 50, $focalY = 50)
    {
        // Use the file name only: temp paths can contain dots in folder names
        // (e.g. /home/123.cloudwaysapps.com/app/tmp/phpAbC123)
        $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        if (!empty($extension) && !in_array($extension, $this->getFileExtensions('Graphics/Design'))) {
            return $sourcePath;
        }

        if (!function_exists('getimagesize') || !function_exists('imagecreatefromstring')) {
            return $sourcePath;
        }

        $imageInfo = getimagesize($sourcePath);
        if ($imageInfo === false) {
            return $sourcePath;
        }

        if ($imageInfo[0] <= $maxSize && $imageInfo[1] <= $maxSize) {
            return $sourcePath;
        }

        $originalSourcePath = $sourcePath;

        // If the extension is empty for a temporary file, detect the image type and assign the correct extension
        if (empty($extension)) {

            $mimeToExtension = [
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG  => 'png',
                IMAGETYPE_GIF  => 'gif',
                IMAGETYPE_WEBP => 'webp',
            ];

            $mimeType = $imageInfo[2];
            $extension = $mimeToExtension[$mimeType] ?? 'jpg';

            if (!in_array($extension, $this->getFileExtensions('Graphics/Design'))) {
                return $sourcePath;
            }

            $tempPath = $sourcePath . '.' . $extension;
            rename($sourcePath, $tempPath);
            $sourcePath = $tempPath;
        }

        $width = $srcWidth = $imageInfo[0];
        $height = $srcHeight = $imageInfo[1];
        $ratio = $height / $width;
        $maxWidth = $maxHeight = $maxSize;
        $srcX = $srcY = $destX = $destY = 0;

        // New crop if needed
        if ($maxSize == 480) {
            if ($ratio < 1.2) {
                $srcWidth = $height / 1.2;
                $srcX = ($width - $srcWidth) / 2;
            }
            else if ($ratio > 1.4) {
                $srcHeight = $width * 1.4;
                $srcY = ($height - $srcHeight) / 2;
            }
        } else {
            $maxWidth = $ratio < 1 ? $maxSize : $maxSize/$ratio;
            $maxHeight = $ratio < 1 ? $maxSize*$ratio : $maxSize;
        }

        $destWidth = $srcWidth;
        $destHeight = $srcHeight;

        // New compressed image if needed
        if ($srcWidth > $maxWidth) {
            $newRatio = $maxWidth / $srcWidth;
            $destWidth = $maxWidth;
            $destHeight = $srcHeight * $newRatio;
        }
        if ($srcHeight > $maxHeight) {
            $newRatio = $maxHeight / $srcHeight;
            $destHeight = $maxHeight;
            $destWidth = $srcWidth * $newRatio;
        }

        // Zoom and focal adjustments
        if ($zoom != 100) {
            $srcWidth = $destWidth / ($zoom / 100.0);
            $srcX = ($width - $srcWidth) * ($focalX / 100.0);

            $srcHeight = $destHeight / ($zoom / 100.0);
            $srcY = ($height - $srcHeight) * ($focalY / 100.0);
        }

        // Create and output the image
        $resized = false;
        if ($src = imagecreatefromstring(file_get_contents($sourcePath))) {
            
            $destWidth = (int)round($destWidth);
            $destHeight = (int)round($destHeight);
            $srcWidth = (int)round($srcWidth);
            $srcHeight = (int)round($srcHeight);
            $srcX = (int)round($srcX);
            $srcY = (int)round($srcY);
            
            $dst = imagecreatetruecolor($destWidth, $destHeight);

            imagecopyresampled($dst, $src, $destX, $destY, $srcX, $srcY, $destWidth, $destHeight, $srcWidth, $srcHeight);

            // Handle Exif rotation
            if (function_exists('exif_read_data')) {
                $imageType = exif_imagetype($sourcePath);
                $exif = $imageType <= 3 ? @exif_read_data($sourcePath) : [];
                if (!empty($exif['Orientation'])) {
                    switch ($exif['Orientation']) {
                        case 3:
                            $dstRotate = imagerotate($dst, 180, 0);
                            break;
                        case 6:
                            $dstRotate = imagerotate($dst, -90, 0);
                            break;
                        case 8:
                            $dstRotate = imagerotate($dst, 90, 0);
                            break;
                    } 

                    if (!empty($dstRotate)) {
                        $dst = $dstRotate;
                    }
                }
            }

            if ($extension == 'png') {
                $resized = imagepng($dst, $destPath);
            } else {
                $resized = imagejpeg($dst, $destPath, $quality);
            }

            if ($src) imagedestroy($src);
            if ($dst) imagedestroy($dst);
        }

        // Tidy up the temporary copy: if the resized image was written to the
        // original location (source == dest), discard the copy; otherwise put
        // the original file back where it was.
        if (isset($tempPath)) {
            if ($resized && $destPath === $originalSourcePath && $tempPath !== $destPath) {
                unlink($tempPath);
            } else {
                rename($tempPath, $originalSourcePath);
            }
        }

        return $destPath;
    }

    /**
     * Get an absolute uploads folder path based on UNIX timestamp.
     *
     * @version  v14
     * @since    v14
     * @param    string  $timestamp
     * @return   string|bool Returns the path, FALSE on failure.
     */
    public function getUploadsFolderByDate($timestamp = 0)
    {
        if (empty($timestamp)) $timestamp = time();

        return 'uploads/'.date('Y', $timestamp).'/'.date('m', $timestamp);
    }

    /**
     * Randomize the provided filename by adding an alphanumeric string and ensuring uniqueness.
     *
     * @version  v14
     * @since    v14
     * @param    string  $filename
     * @return   string|bool  Returns the filename, FALSE on failure.
     */
    public function getRandomizedFilename($filename, $destinationFolder)
    {
        if ($this->fileSuffixType == self::FILE_SUFFIX_NONE) {
            return $filename;
        }

        $extension = mb_substr(mb_strrchr(strtolower($filename), '.'), 1);

        $name = mb_substr($filename, 0, mb_strrpos($filename, '.'));
        $name = preg_replace(static::$illegalCharactersRegex, '', $name);
        $name = mb_substr($name, 0, 40);

        // Use password policy to generate random string
        $randStrGenerator = new PasswordPolicy(true, true, false, 16);

        for ($count = 0; $count < 100; $count++) {
            if ($this->fileSuffixType == self::FILE_SUFFIX_INCREMENTAL) {
                $suffix = ($count > 0)? '_'.$count : '';
            } else {
                $suffix = '_'.$randStrGenerator->generate();
            }

            $randomizedFilename = $name.$suffix.'.'.$extension;

            if (!(file_exists($destinationFolder.'/'.$randomizedFilename))) {
                return $randomizedFilename;
            }
        }

        return false;
    }

    /**
     * Lazy load an array of the File Extensions from DB. Optionally loads specific types of extensions (accepts array or CSV list).
     *
     * @version  v14
     * @since    v14
     * @return   array
     */
    public function getFileExtensions($type = '')
    {
        if (!isset($this->fileExtensions) || !empty($type)) {
            $this->fileExtensions = array();

            if (!empty($type)) {
                $type = (is_array($type))? implode(',', $type) : $type;
                $type = preg_replace('/[^a-zA-Z\-\_\/\s\,]/', '', $type);

                $data = array('types' => strtolower($type));
                $sql = "SELECT LOWER(extension) FROM gibbonFileExtension WHERE FIND_IN_SET(LOWER(type), :types) ORDER BY type, name";
            } else {
                $data = array();
                $sql = "SELECT LOWER(extension) FROM gibbonFileExtension ORDER BY type, name";
            }

            $result = $this->pdo->select($sql, $data);

            if ($result && $result->rowCount() > 0) {
                $fileExtensionsPreFilter = $result->fetchAll(\PDO::FETCH_COLUMN, 0);

                foreach ($fileExtensionsPreFilter as $extension) {
                    // Prevent illegal file extensions
                    if (!in_array($extension, $this->getIllegalFileExtensions())) {
                        array_push($this->fileExtensions, $extension);
                    }
                }
            }
        }

        return $this->fileExtensions;
    }

    /**
     * Get the valid extensions as CSV; helper method for validation fields.
     *
     * @version  v14
     * @since    v14
     * @return   array
     */
    public function getFileExtensionsCSV()
    {
        return implode(',', array_map(function ($str) { return "'.".$str."'"; }, $this->getFileExtensions()));
    }

    /**
     * Set the file extensions from an array. Overrides the list normally retrieved from the database.
     *
     * @version  v14
     * @since    v14
     * @param    array  $extensions
     */
    public function setFileExtensions($extensions)
    {
        if (empty($extensions) || !is_array($extensions)) return false;

        $this->fileExtensions = array();

        foreach ($extensions as $extension) {
            if (!in_array($extension, $this->getIllegalFileExtensions())) {
                array_push($this->fileExtensions, $extension);
            }
        }

        return true;
    }

    /**
     * Checks the extension of the filename provided against the list of valid extensions. Handle extensions without full filename.
     *
     * @version  v14
     * @since    v14
     * @param    string  $filename
     * @return   bool
     */
    public function isFileTypeValid($filename)
    {
        if (mb_stripos($filename, '.') !== false) {
            $extension = mb_substr(mb_strrchr(strtolower($filename), '.'), 1);
        } else {
            $extension = strtolower($filename);
        }

        if (in_array($extension, $this->getIllegalFileExtensions())) {
            return false;
        }

        return in_array($extension, $this->getFileExtensions());
    }

    public function setFileSuffixType($value)
    {
        $this->fileSuffixType = $value;
    }

    /**
     * Resolve a stored upload path for this installation.
     */
    public function resolveUploadPath(string $filePath): ?string
    {
        return FileValidator::resolveStoredPath((string) $this->session->get('absolutePath'), $filePath);
    }
    
    /**
     * Record file upload tracking with metadata extraction
     * @param string $uploadedPath Relative path of the uploaded file
     * @return array|null File metadata
     */
    public function getFileMetaData($uploadedPath)
    {
        $uploadedPath = FileValidator::trimPath((string) $uploadedPath);
        $fullPath = FileValidator::resolveStoredPath((string) $this->session->get('absolutePath'), $uploadedPath);
        if ($fullPath === null) {
            return null;
        }

        $metaData = [];

        // Extract metadata
        $metaData['filePath'] = $uploadedPath;
        $metaData['absolutePath'] = $fullPath;

        $pathInfo = pathinfo($uploadedPath);
        $metaData['fileName'] = $pathInfo['basename'] ?? '';
        $metaData['fileExtension'] = $pathInfo['extension'] ?? '';
        $metaData['fileSize'] = filesize($fullPath);
        $metaData['mimeType'] = mime_content_type($fullPath);
        $metaData['gibbonPersonIDOwner'] = $this->session->get('gibbonPersonID');

        // Skip if required data is missing
        if (empty($metaData['fileSize']) || empty($metaData['mimeType']) || empty($metaData['fileName']) || empty($metaData['fileExtension'])) {
            return null;
        }

        return $metaData;
    }

    /**
     * Return the last error generated by the uploader.
     *
     * @version  v14
     * @since    v14
     * @return   int
     */
    public function getLastError()
    {
        switch ($this->errorCode) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $message = __('The uploaded file exceeds the maximum file size.');
                break;
            case UPLOAD_ERR_NO_FILE:
            case UPLOAD_ERR_PARTIAL:
                $message = __('The uploaded file was missing or only partially uploaded.');
                break;
            case UPLOAD_ERR_NO_TMP_DIR:
                $message = __('System configuration is missing a temporary folder, or folder is unwritable.');
                break;
            case UPLOAD_ERR_CANT_WRITE:
                $message = __('Failed to write file to disk.');
                break;
            case UPLOAD_ERR_EXTENSION:
                $message = __('File upload prevented due to an invalid extension.');
                break;
            case UPLOAD_ERR_OK:
                $message = '';
                break;

            default:
                $message = __('Unknown upload error.');
                break;
        }

        return $message;
    }
}

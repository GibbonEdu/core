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

namespace Gibbon\Filesystem;

use Gibbon\FileUploader;

/**
 * Static checks for stored file paths.
 *
 * @version v31
 * @since   v31
 */
class FileValidator
{
    /**
     * Trim and join path segments without leading or trailing slashes.
     */
    public static function trimPath(string $path, string $filePath = ''): string
    {
        $path = trim(str_replace('\\', '/', $path), ' /');
        $filePath = trim(str_replace('\\', '/', $filePath), ' /');

        if ($path === '') {
            return $filePath;
        }
        if ($filePath === '') {
            return $path;
        }

        return $path.'/'.$filePath;
    }

    /**
     * Resolve a stored upload path to a real file inside the uploads directory.
     */
    public static function resolveStoredPath(string $root, string $filePath): ?string
    {
        $filePath = self::trimPath($filePath);
        if ($filePath === '' || str_contains($filePath, "\0") || str_contains($filePath, ':')) {
            return null;
        }

        $segments = explode('/', $filePath);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                return null;
            }
        }

        if (($segments[0] ?? '') !== 'uploads') {
            return null;
        }

        $extension = strtolower((string) pathinfo($filePath, PATHINFO_EXTENSION));
        if ($extension === '' || in_array($extension, FileUploader::getIllegalFileExtensions(), true)) {
            return null;
        }

        $root = rtrim(str_replace('\\', '/', $root), '/');
        $realPath = self::realPathInside($root.'/'.$filePath, $root.'/uploads');

        return !empty($realPath) && is_file($realPath) ? $realPath : null;
    }

    /**
     * Real path when it is the directory itself or a file inside it, otherwise null.
     */
    public static function realPathInside(string $path, string $directory): ?string
    {
        $path = realpath(str_replace('\\', '/', $path));
        $directory = realpath(str_replace('\\', '/', $directory));
        if ($path === false || $directory === false) {
            return null;
        }

        $pathCompare = rtrim(str_replace('\\', '/', $path), '/');
        $directoryCompare = rtrim(str_replace('\\', '/', $directory), '/');
        if (DIRECTORY_SEPARATOR === '\\') {
            $pathCompare = strtolower($pathCompare);
            $directoryCompare = strtolower($directoryCompare);
        }

        if ($pathCompare !== $directoryCompare && !str_starts_with($pathCompare, $directoryCompare.'/')) {
            return null;
        }

        return str_replace('\\', '/', $path);
    }
}

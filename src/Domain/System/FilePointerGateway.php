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

namespace Gibbon\Domain\System;

use Gibbon\Domain\Traits\TableAware;
use Gibbon\Domain\QueryableGateway;

/**
 * File Pointer Gateway
 *
 * @version v31
 * @since   v31
 */
class FilePointerGateway extends QueryableGateway
{
    use TableAware;

    private static $tableName = 'gibbonFilePointer';
    private static $primaryKey = 'gibbonFilePointerID';
    private static $searchableColumns = [];
  
    public function getFileAndPointerID(string $foreignTable, int|string $foreignTableID, string $foreignColumn, bool $lock = false)
    {
        $data = ['foreignTable' => $foreignTable, 'foreignTableID' => $foreignTableID, 'foreignColumn' => $foreignColumn];

        $sql = "SELECT gibbonFilePointer.gibbonFilePointerID, gibbonFile.gibbonFileID, gibbonFile.filePath
                FROM gibbonFilePointer
                JOIN gibbonFile ON (gibbonFilePointer.gibbonFileID = gibbonFile.gibbonFileID)
                WHERE gibbonFilePointer.foreignTable = :foreignTable
                AND gibbonFilePointer.foreignTableID = :foreignTableID
                AND gibbonFilePointer.foreignColumn = :foreignColumn";
        if ($lock) {
            $sql .= " FOR UPDATE";
        }

        return $this->db()->selectOne($sql, $data);
    }

    public function countPointersByFileID(int $gibbonFileID, bool $lock = false)
    {
        $data = ['gibbonFileID' => $gibbonFileID];
        $sql = "SELECT COUNT(*) AS count FROM gibbonFilePointer WHERE gibbonFileID = :gibbonFileID";
        if ($lock) {
            $sql .= " FOR UPDATE";
        }

        return $this->db()->select($sql, $data);
    }

    public function selectByRecordIDs(string $foreignTable, array $foreignTableIDs)
    {
        $foreignTableIDs = array_values(array_filter($foreignTableIDs, function ($id) {
            return is_scalar($id) && !is_bool($id) && $id !== '';
        }));

        if ($foreignTable === '' || $foreignTableIDs === []) {
            $sql = "SELECT gibbonFilePointerID FROM gibbonFilePointer WHERE gibbonFilePointerID = :gibbonFilePointerID";
            return $this->db()->select($sql, ['gibbonFilePointerID' => '']);
        }

        $data = ['foreignTable' => $foreignTable];
        $keys = [];
        foreach ($foreignTableIDs as $i => $id) {
            $data['id'.$i] = $id;
            $keys[] = ':id'.$i;
        }

        $sql = "SELECT gibbonFilePointer.gibbonFilePointerID, gibbonFilePointer.gibbonFileID, gibbonFilePointer.foreignTable, gibbonFilePointer.foreignTableID, gibbonFilePointer.foreignColumn, gibbonFile.filePath
                FROM gibbonFilePointer
                JOIN gibbonFile ON (gibbonFile.gibbonFileID = gibbonFilePointer.gibbonFileID)
                WHERE gibbonFilePointer.foreignTable = :foreignTable
                AND gibbonFilePointer.foreignTableID IN (".implode(', ', $keys).")";

        return $this->db()->select($sql, $data);
    }
}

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

namespace Gibbon\Domain\User;

use Gibbon\Domain\QueryableGateway;
use Gibbon\Domain\Traits\TableAware;

/**
 * PersonReset Gateway
 *
 * @version v31
 * @since   v31
 */
class PersonResetGateway extends QueryableGateway
{
    use TableAware;

    private static $tableName = 'gibbonPersonReset';
    private static $primaryKey = 'gibbonPersonResetID';

    private static $searchableColumns = [];

    /**
     * Creates a new reset request for a person, replacing any existing requests.
     *
     * Only a hash of the key is stored, so a copy of the table cannot be used to reset a password.
     * The key is random and long enough that it does not need a slow hash or a salt.
     *
     * @param string|int $gibbonPersonID
     * @return array The ID (zero padded, as used in the reset link) and the key to send to the user.
     * @throws \PDOException
     */
    public function createReset($gibbonPersonID): array
    {
        $key = bin2hex(random_bytes(20));

        $this->deleteWhere(['gibbonPersonID' => $gibbonPersonID]);
        $gibbonPersonResetID = $this->insert(['gibbonPersonID' => $gibbonPersonID, 'key' => self::hashKey($key)]);

        return [
            'gibbonPersonResetID' => str_pad($gibbonPersonResetID, 12, '0', STR_PAD_LEFT),
            'key' => $key,
        ];
    }

    /**
     * Gets a reset request only if the key matches and the request is still fresh.
     *
     * Freshness is checked in SQL with NOW() so it uses the same clock and timezone as the
     * stored timestamp. The key from the link is hashed and compared in PHP with hash_equals().
     *
     * @param mixed $gibbonPersonResetID
     * @param mixed $key
     * @param int $days Number of days a request stays valid.
     * @return array The reset record, or an empty array if it is missing, stale or the key is wrong.
     */
    public function getValidReset($gibbonPersonResetID, $key, int $days = 2): array
    {
        if (!is_scalar($gibbonPersonResetID) || !is_string($key) || $gibbonPersonResetID === '' || $key === '') {
            return [];
        }

        $data = ['gibbonPersonResetID' => $gibbonPersonResetID, 'days' => $days];
        $sql = "SELECT * FROM gibbonPersonReset
                WHERE gibbonPersonResetID=:gibbonPersonResetID
                AND timestamp > DATE_SUB(NOW(), INTERVAL :days DAY)";

        $reset = $this->db()->selectOne($sql, $data);

        if (empty($reset) || !hash_equals((string) $reset['key'], self::hashKey($key))) {
            return [];
        }

        return $reset;
    }

    /**
     * Checks if a person has a reset request created within the last number of minutes.
     *
     * @param string|int $gibbonPersonID
     * @param int $minutes
     * @return bool
     */
    public function hasRecentResetByPerson($gibbonPersonID, int $minutes = 5): bool
    {
        $data = ['gibbonPersonID' => $gibbonPersonID, 'minutes' => $minutes];
        $sql = "SELECT COUNT(*) FROM gibbonPersonReset
                WHERE gibbonPersonID=:gibbonPersonID
                AND timestamp >= DATE_SUB(NOW(), INTERVAL :minutes MINUTE)";

        return (int) $this->db()->selectOne($sql, $data) > 0;
    }

    /**
     * Hashes a reset key for storage and comparison.
     *
     * @param string $key
     * @return string
     */
    public static function hashKey(string $key): string
    {
        return hash('sha256', $key);
    }
}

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

use Gibbon\Contracts\Database\Connection;
use Gibbon\Database\Migrations\Migration;

/**
 * Country Names - updates saved values that still use a country's old name, after
 * the gibbonCountry renames in CHANGEDB.php, so forms show them as selected.
 */
class CountryNames extends Migration
{
    protected $db;

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    public function migrate()
    {
        $names = [
            'Swaziland'                                  => 'Eswatini',
            'Turkey'                                     => 'Türkiye',
            'Czech Republic'                             => 'Czechia',
            'Cape Verde'                                 => 'Cabo Verde',
            'Serbia, Republic of'                        => 'Serbia',
            'Reunion'                                    => 'Réunion',
            'Heard Island and Mcdonald Islands'          => 'Heard Island and McDonald Islands',
            'Virgin Islands, U.s.'                       => 'Virgin Islands, U.S.',
            'Macedonia, the Former Yugoslav Republic of' => 'North Macedonia',
            // countryOfBirth is varchar(30), so this name was saved cut short there
            'Macedonia, the Former Yugoslav'             => 'North Macedonia',
        ];

        $fields = [
            'gibbonPerson'               => ['address1Country', 'address2Country', 'countryOfBirth'],
            'gibbonPersonUpdate'         => ['address1Country', 'address2Country', 'countryOfBirth'],
            'gibbonFamily'               => ['homeAddressCountry'],
            'gibbonFamilyUpdate'         => ['homeAddressCountry'],
            'gibbonStaff'                => ['countryOfOrigin'],
            'gibbonStaffUpdate'          => ['countryOfOrigin'],
            'gibbonPersonalDocument'     => ['country'],
            'gibbonApplicationForm'      => ['homeAddressCountry', 'countryOfBirth'],
            'gibbonStaffApplicationForm' => ['homeAddressCountry', 'countryOfBirth'],
        ];

        $partialFail = false;

        foreach ($fields as $table => $columns) {
            foreach ($columns as $column) {
                foreach ($names as $old => $new) {
                    $success = $this->db->update("UPDATE `$table` SET `$column`=:new WHERE `$column`=:old", ['old' => $old, 'new' => $new]);
                    $partialFail = $partialFail || !$success;
                }
            }
        }

        // The school's country, which is also used to find its dialling code
        foreach ($names as $old => $new) {
            $success = $this->db->update("UPDATE `gibbonSetting` SET `value`=:new WHERE `scope`='System' AND `name`='country' AND `value`=:old", ['old' => $old, 'new' => $new]);
            $partialFail = $partialFail || !$success;
        }

        return !$partialFail;
    }
}

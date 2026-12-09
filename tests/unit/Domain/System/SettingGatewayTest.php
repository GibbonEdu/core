<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

For the full copyright and license information, please view the LICENSE
file that was distributed with this source code.
*/

namespace Gibbon\Domain\System;

use Gibbon\Contracts\Database\Connection;
use Gibbon\Database\Result;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Gibbon\Domain\System\SettingGateway::getOrCreateSetting
 */
class SettingGatewayTest extends TestCase
{
    private $db;
    private $gateway;

    public function setUp(): void
    {
        $this->db = $this->createMock(Connection::class);
        $this->gateway = new SettingGateway($this->db);
    }

    public function testExistingSettingIsReturnedWithoutInsertingARow(): void
    {
        $this->db->method('select')->willReturn($this->resultWithValue('Y'));
        $this->db->expects($this->never())->method('statement');

        $this->assertSame('Y', $this->gateway->getOrCreateSetting('System Admin', 'maintenanceMode', 'Maintenance', '', 'N'));
    }

    public function testAnEmptyStoredValueIsNotTreatedAsMissing(): void
    {
        $this->db->method('select')->willReturn($this->resultWithValue(''));
        $this->db->expects($this->never())->method('statement');

        $this->assertSame('', $this->gateway->getOrCreateSetting('System Admin', 'fileUpdaterBackup', 'File Updater Backup', '', 'idle'));
    }

    public function testMissingSettingIsCreatedWithTheGivenDetailsAndDefault(): void
    {
        $this->db->method('select')->willReturnOnConsecutiveCalls(
            $this->resultWithoutRows(),
            $this->resultWithValue('idle')
        );
        $this->db->expects($this->once())
            ->method('statement')
            ->willReturnCallback(function ($sql, $bindings) {
                $this->assertStringContainsString('INSERT IGNORE INTO gibbonSetting', $sql);
                $this->assertSame([
                    'scope' => 'System Admin',
                    'name' => 'fileUpdater',
                    'nameDisplay' => 'File Updater Status',
                    'description' => 'Tracks the current stage of the file updater.',
                    'value' => 'idle',
                ], $bindings);

                return true;
            });

        $this->assertSame('idle', $this->gateway->getOrCreateSetting('System Admin', 'fileUpdater', 'File Updater Status', 'Tracks the current stage of the file updater.', 'idle'));
    }

    public function testMissingSettingUsesAnEmptyDefaultWhenNoneIsGiven(): void
    {
        $this->db->method('select')->willReturnOnConsecutiveCalls(
            $this->resultWithoutRows(),
            $this->resultWithValue('')
        );
        $this->db->expects($this->once())
            ->method('statement')
            ->with($this->anything(), $this->callback(fn ($bindings) => $bindings['value'] === ''));

        $this->assertSame('', $this->gateway->getOrCreateSetting('System Admin', 'backgroundUpdateProgress', 'Background Update Progress', ''));
    }

    public function testMissingSettingReturnsTheDefaultWhenItCannotBeReadBack(): void
    {
        $this->db->method('select')->willReturn($this->resultWithoutRows());
        $this->db->expects($this->once())->method('statement')->willReturn(true);

        $this->assertSame('idle', $this->gateway->getOrCreateSetting('System Admin', 'fileUpdater', 'File Updater Status', '', 'idle'));
    }

    private function resultWithValue(string $value): Result
    {
        $result = $this->createMock(Result::class);
        $result->method('isNotEmpty')->willReturn(true);
        $result->method('fetchColumn')->willReturn($value);

        return $result;
    }

    private function resultWithoutRows(): Result
    {
        $result = $this->createMock(Result::class);
        $result->method('isNotEmpty')->willReturn(false);

        return $result;
    }
}

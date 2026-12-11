<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

For the full copyright and license information, please view the LICENSE
file that was distributed with this source code.
*/

namespace Gibbon\Domain\User;

use Gibbon\Contracts\Database\Connection;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Gibbon\Domain\User\PersonResetGateway
 */
class PersonResetGatewayTest extends TestCase
{
    private const KEY = '0123456789abcdef0123456789abcdef01234567';

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject&Connection
     */
    private $db;

    /**
     * @var PersonResetGateway
     */
    private $gateway;

    public function setUp(): void
    {
        $this->db = $this->createMock(Connection::class);
        $this->gateway = new PersonResetGateway($this->db);
    }

    private function resetRow(string $storedKey): array
    {
        return [
            'gibbonPersonResetID' => '000000000007',
            'gibbonPersonID' => '0000000001',
            'key' => $storedKey,
            'timestamp' => '2026-12-07 09:00:00',
        ];
    }

    public function testHashKeyIsSha256(): void
    {
        $hash = PersonResetGateway::hashKey(self::KEY);

        $this->assertSame(hash('sha256', self::KEY), $hash);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash);
        $this->assertNotSame($hash, PersonResetGateway::hashKey(self::KEY.'x'));
    }

    public function testGetValidResetReturnsRecordWhenKeyMatchesStoredHash(): void
    {
        $row = $this->resetRow(PersonResetGateway::hashKey(self::KEY));
        $this->db->expects($this->once())->method('selectOne')->willReturn($row);

        $this->assertSame($row, $this->gateway->getValidReset('000000000007', self::KEY));
    }

    public function testGetValidResetChecksFreshnessInSqlWithTheGivenNumberOfDays(): void
    {
        $this->db->expects($this->exactly(2))
            ->method('selectOne')
            ->willReturnCallback(function ($sql, $bindings) {
                $this->assertStringContainsString('NOW()', $sql);
                $this->assertStringContainsString('INTERVAL :days DAY', $sql);
                $this->assertSame('000000000007', $bindings['gibbonPersonResetID']);
                $this->assertArrayNotHasKey('key', $bindings, 'The key must not be sent to the database');

                return [];
            });

        $this->gateway->getValidReset('000000000007', self::KEY);
        $this->gateway->getValidReset('000000000007', self::KEY, 5);
    }

    public function testGetValidResetUsesTwoDaysByDefault(): void
    {
        $this->db->method('selectOne')->willReturnCallback(function ($sql, $bindings) {
            $this->assertSame(2, $bindings['days']);

            return [];
        });

        $this->gateway->getValidReset('000000000007', self::KEY);
    }

    public function testGetValidResetReturnsEmptyWhenRecordIsMissingOrStale(): void
    {
        $this->db->method('selectOne')->willReturn([]);

        $this->assertSame([], $this->gateway->getValidReset('000000000007', self::KEY));
    }

    public function testGetValidResetRejectsWrongKey(): void
    {
        $this->db->method('selectOne')->willReturn($this->resetRow(PersonResetGateway::hashKey(self::KEY)));

        $this->assertSame([], $this->gateway->getValidReset('000000000007', 'wrong'));
    }

    public function testGetValidResetRejectsTheStoredHashUsedAsTheKey(): void
    {
        $storedHash = PersonResetGateway::hashKey(self::KEY);
        $this->db->method('selectOne')->willReturn($this->resetRow($storedHash));

        $this->assertSame([], $this->gateway->getValidReset('000000000007', $storedHash));
    }

    public function testGetValidResetRejectsAnUnhashedStoredKey(): void
    {
        $this->db->method('selectOne')->willReturn($this->resetRow(self::KEY));

        $this->assertSame([], $this->gateway->getValidReset('000000000007', self::KEY));
    }

    /**
     * @dataProvider invalidInputProvider
     */
    public function testGetValidResetRejectsInvalidInputWithoutQuerying($id, $key): void
    {
        $this->db->expects($this->never())->method('selectOne');

        $this->assertSame([], $this->gateway->getValidReset($id, $key));
    }

    public function invalidInputProvider(): array
    {
        return [
            'array key'      => ['000000000007', ['a']],
            'null key'       => ['000000000007', null],
            'int key'        => ['000000000007', 123],
            'empty key'      => ['000000000007', ''],
            'empty id'       => ['', self::KEY],
            'array id'       => [['1'], self::KEY],
            'null id'        => [null, self::KEY],
            'both empty'     => ['', ''],
        ];
    }

    public function testHasRecentResetByPersonBindsValuesAndUsesSqlTime(): void
    {
        $this->db->expects($this->once())
            ->method('selectOne')
            ->willReturnCallback(function ($sql, $bindings) {
                $this->assertStringContainsString('NOW()', $sql);
                $this->assertStringContainsString('INTERVAL :minutes MINUTE', $sql);
                $this->assertSame('0000000001', $bindings['gibbonPersonID']);
                $this->assertSame(10, $bindings['minutes']);

                return '1';
            });

        $this->assertTrue($this->gateway->hasRecentResetByPerson('0000000001', 10));
    }

    public function testHasRecentResetByPersonDefaultsToFiveMinutes(): void
    {
        $this->db->method('selectOne')->willReturnCallback(function ($sql, $bindings) {
            $this->assertSame(5, $bindings['minutes']);

            return 0;
        });

        $this->gateway->hasRecentResetByPerson('0000000001');
    }

    /**
     * @dataProvider recentCountProvider
     */
    public function testHasRecentResetByPersonReturnsBoolean($count, bool $expected): void
    {
        $this->db->method('selectOne')->willReturn($count);

        $this->assertSame($expected, $this->gateway->hasRecentResetByPerson('0000000001', 5));
    }

    public function recentCountProvider(): array
    {
        return [
            'none as int'    => [0, false],
            'none as string' => ['0', false],
            'one as string'  => ['1', true],
            'several'        => [3, true],
        ];
    }

    public function testCreateResetDeletesOldRequestsBeforeInserting(): void
    {
        $calls = [];

        $this->db->expects($this->once())
            ->method('delete')
            ->willReturnCallback(function ($sql, $bindings) use (&$calls) {
                $calls[] = 'delete';
                $this->assertContains('0000000001', $bindings);

                return true;
            });

        $this->db->expects($this->once())
            ->method('insert')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'insert';

                return '7';
            });

        $this->gateway->createReset('0000000001');

        $this->assertSame(['delete', 'insert'], $calls);
    }

    public function testCreateResetStoresOnlyTheHashOfTheKey(): void
    {
        $inserted = [];
        $this->db->method('delete')->willReturn(true);
        $this->db->method('insert')->willReturnCallback(function ($sql, $bindings) use (&$inserted) {
            $inserted = $bindings;

            return '7';
        });

        $reset = $this->gateway->createReset('0000000001');

        $this->assertSame('000000000007', $reset['gibbonPersonResetID']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $reset['key']);

        $this->assertSame('0000000001', $inserted['gibbonPersonID']);
        $this->assertSame(PersonResetGateway::hashKey($reset['key']), $inserted['key']);
        $this->assertNotSame($reset['key'], $inserted['key'], 'The raw key must not be stored');
        $this->assertNotContains($reset['key'], $inserted);
    }

    public function testCreateResetGeneratesADifferentKeyEachTime(): void
    {
        $this->db->method('delete')->willReturn(true);
        $this->db->method('insert')->willReturn('7');

        $first = $this->gateway->createReset('0000000001');
        $second = $this->gateway->createReset('0000000001');

        $this->assertNotSame($first['key'], $second['key']);
    }

    public function testCreatedKeyIsAcceptedByGetValidReset(): void
    {
        $storedKey = null;
        $this->db->method('delete')->willReturn(true);
        $this->db->method('insert')->willReturnCallback(function ($sql, $bindings) use (&$storedKey) {
            $storedKey = $bindings['key'];

            return '7';
        });
        $this->db->method('selectOne')->willReturnCallback(function () use (&$storedKey) {
            return $this->resetRow($storedKey);
        });

        $reset = $this->gateway->createReset('0000000001');

        $this->assertNotEmpty($this->gateway->getValidReset($reset['gibbonPersonResetID'], $reset['key']));
        $this->assertSame([], $this->gateway->getValidReset($reset['gibbonPersonResetID'], $storedKey));
    }
}

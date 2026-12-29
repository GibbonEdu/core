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
use PHPUnit\Framework\TestCase;

/**
 * @covers \Gibbon\Domain\System\LogGateway::countRecentByIPAndTitle
 */
class LogGatewayTest extends TestCase
{
    private $db;
    private $gateway;

    public function setUp(): void
    {
        $this->db = $this->createMock(Connection::class);
        $this->gateway = new LogGateway($this->db);
    }

    public function testCountRecentByIPAndTitleBindsValuesAndUsesSqlTime(): void
    {
        $this->db->expects($this->once())
            ->method('selectOne')
            ->willReturnCallback(function ($sql, $bindings) {
                $this->assertStringContainsString('NOW()', $sql);
                $this->assertStringContainsString('INTERVAL :minutes MINUTE', $sql);
                $this->assertStringContainsString('FIND_IN_SET(title, :titleList)', $sql);
                $this->assertSame('203.0.113.9', $bindings['ip']);
                $this->assertSame('Title One,Title Two', $bindings['titleList']);
                $this->assertSame(60, $bindings['minutes']);

                return '4';
            });

        $this->assertSame(4, $this->gateway->countRecentByIPAndTitle('203.0.113.9', ['Title One', 'Title Two'], 60));
    }

    public function testCountRecentByIPAndTitleShortensLongAddressesToTheColumnLength(): void
    {
        $this->db->method('selectOne')->willReturnCallback(function ($sql, $bindings) {
            $this->assertSame('2001:db8:85a3:8', $bindings['ip']);
            $this->assertSame(15, strlen($bindings['ip']));

            return 0;
        });

        $this->gateway->countRecentByIPAndTitle('2001:db8:85a3:8d3:1319:8a2e:370:7344', ['Title'], 60);
    }

    /**
     * @dataProvider emptyInputProvider
     */
    public function testCountRecentByIPAndTitleReturnsZeroWithoutQueryingForEmptyInput(string $ip, array $titles): void
    {
        $this->db->expects($this->never())->method('selectOne');

        $this->assertSame(0, $this->gateway->countRecentByIPAndTitle($ip, $titles, 60));
    }

    public function emptyInputProvider(): array
    {
        return [
            'empty ip'     => ['', ['Title']],
            'empty titles' => ['203.0.113.9', []],
        ];
    }
}

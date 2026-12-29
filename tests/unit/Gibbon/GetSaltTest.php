<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

For the full copyright and license information, please view the LICENSE
file that was distributed with this source code.
*/

namespace Gibbon\Gibbon;

use PHPUnit\Framework\TestCase;

/**
 * @covers ::getSalt
 */
class GetSaltTest extends TestCase
{
    public function testSaltIsTwentyTwoCharactersFromTheExpectedAlphabet(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $this->assertMatchesRegularExpression('#^[./a-zA-Z0-9]{22}$#', \getSalt());
        }
    }

    public function testSaltsAreNotRepeated(): void
    {
        $salts = [];
        for ($i = 0; $i < 500; $i++) {
            $salts[] = \getSalt();
        }

        $this->assertCount(500, array_unique($salts));
    }

    public function testSaltIgnoresTheSeededMersenneTwisterSequence(): void
    {
        // A salt that came from mt_rand() would repeat after seeding with the same value
        mt_srand(12345);
        $first = \getSalt();
        mt_srand(12345);
        $second = \getSalt();

        $this->assertNotSame($first, $second);
    }
}

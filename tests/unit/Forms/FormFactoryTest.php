<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

For the full copyright and license information, please view the LICENSE
file that was distributed with this source code.
*/

namespace Gibbon\Forms;

use PHPUnit\Framework\TestCase;
use Gibbon\Forms\FormFactoryInterface;
use Gibbon\Services\Format;

/**
 * @covers FormFactory
 */
class FormFactoryTest extends TestCase
{
    public function testCanBeCreatedStatically()
    {
        $this->assertInstanceOf(
            FormFactory::class,
            FormFactory::create()
        );
    }

    public function testCurrencySelectOffersNanoInTheFormatThatFormatReads()
    {
        $options = FormFactory::create()->createSelectCurrency('currency')->getOptions();
        $this->assertArrayHasKey('XNO Ӿ', $options['OTHERS']);

        // Format::setupFromSession reads the code from the first three characters
        // and the symbol from the rest, after the space
        $value = 'XNO Ӿ';
        Format::setup([
            'code'               => 'en_GB',
            'dateFormatGenerate' => false,
            'currencyName'       => substr($value, 0, 3),
            'currencySymbol'     => substr($value, 4),
        ]);
        $this->assertEquals('Ӿ1.50 (XNO)', Format::currency(1.5, true));
    }
}

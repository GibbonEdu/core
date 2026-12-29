<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

For the full copyright and license information, please view the LICENSE
file that was distributed with this source code.
*/

namespace Gibbon\View;

use Gibbon\Data\Validator;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\Sandbox as TwigSandbox;

/**
 * @covers \Gibbon\View\Sandbox
 */
class SandboxTest extends TestCase
{
    private const ALLOWED_HTML = 'ul[style|class],li[style|class],strong[style|class],b[style|class],p[style|class],h3[style|class],a[style|class|target|href],img[style|class|src|width|height]';

    /**
     * @var Sandbox
     */
    private $sandbox;

    public function setUp(): void
    {
        $this->sandbox = new Sandbox(new Validator(self::ALLOWED_HTML, ''));
    }

    public function testVariablesAreEscapedByDefault(): void
    {
        $output = $this->sandbox->renderContent('{{ value }}', ['value' => '<b>Bold</b> & <script>alert(1)</script>']);

        $this->assertSame('&lt;b&gt;Bold&lt;/b&gt; &amp; &lt;script&gt;alert(1)&lt;/script&gt;', $output);
    }

    public function testRawFilterIsNotAllowed(): void
    {
        $output = $this->sandbox->renderContent('{{ value|raw }}', ['value' => '<b>Bold</b>']);

        $this->assertStringContainsString('Filter "raw" is not allowed', $output);
        $this->assertStringNotContainsString('<b>Bold</b>', $output);
    }

    public function testSanitizeHtmlKeepsAllowedTagsAndAttributes(): void
    {
        $html = '<ul class="list"><li class="item"><strong>Name</strong>: Sam &amp; Alex</li></ul>';

        $output = $this->sandbox->renderContent('{{ value|sanitize_html }}', ['value' => $html]);

        $this->assertStringContainsString('<ul class="list">', $output);
        $this->assertStringContainsString('<li class="item">', $output);
        $this->assertStringContainsString('<strong>Name</strong>', $output);
    }

    public function testSanitizeHtmlDoesNotEscapeTheResultAgain(): void
    {
        $output = $this->sandbox->renderContent('{{ value|sanitize_html }}', ['value' => '<p>Sam &amp; Alex</p>']);

        $this->assertStringContainsString('<p>Sam &amp; Alex</p>', $output);
        $this->assertStringNotContainsString('&amp;amp;', $output);
        $this->assertStringNotContainsString('&lt;p&gt;', $output);
    }

    public function testSanitizeHtmlRemovesScriptsAndEventHandlers(): void
    {
        $html = '<p>Hello</p><script>alert(1)</script><img src="x" onerror="alert(2)"><a href="javascript:alert(3)">link</a>';

        $output = $this->sandbox->renderContent('{{ value|sanitize_html }}', ['value' => $html]);

        $this->assertStringContainsString('<p>Hello</p>', $output);
        $this->assertStringNotContainsString('<script', $output);
        $this->assertStringNotContainsString('onerror', $output);
        $this->assertStringNotContainsString('javascript:', $output);
    }

    public function testSanitizeHtmlRemovesTagsAndAttributesThatAreNotAllowed(): void
    {
        $html = '<p style="color:red" onclick="x()">Text</p><iframe src="https://example.com"></iframe><form action="/x"><input name="a"></form>';

        $output = $this->sandbox->renderContent('{{ value|sanitize_html }}', ['value' => $html]);

        $this->assertStringContainsString('<p style="color:red">Text</p>', $output);
        $this->assertStringNotContainsString('onclick', $output);
        $this->assertStringNotContainsString('<iframe', $output);
        $this->assertStringNotContainsString('<form', $output);
        $this->assertStringNotContainsString('<input', $output);
    }

    /**
     * @dataProvider valueProvider
     */
    public function testSanitizeHtmlHandlesOtherTypesOfValue($value, string $expected): void
    {
        $this->assertSame($expected, $this->sandbox->sanitizeHtml($value));
    }

    public function valueProvider(): array
    {
        return [
            'null'            => [null, ''],
            'array'           => [['<b>x</b>'], ''],
            'plain object'    => [new \stdClass(), ''],
            'bool false'      => [false, ''],
            'integer'         => [7, '7'],
            'float'           => [1.5, '1.5'],
            'plain text'      => ['Just text', 'Just text'],
        ];
    }

    public function testSanitizeHtmlAcceptsObjectsThatCanBeConvertedToAString(): void
    {
        $value = new class {
            public function __toString(): string
            {
                return '<b>text</b>';
            }
        };

        $this->assertStringContainsString('<b>text</b>', $this->sandbox->sanitizeHtml($value));
    }

    public function testFilterIsAvailableAfterChangingTheLoader(): void
    {
        $this->sandbox->setLoader(new ArrayLoader([
            'template' => '<p>{{ name }}</p>{{ details|sanitize_html }}',
        ]));

        $output = $this->sandbox->render('template', [
            'name' => '<i>Name</i>',
            'details' => '<ul><li>Item</li></ul><script>alert(1)</script>',
        ]);

        $this->assertStringContainsString('<p>&lt;i&gt;Name&lt;/i&gt;</p>', $output);
        $this->assertStringContainsString('<ul><li>Item</li></ul>', $output);
        $this->assertStringNotContainsString('<script', $output);
    }

    public function testRawFilterIsNotAllowedAfterChangingTheLoader(): void
    {
        $this->sandbox->setLoader(new ArrayLoader(['template' => '{{ value|raw }}']));

        $output = $this->sandbox->render('template', ['value' => '<b>Bold</b>']);

        $this->assertStringContainsString('Filter "raw" is not allowed', $output);
    }

    public function testOtherFiltersThatAreNotInTheAllowlistAreStillBlocked(): void
    {
        $output = $this->sandbox->renderContent('{{ value|json_encode }}', ['value' => 'x']);

        $this->assertStringContainsString('Filter "json_encode" is not allowed', $output);
    }

    public function testSubclassWithoutAValidatorCanStillChangeTheLoader(): void
    {
        // Subclasses such as the report sandbox build their own environment and do not call the parent constructor
        $sandbox = new class extends Sandbox {
            public function __construct()
            {
                $this->sandbox = new TwigSandbox(new Environment(new ArrayLoader([])), $this->getSecurityPolicy());
            }
        };

        $sandbox->setLoader(new ArrayLoader(['template' => '{{ value }}']));

        $this->assertSame('&lt;b&gt;', $sandbox->render('template', ['value' => '<b>']));
    }
}

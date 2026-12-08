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

namespace Gibbon\View;

use Gibbon\Data\Validator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\LoaderInterface;
use Twig\Sandbox\Sandbox as TwigSandbox;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityPolicy;
use Twig\TwigFilter;

/**
 * A sandboxed Twig environment for rendering user-provided Twig template strings.
 * 
 * The sandbox does not have access to global variables or functions, and has a 
 * limited set of filters and tags allowed.
 * 
 * In particular, filters that work with arrays or use anonymous functions are
 * not allowed. Functions that include other files are not allowed.
 *
 * Variables are escaped by default, and the raw filter is not allowed. To output a
 * variable that contains HTML, templates can use the sanitize_html filter, which
 * removes any tags and attributes that are not in the Allowable HTML setting.
 *
 * @version  v30.0.03
 * @since    v27
 */
class Sandbox 
{
    /**
     * @var \Twig\Sandbox\Sandbox
     */
    protected $sandbox;

    /**
     * @var Validator|null
     */
    protected $validator;

    /**
     * Create a new sandboxed Twig environment.
     */
    public function __construct(Validator $validator)
    {
        $this->validator = $validator;

        $loader = new ArrayLoader([
            'sandbox.html.twig' => '',
        ]);

        $this->sandbox = new TwigSandbox($this->createEnvironment($loader), $this->getSecurityPolicy());
    }

    /**
     * Set the loader for the sandbox environment.
     *
     * @param LoaderInterface $loader
     */
    public function setLoader(LoaderInterface $loader): void
    {
        $this->sandbox = new TwigSandbox($this->createEnvironment($loader), $this->getSecurityPolicy());
    }

    /**
     * Sanitize a value that contains HTML, keeping only the tags and attributes in the
     * Allowable HTML setting. Used by the sanitize_html filter.
     *
     * @param mixed $value
     * @return string
     */
    public function sanitizeHtml($value): string
    {
        if (!is_scalar($value) && !($value instanceof \Stringable)) {
            return '';
        }

        // The sanitizer adds line breaks around the HTML it returns, which are not needed
        return trim($this->validator->sanitizeRichText((string) $value));
    }

    /**
     * Create the Twig environment, with the filters that are specific to the sandbox.
     *
     * @param LoaderInterface $loader
     * @return Environment
     */
    protected function createEnvironment(LoaderInterface $loader): Environment
    {
        $env = new Environment($loader, ['cache' => false]);

        // Classes that extend the sandbox without calling this constructor have no validator
        if ($this->validator !== null) {
            $env->addFilter(new TwigFilter('sanitize_html', [$this, 'sanitizeHtml'], ['is_safe' => ['html']]));
        }

        return $env;
    }

    /**
     * Render a template by name with the given data and return the result as a string.
     *
     * @param string $templateName
     * @param array $data
     * @return string
     */
    public function render(string $templateName, array $data = []) : string
    {
        try {
            return $this->sandbox->render($templateName, $data);

        } catch (SecurityNotAllowedFilterError $e) {
            return $e->getMessage();
        }
    }

    /**
     * Render raw template code and return the result as a string.
     *
     * @param string $template
     * @param array $data
     * @return string
     */
    public function renderContent(string $templateContent, array $data = []) : string
    {
        try {
            return $this->sandbox->createTemplate($templateContent)->render($data);

        } catch (SecurityNotAllowedFilterError $e) {
            return $e->getMessage();
        }
    }

    /**
     * Defines the sandbox allowlist for the security policy.
     *
     * @return SecurityPolicy
     */
    protected function getSecurityPolicy() : SecurityPolicy
    {
        $policy = new SecurityPolicy(
            allowedTags: ['if', 'for', 'set', 'with'],
            allowedFilters: ['abs','capitalize','country_name','currency_name','currency_symbol','date','date_modify','default','escape','first','format','format_currency','format_date','format_datetime','format_number','format_time','join','keys','language_name','last','length','locale_name','lower','merge','nl2br','number_format','replace','round','sanitize_html','slug','spaceless','split','title','trim','upper','url_encode'],
            allowedFunctions: ['range','date','random','min','max','cycle'],
        );
        $policy->setStrict(true);

        return $policy;
    }
}

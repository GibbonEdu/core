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

namespace Gibbon\Forms;

use Gibbon\Http\Url;
use Gibbon\Forms\Layout\Row;
use Gibbon\Forms\Layout\Column;
use Gibbon\Forms\Layout\Meta;
use Gibbon\Forms\Layout\Element;
use Gibbon\Forms\Layout\Trigger;
use Gibbon\Forms\FormFactoryInterface;
use Gibbon\Tables\DataTable;
use Gibbon\Tables\Action;
use Gibbon\Contracts\Services\Session;
use Gibbon\Forms\Layout\Section;
use DateTimeZone;

/**
 * FormFactory
 *
 * Handles Form object creation, including pre-defined elements. Replaceable component. Default factory can be extended to add types.
 *
 * @version v14
 * @since   v14
 */
class FormFactory implements FormFactoryInterface
{
    /**
     * Create and return an instance of FormFactory.
     * @return  object FormFactory
     */
    public static function create()
    {
        return new FormFactory();
    }

    /* LAYOUT TYPES --------------------------- */

    /**
     * {@inheritDoc}
     */
    public function createSection($id, $heading = ''): Section
    {
        return new Layout\Section($this, $id, $heading);
    }

    /**
     * {@inheritDoc}
     */
    public function createRow($id = ''): Row
    {
        return new Layout\Row($this, $id);
    }

    /**
     * {@inheritDoc}
     */
    public function createColumn($id = ''): Column
    {
        return new Layout\Column($this, $id);
    }

    /**
     * {@inheritDoc}
     */
    public function createMeta(): Meta
    {
        return new Layout\Meta($this);
    }

    public function createTable($id = '')
    {
        return new Layout\Table($this, $id);
    }

    public function createDataTable($id, $criteria = null)
    {
        return !empty($criteria)
            ? DataTable::createPaginated($id, $criteria)
            : DataTable::create($id);
    }

    public function createTableCell($content = '')
    {
        return new Layout\TableCell($content);
    }

    public function createGrid($id = '', $columns = 1)
    {
        return new Layout\Grid($this, $id, $columns);
    }

    public function createDetails($id = '')
    {
        return new Layout\Details($this, $id);
    }

    /**
     * {@inheritDoc}
     */
    public function createTrigger($selector = ''): Trigger
    {
        return new Layout\Trigger($selector);
    }

    public function createLabel($for, $label)
    {
        return new Layout\Label($for, $label);
    }

    public function createHeading($id = '', $content = null, $tag = null)
    {
        $content = is_null($content) || $content == 'h3' || $content == 'h4' ? $id : $content;
        return new Layout\Heading($id, $content, $tag);
    }

    public function createSubheading($id = '', $content = null, $tag = 'h4')
    {
        $content = is_null($content) || $content == 'h3' || $content == 'h4' ? $id : $content;
        return new Layout\Heading($id, $content, $tag = 'h4');
    }

    /**
     * {@inheritDoc}
     */
    public function createContent($content = ''): Element
    {
        return new Layout\Element($content);
    }

    public function createWebLink($content = '')
    {
    	return new Layout\WebLink($content);
    }

    public function createAction($name, $label = '')
    {
    	return new Action($name, $label);
    }

    /* BASIC INPUT --------------------------- */

    public function createCustomField($name, $fields = [])
    {
        return new Input\CustomField($this, $name, $fields);
    }

    public function createTextArea($name)
    {
        return new Input\TextArea($name);
    }

    public function createTextField($name)
    {
        return new Input\TextField($name);
    }

    public function createTokenList($name)
    {
        return new Input\TokenList($name);
    }

    public function createRange($name, $min, $max, $step = null)
    {
        return new Input\Range($name, $min, $max, $step);
    }

    public function createColor($name)
    {
        return (new Input\Color($name));
    }

    public function createFinder($name)
    {
        return new Input\Finder($name);
    }

    public function createEditor(string $name)
    {
        return new Input\Editor($name);
    }

    public function createCodeEditor($name)
    {
        return new Input\CodeEditor($name);
    }

    public function createCommentEditor($name)
    {
        return new Input\CommentEditor($name);
    }

    public function createEmail($name)
    {
        return (new Input\TextField($name))
            ->addValidation('Validate.Email')
            ->setType('email')
            ->maxLength(75);
    }

    //A URL web link
    public function createURL($name)
    {
        return (new Input\TextField($name) )
            ->setType('url')
            ->placeholder('http://')
            ->addValidation('Validate.URL');
    }

    public function createNumber($name)
    {
        return new Input\Number($name);
    }

    public function createCurrency($name)
    {
        return new Input\Currency($name);
    }

    public function createPassword($name)
    {
        return new Input\Password($name);
    }

    public function createFileUpload($name)
    {
        return new Input\FileUpload($name);
    }

    public function createDate($name)
    {
        return new Input\Date($name);
    }

    public function createTime($name)
    {
        return new Input\Time($name);
    }

    public function createCheckbox($name)
    {
        return new Input\Checkbox($name);
    }

    public function createRadio($name)
    {
        return new Input\Radio($name);
    }

    public function createToggle($name)
    {
        return new Input\Toggle($name);
    }

    public function createToggleButton($name)
    {
        return new Input\ToggleButton($name);
    }

    /**
     * {@inheritDoc}
     */
    public function createSelect($name)
    {
        return new Input\Select($name);
    }

    public function createSearchSelect($name)
    {
        return new Input\SearchSelect($name);
    }

    public function createMultiSelect($name)
    {
        return new Input\MultiSelect($this, $name);
    }

    public function createButton($label = '', $onClick = null, $id = null)
    {
        return new Input\Button($label, 'button', $onClick, $id);
    }

    public function createCustomBlocks($name, ?Session $session = null, bool $canDelete = true, bool $canCopy = true, bool $canAdd = false)
    {
        return new Input\CustomBlocks($this, $name, $session, $canDelete, $canCopy, $canAdd);
    }

    public function createDocuments($name, $documents, $view, $absoluteURL, $mode = '')
    {
        return new Input\Documents($this, $name, $documents, $view, $absoluteURL, $mode);
    }

    public function createPersonalDocuments($name, $documents, $view, $settingGateway)
    {
        return new Input\PersonalDocuments($this, $name, $documents, $view, $settingGateway);
    }

    public function createUsername($name)
    {
        return new Input\Username($name);
    }

    public function createSelectPerson($name)
    {
        return new Input\Person($name);
    }

    public function createScanner($name)
    {
        return new Input\Scanner($name);
    }

    /* PRE-DEFINED LAYOUT --------------------------- */

    public function createAlert($content, $level = 'warning')
    {
        return $this->createContent($content)->wrap('<div class="'.$level.'">', '</div>');
    }

    public function createSubmit($label = 'Submit', $id = null)
    {
        return $this->createButton(__($label), null, $id)->setType('submit')->addClass('text-right');
    }

    public function createSearchSubmit($session, $clearLabel = 'Clear Filters', $passParams = [])
    {
        $passParams[] = 'q';
        $parameters = array_intersect_key($_GET, array_flip($passParams));
        $clearURL = Url::fromRoute()->withQueryParams($parameters);
        $clearLink = sprintf('<a href="%s" class="right px-3 py-2 text-xs font-medium text-gray-600">%s</a> &nbsp;', $clearURL, __($clearLabel));

        return $this->createSubmit(__('Go'))->prepend($clearLink);
    }

    public function createConfirmSubmit($label = 'Yes', $cancel = false)
    {
        $cancelLink = ($cancel)? sprintf('<a href="%s" class="right px-3 py-2 text-xs font-medium text-gray-600">%s</a> &nbsp;', $_SERVER['HTTP_REFERER'], __('Cancel')) : '';
        return $this->createSubmit(__($label))->prepend($cancelLink);
    }

    public function createAdvancedOptionsToggle()
    {
        return $this->createButton(__('Advanced Options'))
            ->setAttribute('@click', 'advancedOptions = !advancedOptions')
            ->setClass('text-xs bg-transparent');
    }

    public function createFooter($required = true)
    {
        return $this->createContent('');
    }

    /* PRE-DEFINED INPUT --------------------------- */

    public function createYesNo($name)
    {
        return $this->createToggle($name)->setYesNo();
    }

    public function createYesNoRadio($name)
    {
        return $this->createToggle($name)->setYesNo();
    }

    public function createCheckAll($name = 'checkall')
    {
        return $this->createCheckbox($name)->setClass('floatNone checkall')->alignCenter();
    }

    public function createSelectTitle($name)
    {
        return $this->createSelect($name)->fromArray(array(
            'Ms.'   => __('Ms.'),
            'Miss'  => __('Miss'),
            'Mr.'   => __('Mr.'),
            'Mrs.'  => __('Mrs.'),
            'Dr.'   => __('Dr.'),
            'Prof.' => __('Prof.'),
        ))->placeholder();
    }

    public function createSelectGender($name)
    {
        return $this->createSelect($name)->fromArray(array(
            'F'           => __('Female'),
            'M'           => __('Male'),
            'Other'       => __('Other'),
            'Unspecified' => __('Unspecified')
        ))->placeholder();
    }

    public function createSelectRelationship($name)
    {
        return $this->createSelect($name)->fromArray(array(
            'Mother'          => __('Mother'),
            'Father'          => __('Father'),
            'Step-Mother'     => __('Step-Mother'),
            'Step-Father'     => __('Step-Father'),
            'Adoptive Parent' => __('Adoptive Parent'),
            'Guardian'        => __('Guardian'),
            'Grandmother'     => __('Grandmother'),
            'Grandfather'     => __('Grandfather'),
            'Aunt'            => __('Aunt'),
            'Uncle'           => __('Uncle'),
            'Nanny/Helper'    => __('Nanny/Helper'),
            'Other'           => __('Other')
        ))->placeholder();
    }

    public function createSelectEmergencyRelationship($name)
    {
        return $this->createSelect($name)->fromArray(array(
            'Parent'         => __('Parent'),
            'Spouse'         => __('Spouse'),
            'Offspring'      => __('Offspring'),
            'Guardian'       => __('Guardian'),
            'Grandmother'    => __('Grandmother'),
            'Grandfather'    => __('Grandfather'),
            'Sibling'        => __('Sibling'),
            'Friend'         => __('Friend'),
            'Other Relation' => __('Other Relation'),
            'Doctor'         => __('Doctor'),
            'Other'          => __('Other')
        ))->placeholder();
    }

    public function createSelectMaritalStatus($name)
    {
        return $this->createSelect($name)->fromArray(array(
            'Married'   => __('Married'),
            'Separated' => __('Separated'),
            'Divorced'  => __('Divorced'),
            'De Facto'  => __('De Facto'),
            'Single'    => __('Single'),
            'Other'     => __('Other'),
        ))->placeholder();
    }

    public function createSelectSystemLanguage($name)
    {
        $languages = array(
            'af_ZA' => 'Afrikaans - Suid-Afrika',
            'nl_NL' => 'Dutch - Nederland',
            'ca_ES' => 'Català - Catalonia',
            'en_GB' => 'English - United Kingdom',
            'en_US' => 'English - United States',
            'es_ES' => 'Español - España',
            'fr_FR' => 'Français - France',
            'he_IL' => 'עברית - ישראל',
            'hr_HR' => 'Hrvatski - Hrvatska',
            'it_IT' => 'Italiano - Italia',
            'ja_JP' => '日本語 (にほんご)',
            'pl_PL' => 'Język polski - Polska',
            'pt_BR' => 'Português - Brasil',
            'pt_PT' => 'Português - Portugal',
            'ro_RO' => 'Română - România',
            'sq_AL' => 'Shqip - Shqipëri',
            'vi_VN' => 'Tiếng Việt - Việt Nam',
            'tr_TR' => 'Türkçe - Türkiye',
            'ar_SA' => 'العربية - المملكة العربية السعودية',
            'th_TH' => 'ภาษาไทย - ประเทศไทย',
            'uk_UA' => 'українська мова - Україна',
            'ur_PK' => 'پاکستان - اُردُو',
            'zh_CN' => '汉语 - 中国',
            'zh_HK' => '繁體字 - 香港',
        );

        return $this->createSearchSelect($name)->fromArray($languages);
    }

    public function createSelectCurrency($name)
    {
        // I hate doing this ... was there a YAML file at one point?
        $currencies = array(
            'PAYPAL SUPPORTED' => array(
                'ARS $' => 'Argentine Peso (ARS$)',
                'AUD $' => 'Australian Dollar (A$)',
                'BRL R$' => 'Brazilian Real (R$)',
                'GBP £' => 'British Pound (£)',
                'CAD $' => 'Canadian Dollar (C$)',
                'CZK Kč' => 'Czech Koruna (Kč)',
                'DKK kr' => 'Danish Krone (kr)',
                'DOP $' => 'Dominican Peso ($)',
                'EUR €' => 'Euro (€)',
                'HKD $' => 'Hong Kong Dollar ($)',
                'HUF Ft' => 'Hungarian Forint (Ft)',
                'ILS ₪' => 'Israeli New Shekel (₪)',
                'JPY ¥' => 'Japanese Yen (¥)',
                'MYR RM' => 'Malaysian Ringgit (RM)',
                'MXN $' => 'Mexican Peso ($)',
                'TWD $' => 'New Taiwan Dollar ($)',
                'NZD $' => 'New Zealand Dollar ($)',
                'NOK kr' => 'Norwegian Krone (kr)',
                'PHP ₱' => 'Philippine Peso (₱)',
                'PLN zł' => 'Polish Zloty (zł)',
                'SGD $' => 'Singapore Dollar ($)',
                'SEK kr' => 'Swedish Krona (kr)',
                'CHF' => 'Swiss Franc (CHF)',
                'THB ฿' => 'Thai Baht (฿)',
                'USD $' => 'U.S. Dollar ($)',
                ),
            'OTHERS' => array(
                'AFN ؋' => 'Afghan Afghani (؋)',
                'ALL L' => 'Albanian Lek (L)',
                'DZD دج' => 'Algerian Dinar (دج)',
                'AOA Kz' => 'Angolan Kwanza (Kz)',
                'AMD ֏' => 'Armenian Dram (֏)',
                'AWG' => 'Aruban Florin (AWG)',
                'AZN ₼' => 'Azerbaijani Manat (₼)',
                'BSD $' => 'Bahamian Dollar ($)',
                'BHD' => 'Bahraini Dinar (BHD)',
                'BDT ó' => 'Bangladeshi Taka (ó)',
                'BBD $' => 'Barbadian Dollar ($)',
                'BYN' => 'Belarusian Ruble (BYN)',
                'BZD $' => 'Belize Dollar ($)',
                'BMD $' => 'Bermudan Dollar ($)',
                'BTN' => 'Bhutanese Ngultrum (BTN)',
                'BTC' => 'Bitcoin',
                'VED' => 'Bolívar Soberano (VED)',
                'BOB Bs' => 'Bolivian Boliviano (Bs)',
                'BAM KM' => 'Bosnia-Herzegovina Convertible Mark (KM)',
                'BWP P' => 'Botswana Pula (P)',
                'BND $' => 'Brunei Dollar ($)',
                'BGN лв.' => 'Bulgarian Lev (лв.)',
                'BIF' => 'Burundian Franc (BIF)',
                'KHR ៛' => 'Cambodian Riel (៛)',
                'CVE' => 'Cape Verdean Escudo (CVE)',
                'XCG Cg.' => 'Caribbean Guilder (Cg.)',
                'KYD $' => 'Cayman Islands Dollar ($)',
                'XAF FCFA' => 'Central African Francs (FCFA)',
                'XPF CFPF' => 'CFP Franc (CFPF)',
                'CLP $' => 'Chilean Peso ($)',
                'CNY ¥' => 'Chinese Renminbi (¥)',
                'COP $' => 'Colombian Peso ($)',
                'KMF CF' => 'Comorian Franc (CF)',
                'CDF' => 'Congolese Franc (CDF)',
                'CRC ₡' => 'Costa Rican Colón (₡)',
                'CUP $' => 'Cuban Peso ($)',
                'DJF' => 'Djiboutian Franc (DJF)',
                'EGP £' => 'Egyptian Pound (£)',
                'ERN' => 'Eritrean Nakfa (ERN)',
                'ETB' => 'Ethiopian Birr (ETB)',
                'FKP £' => 'Falkland Islands Pound (£)',
                'FJD $' => 'Fijian Dollar ($)',
                'GMD' => 'Gambian Dalasi (GMD)',
                'GEL ₾' => 'Georgian Lari (₾)',
                'GHS GH₵' => 'Ghanaian Cedi (GH₵)',
                'GIP £' => 'Gibraltar Pound (£)',
                'GTQ Q' => 'Guatemalan Quetzal (Q)',
                'GNF FG' => 'Guinean Franc (FG)',
                'GYD $' => 'Guyanaese Dollar ($)',
                'HTG' => 'Haitian Gourde (HTG)',
                'HNL L' => 'Honduran Lempira (L)',
                'ISK kr' => 'Icelandic Króna (kr)',
                'INR ₹' => 'Indian Rupee₹ (₹)',
                'IDR Rp' => 'Indonesian Rupiah (Rp)',
                'IRR' => 'Iranian Rial (IRR)',
                'IQD' => 'Iraqi Dinar (IQD)',
                'JMD $' => 'Jamaican Dollar ($)',
                'JOD' => 'Jordanian Dinar (JOD)',
                'KZT ₸' => 'Kazakhstani Tenge (₸)',
                'KES KSh' => 'Kenyan Shilling (KSh)',
                'KWD' => 'Kuwaiti Dinar (KWD)',
                'KGS' => 'Kyrgyz Som (KGS)',
                'LAK ₭' => 'Laotian Kip (₭)',
                'LBP L£' => 'Lebanese Pound (L£)',
                'LSL' => 'Lesotho Loti (LSL)',
                'LRD $' => 'Liberian Dollar ($)',
                'LYD د.ل' => 'Libyan Dinar (د.ل)',
                'MOP' => 'Macanese Pataca (MOP)',
                'MKD' => 'Macedonian Denar (MKD)',
                'MGA' => 'Malagasy Ariary (Ar)',
                'MWK' => 'Malawian Kwacha (MWK)',
                'MVR Rf' => 'Maldivian Rufiyaa (Rf)',
                'MRU' => 'Mauritanian Ouguiya (MRU)',
                'MUR Rs' => 'Mauritian Rupee (Rs)',
                'MDL' => 'Moldovan Leu (MDL)',
                'MNT ₮' => 'Mongolian Tugrik (₮)',
                'MMK K' => 'Myanmar Kyat (K)',
                'MZN MT' => 'Mozambique Metical (MT)',
                'MAD' => 'Moroccan Dirham (MAD)',
                'NAD N$' => 'Namibian Dollar (N$)',
                'NPR ₨' => 'Nepalese Rupee (₨)',
                'NIO C$' => 'Nicaraguan Córdoba (C$)',
                'NGN ₦' => 'Nigerian Naira (₦)',
                'KPW ₩' => 'North Korean Won (₩)',
                'OMR ر.ع.' => 'Omani Rial (ر.ع.)',
                'PKR ₨' => 'Pakistani Rupee (₨)',
                'PAB' => 'Panamanian Balboa (PAB)',
                'PGK' => 'Papua New Guinean Kina (PGK)',
                'PYG ₲' => 'Paraguayan Guarani (₲)',
                'PEN' => 'Peruvian Sol (S/)',
                'QAR' => 'Qatari Riyal (QAR)',
                'RON L' => 'Romanian Leu (L)',
                'RUB ₽' => 'Russian Ruble (₽)',
                'RWF RF' => 'Rwandan Franc (RF)',
                'SVC' => 'Salvadoran Colón (SVC)',
                'WST' => 'Samoan Tala (WST)',
                'STN Db' => 'São Tomé & Príncipe Dobra (Db)',
                'SAR ﷼‎' => 'Saudi Riyal (﷼‎)',
                'RSD' => 'Serbian Dinar (RSD)',
                'SCR' => 'Seychellois Rupee (SCR)',
                'SLE' => 'Sierra Leonean Leone (SLE)',
                'SBD $' => 'Solomon Islands Dollar ($)',
                'SOS' => 'Somali Shilling (SOS)',
                'ZAR R‎' => 'South African Rand (R‎)',
                'KRW ₩' => 'South Korean Won (₩)',
                'SSP £' => 'South Sudanese Pound (£)',
                'LKR Rs' => 'Sri Lankan Rupee (Rs)',
                'SHP £' => 'St. Helena Pound (£)',
                'SDG' => 'Sudanese Pound (SDG)',
                'SRD $' => 'Surinamese Dollar ($)',
                'SZL' => 'Swazi Lilangeni (SZL)',
                'SYP £' => 'Syrian Pound (£)',
                'TJS' => 'Tajikistani Somoni (TJS)',
                'TZS TSh' => 'Tanzania Shilling (TSh)',
                'TOP T$' => 'Tongan Paʻanga (T$)',
                'TTD $' => 'Trinidad & Tobago Dollar (TTD)',
                'TRY ₺' => 'Turkish Lira (₺)',
                'TND د.ت' => 'Tunisian Dinar (د.ت)',
                'TMT' => 'Turkmenistani Manat (TMT)',
                'UAH ₴' => 'Українська гривня (₴)',
                'UGX USh' => 'Uganda Shilling (USh)',
                'AED د.إ' => 'United Arab Emirates Dirham (د.إ)',
                'UYU $' => 'Uruguayan Peso ($)',
                'UZS' => 'Uzbekistani Som (UZS)',
                'VUV' => 'Vanuatu Vatu (VUV)',
                'VES' => 'Venezuelan Bolívar (VES)',
                'VND ₫‎' => 'Vietnamese Dong (₫‎)',
                'XCD $' => 'Eastern Caribbean Dollars ($)',
                'XOF FCFA' => 'West African Francs (FCFA)',
                'YER' => 'Yemeni Rial (YER)',
                'ZMW ZK' => 'Zambian Kwacha (ZMW)',
                'ZWL $' => 'Zimbabwean Dollar (ZWL $)',
                'ZWG' => 'Zimbabwean Gold (ZWG)',
            ),
        );

        return $this->createSearchSelect($name)->fromArray($currencies)->placeholder();
    }

    public function createSelectTimezone($name)
    {
        $timezones = array_reduce(DateTimeZone::listIdentifiers(DateTimeZone::ALL), function($group, $item) {
            $group[$item] = __($item);
            return $group;
        }, []);

        return $this->createSearchSelect($name)->fromArray($timezones)->placeholder();
    }
}

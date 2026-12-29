<?php
namespace Gibbon\Forms\Layout;

use Gibbon\Forms\OutputableInterface;
use Gibbon\Session\TokenHandler;

class WebLink extends Element
{
    /**
     * An array of embedded elements to output inside the link tag.
     *
     * @var \Gibbon\Forms\OutputableInterface[]
     */
    protected $embeddedElements = array();

    /**
     * An array of URL parameters to be appended to the link URL.
     *
     * @var array
     */
    protected $params = array();

    /**
     * @var TokenHandler|null
     */
    protected static $tokenHandler;

    /**
     * Constructor of WebLink.
     *
     * @param string $content
     */
    public function __construct($content = '')
    {
        $this->setURL('');
        parent::__construct($content);
    }

    /**
     * Bind TokenHandler once per request. Should be called from gibbon.php.
     *
     * @param TokenHandler $tokenHandler
     * @return void
     */
    public static function setTokenHandler(TokenHandler $tokenHandler): void
    {
        self::$tokenHandler = $tokenHandler;
    }

    /**
     * Set the onClick attribute for the link.
     *
     * A shortcut for calling `setAttribute('onClick', $value)`.
     * @param string $url
     * @return self
     */
    public function onClick($value)
    {
        $this->setAttribute('onClick',$value);
        return $this;
    }

    /**
     * Sets the link href attribute.
     * @param string $url
     * @return self
     */
    public function setURL($url)
    {
        return $this->setAttribute('href', $url);
    }

    /**
     * Gets the link href attribute.
     * @return string
     */
    public function getURL()
    {
        return $this->getAttribute('href');
    }

    /**
     * Sets the link target attribute.
     * @param string $target
     * @return self
     */
    public function setTarget($target)
    {
        return $this->setAttribute('target', $target)->setRel('noopener noreferrer');
    }

    /**
     * Gets the link target attribute.
     * @return string
     */
    public function getTarget()
    {
        return $this->getAttribute('target');
    }

    /**
     * Sets the link rel attribute.
     * @param string $rel
     * @return self
     */
    public function setRel($rel)
    {
        return $this->setAttribute('rel', $rel);
    }

    /**
     * Gets the link rel attribute.
     * @return string
     */
    public function getRel()
    {
        return $this->getAttribute('rel');
    }

    /**
     * Add a confirmation message to display on click.
     * @param string $message
     * @return self
     */
    public function addConfirmation($message)
    {
        $this->setAttribute('onclick', "return confirm(\"".__($message)."\")");
        return $this;
    }

    /**
     * Adds a URL parameter to be appended to the link URL.
     * @param string $name
     * @param string $value
     * @return self
     */
    public function addParam($name, $value)
    {
        $this->params[$name] = $value;

        return $this;
    }

    /**
     * Adds an array of URL parameters to be appended to the link URL.
     * @param array $values
     * @return self
     */
    public function addParams($values)
    {
        if (is_array($values)) {
            $this->params = array_replace($this->params, $values);
        }

        return $this;
    }

    /**
     * Adds an embedded element to output inside the link tag.
     * @param \Gibbon\Forms\OutputableInterface $element
     * @return self
     */
    public function addEmbeddedElement($element)
    {
        if ($element instanceof OutputableInterface) {
            $this->embeddedElements[] = $element;
        }

        return $this;
    }

    /**
     * Sets an array of embedded elements to output inside the link tag.
     * @param \Gibbon\Forms\OutputableInterface[] $elements
     * @return self
     */
    public function setEmbeddedElements($elements)
    {
        $elements = is_array($elements)? $elements : array($elements);

        foreach($elements as $element) {
            $this->addEmbeddedElement($element);
        }

        return $this;
    }

    /**
     * Gets the output of all embedded elements as a string.
     * @return string
     */
    public function getEmbeddedElements()
    {
        $output = '';

        foreach($this->embeddedElements as $element) {
            $output .= $element->getOutput();
        }

        return $output;
    }

    /**
     * A process script is posted with the form token. The address stays on the link.
     */
    protected function usePostForProcessScript(): void
    {
        $href = (string) $this->getURL();
        if (self::$tokenHandler === null || !preg_match('/process(bulk)?(exportcontents)?\.php$/i', basename(parse_url($href, PHP_URL_PATH) ?? ''))) {
            return;
        }

        $this->setAttribute('hx-post', $href)
            ->setAttribute('hx-vals', json_encode([
                'csrftoken' => self::$tokenHandler->getCSRF(),
                'nonce' => self::$tokenHandler->getNonce(),
            ], JSON_HEX_APOS | JSON_HEX_QUOT))
            ->setAttribute('hx-target', '#content-wrap')
            ->setAttribute('hx-select', '#content-wrap')
            ->setAttribute('hx-swap', 'outerHTML show:window:top swap:0s');
    }

    /**
     * Gets the HTML output for this form element.
     * @return  string
     */
    public function getElement()
    {
        if (!empty($this->params)) {
            $separator = (stripos($this->getURL(), '?') === false)? '?' : '&';
            $this->setURL($this->getURL().$separator.http_build_query($this->params));
        }

        $this->usePostForProcessScript();

        return '<a ' . $this->getAttributeString() . '>' . $this->content . $this->getEmbeddedElements() . '</a>';
    }
}

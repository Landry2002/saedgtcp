<?php
/**
 * Class file for Laabs Dynamic Kernel
 * @package core\Kernel
 */
namespace core\Kernel;
/**
 * Class Laabs Soap Kernel
 *
 * @extends core\Kernel\AbstractKernel
 */
class SoapKernel
    extends AbstractKernel
{
    /* Constants */

    /* Properties */
    protected $soapServer;

    /**
     * The WSDL
     * @var string
     */
    public $wsdl;

    /* Methods */
    /**
     * Constructor
     */
    /**
     * Constructor for a new Kernel instance singleton
     *  * Initalise PHP
     *  * Instanciates the Request object
     *  * Instanciates the Response object
     * @param string $requestMode
     * @param string $requestType
     * @param string $responseType
     * @param string $responseLanguage
     */
    protected function __construct($requestMode=false, $requestType=false, $responseType=false, $responseLanguage=false)
    {
        /* Define constants from definitions */
        $this->defineConstants();

        $this->getRequest();

        $soapOptions = [
            'encoding' => 'UTF-8',
            'uri' => \laabs::getInstanceName(),
            'trace' => 1,
            'cache_wsdl' => WSDL_CACHE_NONE 
        ];

        use_soap_error_handler(false);

        $wsdl = null;
        if (isset($_SERVER['LAABS_SOAP_WSDL'])) {
            $this->wsdl = $_SERVER['LAABS_SOAP_WSDL'];
        }

        $this->soapServer = new \SoapServer($this->wsdl, $soapOptions);

        if (!isset($_SERVER['LAABS_SOAP_HANDLER'])) {
            throw new \core\Exception("Invalid host configuration: no SOAP dispatch map file provided");
        }

        $handler = \laabs::newService($_SERVER['LAABS_SOAP_HANDLER']);

        $this->soapServer->setObject($handler); 
    }

    /**
     * Run the kernel to process request
     */
    public static function run()
    {
        self::$instance->attachObservers();

        $accountToken = \laabs::getToken('AUTH');

        $data = file_get_contents("php://input");

        static::$instance->soapServer->handle($data);
    }

    /**
     * Return wsdl if any
     * @return string
     */
    public function getWsdl()
    {
        if ($this->wsdl) {
            return file_get_contents($wsdl);
        }
    }
}
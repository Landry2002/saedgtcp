<?php
namespace core\Request;
/**
 * Class to represent app authentication
 */
class samlAuthentication
    extends abstractAuthentication
{
    public static $mode = LAABS_SAML_AUTH;

    public $samlUser;

    public function __construct($samlUser)
    {
        $this->samlUser = $samlUser;
    }
}
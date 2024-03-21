<?php
namespace core\Request;
/**
 * Class to represent app authentication
 */
class samlAuthentication
    extends abstractAuthentication
{
    public static $mode = LAABS_SAML_AUTH;

    public string $samlUser;

    public function __construct(string $samlUser)
    {
        $this->samlUser = $samlUser;
    }
}
<?php
namespace core\Request;
/**
 * Class to represent app authentication
 */
class samlAuthentication
    extends abstractAuthentication
{
    public static $mode = LAABS_REMOTE_AUTH;

    public $samlUser;
    public $authType;

    public function __construct($samlUser, $authType)
    {
        $this->samlUser = $samlUser;
        $this->authType = $authType;
    }
}
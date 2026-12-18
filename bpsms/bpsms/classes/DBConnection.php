<?php
if(!defined('CF_ACCOUNT_ID')){
    require_once(dirname(__DIR__) . "/initialize.php");
}
require_once(__DIR__ . "/D1Connection.php");

class DBConnection {
    private static $sharedConn = null;
    public $conn;

    public function __construct(){
        if (!isset($this->conn)) {
            if (self::$sharedConn === null) {
                self::$sharedConn = new D1Connection(
                    CF_ACCOUNT_ID,
                    CF_API_TOKEN,
                    CF_D1_DATABASE_ID
                );
            }
            $this->conn = self::$sharedConn;

            if (!$this->conn->isConfigured()) {
                error_log('Cannot connect to Cloudflare D1: missing CF_ACCOUNT_ID, CF_API_TOKEN, or CF_D1_DATABASE_ID.');
            }
        }
    }

    public function __destruct(){
        // Shared D1Connection is kept alive across instances within the same PHP request.
    }
}
?>

<?php
require_once __DIR__ . '/classes/D1Env.php';
load_local_env();

$dev_data = array('id'=>'-1','firstname'=>'Developer','lastname'=>'','username'=>'dev_oretnom','password'=>'5da283a2d990e8d8512cf967df5bc0d0','last_login'=>'','date_updated'=>'','date_added'=>'');

if(!defined('base_url')){
    $envBaseUrl = d1_env(array('BASE_URL', 'APP_URL'));
    if($envBaseUrl !== ''){
        $detectedBaseUrl = rtrim($envBaseUrl, '/') . '/';
    }elseif(!empty($_SERVER['HTTP_HOST'])){
        $isHttps = (
            (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ||
            (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ||
            (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        );
        $scheme = $isHttps ? 'https' : 'http';
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'])) : '';
        $appRoot = str_replace('\\', '/', realpath(__DIR__));
        $subPath = '';
        if($docRoot !== '' && strpos($appRoot, $docRoot) === 0){
            $subPath = trim(substr($appRoot, strlen($docRoot)), '/');
        }
        $detectedBaseUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . ($subPath !== '' ? '/' . $subPath : '') . '/';
    }else{
        $detectedBaseUrl = 'http://localhost:8000/';
    }
    define('base_url', $detectedBaseUrl);
}

if(!defined('base_app')) define('base_app', str_replace('\\','/',__DIR__).'/' );
if(!defined('dev_data')) define('dev_data',$dev_data);

if(!defined('CF_ACCOUNT_ID')) define('CF_ACCOUNT_ID', d1_env(array('CF_ACCOUNT_ID', 'CLOUDFLARE_ACCOUNT_ID')));
if(!defined('CF_API_TOKEN')) define('CF_API_TOKEN', d1_env(array('CF_API_TOKEN', 'CLOUDFLARE_API_TOKEN')));
if(!defined('CF_D1_DATABASE_ID')) define('CF_D1_DATABASE_ID', d1_env(array('CF_D1_DATABASE_ID', 'D1_DATABASE_ID')));

// Legacy constants kept defined for backward compatibility with checks across files
if(!defined('DB_SERVER')) define('DB_SERVER', 'cloudflare-d1');
if(!defined('DB_USERNAME')) define('DB_USERNAME', '');
if(!defined('DB_PASSWORD')) define('DB_PASSWORD', '');
if(!defined('DB_NAME')) define('DB_NAME', CF_D1_DATABASE_ID);
?>

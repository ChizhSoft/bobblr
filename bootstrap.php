<?php declare(strict_types=1);
ini_set('display_startup_errors',0);
error_reporting(E_ALL);
ini_set('display_errors', 0);
require $_SERVER['DOCUMENT_ROOT']."/Web/Entities/Localization.php";
function autoload(): void
{
    $files = glob($_SERVER['DOCUMENT_ROOT']."/Utilities/*.php");
    foreach ($files as $file) {
        require $file;
    }
    $files = glob($_SERVER['DOCUMENT_ROOT']."/Web/Models/*.php");
    require $_SERVER['DOCUMENT_ROOT']."/ZhabblerAPI/RateLimit.php";
    foreach ($files as $file) {
        if($file != $_SERVER['DOCUMENT_ROOT']."/ZhabblerAPI/RateLimit.php"){
            require $file;
        }
    }
}

function check_requirements(): void
{
    $errors = array();

    if(!is_dir($_SERVER['DOCUMENT_ROOT']."/vendor"))
        $errors[] = "Composer depencies missing";

    if(!version_compare(PHP_VERSION, "8.3.0", ">="))
        $errors[] = "Incompatible PHP version: " . PHP_VERSION . " (8.0+ required)";

    if(count($errors) > 0)
    {
        http_response_code(500);
        exit('Service unavailable');
    }
}

check_requirements();
autoload();

require $_SERVER['DOCUMENT_ROOT']."/vendor/autoload.php";
$GLOBALS['config'] = Nette\Neon\Neon::decodeFile($_SERVER['DOCUMENT_ROOT'].'/config.neon');
$GLOBALS['db'] = Utilities\Database::DatabaseConnection();
define("ALLOWED_HTML_TAGS", ["p", "h1", "h2", "h3", "h4", "h5", "h6", "img", "video", "span", "a", "b", "i", "u", "br", "iframe", "audio"]);
define("BASE_URL", $GLOBALS['config']['application']['base_url']);
define("ENCRYPTION_KEY", $GLOBALS['config']['application']['encryption_key']);
date_default_timezone_set($GLOBALS['config']['application']['default_time_zone']);
$actual_link = (empty($_SERVER['HTTPS']) ? 'http' : 'https')."://$_SERVER[HTTP_HOST]/";
$host = explode('.', $_SERVER['HTTP_HOST']);
$subdomain = $host[0];
if($GLOBALS['config']['application']['subdomain_support']){
    if(count($host) == 3){
        header("Location: ".BASE_URL."profile/".$subdomain);
        die;
    }
}
if($actual_link != BASE_URL){
    header("HTTP/1.0 404 Not Found");
    die;
}

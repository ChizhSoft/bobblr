<?php declare(strict_types=1);
$_SERVER['DOCUMENT_ROOT'] = $_SERVER['DOCUMENT_ROOT'].'/../..';
set_exception_handler(static function (Throwable $e): void {
    http_response_code(500);
    header('Content-Type: application/json');
    exit('{"error":"Request failed"}');
});
require $_SERVER['DOCUMENT_ROOT']."/bootstrap.php";
if(!str_starts_with($_SERVER['REQUEST_URI'], "/developer/api/")){
    $localization = new Web\Entities\Localization();
    $code = $_COOKIE['zhabbler_language'] ?? null;
    if (!is_string($code) || !isset($localization->list[$code])) {
        $code = $GLOBALS['config']['application']['default_language'];
    }
    $_COOKIE['zhabbler_language'] = $code;
    $GLOBALS['language'] = $localization->get_language($code);
    $GLOBALS['language']['info'] = $localization->get_language_info($code);
}
require $_SERVER['DOCUMENT_ROOT']."/Web/routes.php";

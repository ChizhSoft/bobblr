<?php declare(strict_types=1);
namespace Utilities;
use Utilities\Files;

class Router
{
    public function add(string $method, string $url, string $rule, string $presenter, $function = NULL): void
    {
        if((str_starts_with($_SERVER['REQUEST_URI'], "/uploads/") || str_starts_with($_SERVER['REQUEST_URI'], "/static/images/")) && preg_match('#/w(\d+)-compressed\.jpeg$#i', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), $matches)){
            header("HTTP/1.1 200 OK");
            $url_parts = explode("/", $_SERVER['REQUEST_URI']);
            $width = (int)$matches[1];
            (new Files())->compress_image(str_replace("/w{$matches[1]}-compressed.jpeg", "", $_SERVER['REQUEST_URI']), $width);
            die;
        }
        $path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
        $api = rtrim($path, '/') === '/etc/im' || str_starts_with($path, '/api/') || str_starts_with($path, '/developer/api/');
        if ($url === '/404') {
            if ($api) {
                Access::deny(404);
            }
            http_response_code(404);
        } else {
            $params = [];
            $parts = explode('/', rtrim($path, '/'));
            $pattern = explode('/', rtrim($url, '/'));
            if (count($parts) !== count($pattern)) {
                return;
            }
            foreach ($pattern as $i => $part) {
                if (str_starts_with($part, '{') && $parts[$i] !== '') {
                    $params[trim($part, '{}')] = $parts[$i];
                } elseif ($part !== $parts[$i]) {
                    return;
                }
            }
            $methods = explode('|', $method);
            if ($method !== 'ANY' && !in_array($_SERVER['REQUEST_METHOD'], $methods, true)) {
                header('Allow: '.implode(', ', $methods));
                Access::deny(405);
            }
        }

        $access = $rule === 'closed' ? null : Access::current();
        $status = $access?->status($rule) ?? 403;
        if ($status !== 200) {
            if (!$api && $status === 401) {
                header('Location: /login');
                exit;
            }
            Access::deny($status);
        }
        $GLOBALS['session'] = $access->session;
        $GLOBALS['actor'] = $access->user;
        if (!$access->session) {
            unset($_COOKIE['zhabbler_session']);
        } else {
            $access->authorizeObject($url);
        }
        if (!$api && $url !== '/404' && isset($_GET['lang']) && is_string($_GET['lang'])) {
            (new \Web\Entities\Localization())->set_language($_GET['lang']);
            header('Location: /');
            exit;
        }
        if ($function !== null) {
            $function();
        } else {
            include $_SERVER['DOCUMENT_ROOT']."/Web/Presenters/$presenter.php";
        }
        exit;
    }
}

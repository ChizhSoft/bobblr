<?php declare(strict_types=1);
namespace Utilities;

use Nette\Database\Row;

final readonly class Access
{
    private function __construct(
        public ?Row $session,
        public ?Row $user,
        private bool $restricted = false,
    ) {}

    public static function current(): self
    {
        $ident = $_COOKIE['zhabbler_session'] ?? null;
        if (!is_string($ident) || !preg_match('/^[a-zA-Z0-9]{128}$/D', $ident)) {
            return new self(null, null);
        }

        $db = $GLOBALS['db'];
        // The legacy schema has case-insensitive, non-unique identifiers.
        $rows = $db->fetchAll('SELECT * FROM sessions WHERE sessionIdent = ? LIMIT 2', $ident);
        $session = $rows[0] ?? null;
        if (count($rows) !== 1 || !hash_equals($session->sessionIdent, $ident)
            || (int) $session->sessionExpires <= time() || $session->sessionToken === ''
            || $session->sessionIP === '' || $session->sessionUA === ''
            || $session->sessionIP !== ($_SERVER['REMOTE_ADDR'] ?? null)
            || $session->sessionUA !== ($_SERVER['HTTP_USER_AGENT'] ?? null)) {
            return new self(null, null);
        }

        $users = $db->fetchAll('SELECT * FROM users WHERE token = ? LIMIT 2', $session->sessionToken);
        $user = $users[0] ?? null;
        if (count($users) !== 1 || !hash_equals($user->token, $session->sessionToken) || $user->userID < 1) {
            return new self(null, null);
        }
        if (!self::active($user)) {
            return new self(null, null, true);
        }
        return new self($session, $user);
    }

    public static function active(Row $user): bool
    {
        return (string) $user->activated === '1' && $user->reason === '';
    }

    public function status(string $rule): int
    {
        return match ($rule) {
            'public' => 200,
            'guest' => $this->user ? 403 : 200,
            'member', 'admin' => !$this->user ? ($this->restricted ? 403 : 401)
                : ($rule === 'admin' && (string) $this->user->admin !== '1' ? 403 : 200),
            default => 403,
        };
    }

    public static function deny(int $status): never
    {
        http_response_code($status);
        header('Content-Type: application/json');
        exit(json_encode(['error' => match ($status) {
            401 => 'Authentication required',
            403 => 'Forbidden',
            404 => 'Not found',
            405 => 'Method not allowed',
            default => 'Request failed',
        }]));
    }

    public function authorizeObject(string $route): void
    {
        $db = $GLOBALS['db'];
        $id = $_POST['id'] ?? null;
        $owner = $this->user->userID;
        $allowed = match ($route) {
            '/api/Posts/edit_draft', '/api/Posts/delete_draft', '/api/Posts/publish_draft' =>
                $db->fetch('SELECT draftID FROM drafts WHERE draftID = ? AND draftBy = ?',
                    (int) ($route === '/api/Posts/publish_draft' ? ($_POST['draft_id'] ?? 0) : $id), $owner),
            '/api/Messages/delete_message' =>
                $db->fetch('SELECT messageID FROM messages WHERE messageID = ? AND messageBy = ?', (int) $id, $owner),
            '/api/Inbox/deleteMessage' =>
                $db->fetch('SELECT inboxID FROM inbox WHERE inboxID = ? AND inboxTo = ?', (int) $id, $owner),
            '/api/Posts/delete_comment' => $this->status('admin') === 200 || (is_string($id) &&
                $db->fetch('SELECT commentID FROM comments WHERE commentID = ? AND commentBy = ?', $id, $owner)),
            '/api/Posts/delete_post' => $this->status('admin') === 200 || $this->ownsPost($id),
            '/api/Posts/edit_post' => $this->ownsPost($_POST['urlid'] ?? null),
            '/etc/post_write' => !isset($_POST['edit_post']) || (isset($_POST['draft_edit'])
                ? $db->fetch('SELECT draftID FROM drafts WHERE draftID = ? AND draftBy = ?', (int) $_POST['edit_post'], $owner)
                : $this->ownsPost($_POST['edit_post'])),
            default => true, // Other explicitly registered routes have no additional check here.
        };
        if (!$allowed) {
            self::deny(403);
        }
        if (in_array($route, ['/etc/post_write', '/api/Posts/add', '/api/Posts/save_draft'], true)
            && !empty($_POST['question']) && (!is_string($_POST['question']) ||
                !$db->fetch('SELECT questionID FROM questions WHERE questionUniqueID = ? AND questionTo = ?', $_POST['question'], $owner))) {
            self::deny(403);
        }
    }

    private function ownsPost(mixed $id): bool
    {
        return is_string($id) && (bool) $GLOBALS['db']->fetch(
            'SELECT zhabID FROM zhabs WHERE zhabURLID = ? AND zhabBy = ?', $id, $this->user->userID);
    }
}

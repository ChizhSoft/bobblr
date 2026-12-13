<?php declare(strict_types=1);

// Stand-ins for the rendering layer and the subset of Nette used here.
// All SELECTs and mutations run against a fresh, in-memory SQLite database.
namespace Nette\Database {
    class Row extends \stdClass {}
}
namespace Web\Entities {
    class Localization {
        public function get_language(string $code): array { return []; }
    }
}
namespace Latte {
    class Engine {
        public function setTempDirectory(string $path): void {}
        public function render(string $path, array $params): void {
            echo basename($path);
        }
    }
}
namespace {
    use Nette\Database\Row;

    final class TestDatabase
    {
        public PDO $pdo;
        public function __construct()
        {
            $this->pdo = new PDO('sqlite::memory:');
            $this->pdo->exec("
                CREATE TABLE users(userID INTEGER PRIMARY KEY, nickname, token TEXT COLLATE NOCASE,
                    activated INTEGER, reason, admin INTEGER, whoCanWriteMsgs INTEGER,
                    email, password, profileImage, profileCover, name, biography);
                CREATE TABLE sessions(sessionID INTEGER PRIMARY KEY, sessionToken, sessionIdent TEXT COLLATE NOCASE, sessionIP, sessionUA);
                CREATE TABLE conversations(conversationID INTEGER PRIMARY KEY, conversationBy INTEGER, conversationTo INTEGER);
                INSERT INTO conversations VALUES (1,1,4),(2,1,5),(3,1,99);
                CREATE TABLE drafts(draftID INTEGER PRIMARY KEY, draftBy INTEGER, draftAnsweredTo);
                CREATE TABLE messages(messageID INTEGER PRIMARY KEY, messageBy INTEGER, messageTo INTEGER, messageImage);
                CREATE TABLE questions(questionID INTEGER PRIMARY KEY, questionUniqueID, questionTo INTEGER);
                CREATE TABLE inbox(inboxID INTEGER PRIMARY KEY, inboxTo INTEGER);
                CREATE TABLE notifications(notificationReaded INTEGER NOT NULL, notificationCausedBy, notificationBy, notificationTo, notificationLink, notificationAdded);
                CREATE TABLE emails(emailType INTEGER, emailCode, emailFor INTEGER);
                INSERT INTO emails VALUES (0, 'activate', 5), (0, 'denied', 4), (0, 'used', 1);
                INSERT INTO drafts VALUES (10, 2, ''), (11, 1, 'private');
                INSERT INTO messages VALUES (20, 2, 1, '');
                INSERT INTO questions VALUES (30, 'private', 2);
                INSERT INTO inbox VALUES (40, 2);
            ");
            $this->pdo->exec(file_get_contents(__DIR__.'/../../sql/security-core-3-2.sql'));
            $hash = password_hash('fixture-only', PASSWORD_BCRYPT, ['cost' => 4]);
            foreach (['alice','bob','mod','blocked','pending'] as $index => $name) {
                $id = $index + 1;
                $this->query('INSERT INTO users VALUES (?,?,?,?,?,?,?,?,?,?,?, ?,?)',
                    $id, $name, "secret-$id", (int) ($id !== 5), $id === 4 ? '0' : '',
                    (int) ($id === 3), 2, "$name@example.invalid", $hash, '', '', $name, '');
            }
            foreach (['a','b','c','d','e','f','g','h'] as $index => $letter) {
                $id = $index + 1;
                $this->query('INSERT INTO sessions VALUES (?,?,?,?,?,?)', $id,
                    'secret-'.($id >= 7 ? 1 : $id), str_repeat($letter, 128), '192.0.2.1', 'fixture',
                    $id === 7 ? time()-1 : time()+3600);
            }
        }

        public function query(string $sql, mixed ...$args): PDOStatement
        {
            if (is_array($args[0] ?? null) && str_starts_with($sql, 'INSERT INTO ')) {
                $fields = $args[0];
                $args = array_values($fields);
                $sql .= ' ('.implode(',', array_keys($fields)).') VALUES ('.implode(',', array_fill(0, count($args), '?')).')';
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($args);
            return $stmt;
        }

        public function fetchAll(string $sql, mixed ...$args): array
        {
            return $this->query($sql, ...$args)->fetchAll(PDO::FETCH_CLASS, Row::class);
        }

        public function fetch(string $sql, mixed ...$args): ?Row
        {
            return $this->fetchAll($sql, ...$args)[0] ?? null;
        }
    }

    // Each real route can exit, so run it in a separate PHP process.
    if (isset($argv[1])) {
        [$path, $cookie, $method, $_POST, $variant] = json_decode($argv[1], true);
        $root = dirname(__DIR__, 2);
        foreach (['Utilities/Access','Utilities/Router','Utilities/Strings','Web/Models/Sessions',
            'Web/Models/User','Web/Models/Messages','Web/Models/Posts','Web/Models/Notifications'] as $file) {
            require "$root/$file.php";
        }
        $_SERVER['DOCUMENT_ROOT'] = $root;
        $_SERVER['REQUEST_URI'] = $path;
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REMOTE_ADDR'] = $variant === 'ip' ? '192.0.2.2' : '192.0.2.1';
        $_SERVER['HTTP_USER_AGENT'] = $variant === 'ua' ? 'changed' : 'fixture';
        $_COOKIE = ['zhabbler_language' => 'en'];
        if ($cookie !== '') {
            $_COOKIE['zhabbler_session'] = is_string($cookie) ? str_repeat($cookie, 128) : $cookie;
        }
        $db = new TestDatabase();
        if ($variant === 'revoked') {
            $db->query('DELETE FROM sessions WHERE sessionID = 1');
        }
        if ($variant === 'demoted') {
            $db->query('UPDATE users SET admin = 0 WHERE userID = 3');
        }
        if ($variant === 'duplicate') {
            $db->query('UPDATE sessions SET sessionIdent = ? WHERE sessionID = 8', str_repeat('a', 128));
        }
        if ($variant === 'ban-cycle') {
            $user = new Web\Models\User();
            $user->ban_user('alice', 'secret-3', 'blocked');
            if ($db->fetch('SELECT sessionID FROM sessions WHERE sessionToken = ?', 'secret-1')) {
                throw new RuntimeException('Ban did not revoke all sessions');
            }
            $user->ban_user('alice', 'secret-3', 'lift');
        }
        $before = $db->pdo->query('SELECT total_changes()')->fetchColumn();
        http_response_code(200);
        ob_start();
        register_shutdown_function(static function () use ($db, $before) {
            $body = ob_get_clean();
            $writes = $db->pdo->query('SELECT total_changes()')->fetchColumn() - $before;
            $ids = $db->pdo->query('SELECT sessionID FROM sessions ORDER BY sessionID')->fetchAll(PDO::FETCH_COLUMN);
            echo json_encode([http_response_code(), $body, $writes, $ids]);
        });
        if ($variant === 'unknown-rule') {
            (new Utilities\Router())->add('POST', $path, 'typo', '', fn() => print('unexpected'));
        }
        require "$root/Web/routes.php";
    }

    $checks = 0;
    function check(string $path, mixed $cookie, int $status, string $method = 'POST', array $post = [],
                   string $variant = '', int $writes = 0, ?string $body = null, ?array $ids = null): void
    {
        global $checks;
        $request = json_encode([$path, $cookie, $method, $post, $variant]);
        $proc = proc_open([PHP_BINARY, __FILE__, $request], [1 => ['pipe','w']], $pipes);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($proc) !== 0) {
            throw new RuntimeException("Request failed: $path $variant");
        }
        [$actual, $response, $changes, $remaining] = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        if ($actual !== $status || $writes !== $changes || ($body !== null && !str_contains($response, $body))
            || ($ids !== null && $ids !== $remaining) || preg_match('/secret-|fixture-only|[a-zA-Z0-9]{128}|SQLSTATE|Stack trace/', $response)) {
            throw new RuntimeException("$method $path $variant expected $status and $writes writes, got $actual and $changes");
        }
        $checks++;
    }

    $destroy = '/api/Sessions/destroy';
    foreach (['', 'x', 'A', 'f', 'g', ['malformed']] as $cookie) {
        check($destroy, $cookie, 401);
    }
    foreach (['ip','ua','revoked','duplicate'] as $variant) {
        check($destroy, 'a', 401, variant: $variant);
    }
    foreach (['d','e'] as $cookie) {
        check($destroy, $cookie, 403);
        check('/api/Account/check_logged_in', $cookie, 200, body: '{"result":0}');
    }
    check('/api/Account/check_logged_in', 'a', 200, body: '{"result":1}');
    check('/api/Posts/get_all_posts', '', 401);
    check('/api/Posts/get_all_posts_count', '', 401, 'GET');
    check('/api/Account/register', '', 403);
    check('/api/Files/upload_image_by_url', 'a', 403);
    check('/api/unknown', 'a', 404);
    check('/api/new', 'c', 403, variant: 'unknown-rule');
    check('/admin/users', 'a', 403, 'GET', ['admin'=>1]);
    check('/admin/users', 'c', 403, 'GET', variant: 'demoted');
    check('/admin/users', 'c', 200, 'GET', body: 'users.latte');
    check('/admin/users/bob', 'a', 403, post: ['admin'=>1]);
    check('/api/User/get_user_details', 'a', 200, post: ['token'=>'secret-2','userID'=>2], body: '"nickname":"alice"');
    check('/api/User/get_user_details', 'b', 200, body: '"nickname":"bob"');
    foreach (['a','c'] as $cookie) {
        check('/api/Posts/delete_draft', $cookie, 403, post: ['id'=>10]);
        check('/api/Posts/publish_draft', $cookie, 403, post: ['draft_id'=>10]);
        check('/etc/post_write', $cookie, 403, post: ['edit_post'=>10, 'draft_edit'=>1]);
        check('/api/Posts/add', $cookie, 403, post: ['question'=>'private']);
        check('/api/Inbox/deleteMessage', $cookie, 403, post: ['id'=>40]);
        check('/api/Messages/delete_message', $cookie, 403, post: ['id'=>20]);
        check('/api/Messages/send_message', $cookie, 403, post: ['to'=>'bob','message'=>'test']);
        check('/api/Sessions/removeSession', $cookie, 403, post: ['ident'=>2]);
    }
    check($destroy, 'a', 401, variant: 'ban-cycle');
    check('/verification/denied', '', 403, 'GET');
    check('/verification/used', '', 403, 'GET');
    check('/verification/activate', '', 302, 'GET', writes: 2);
    check('/api/Posts/publish_draft', 'a', 403, post: [
        'draft_id'=>11, 'content'=>'test', 'urlid'=>'test', 'contains'=>0, 'who_comment'=>0, 'who_repost'=>0, 'tags'=>''
    ]);
    check('/api/Posts/delete_draft', 'b', 200, post: ['id'=>10], writes: 1);
    check('/api/Messages/delete_message', 'b', 200, post: ['id'=>20], writes: 1);
    check($destroy, 'a', 200, writes: 1, ids: [2,3,4,5,6,7,8]);
    check('/api/Sessions/removeSession', 'a', 200, post: ['ident'=>8], writes: 1, ids: [1,2,3,4,5,6,7]);
    check('/api/Sessions/removeSessions', 'a', 405, 'GET');
    check('/api/Sessions/removeSessions', 'a', 200, writes: 3, ids: [2,3,4,5,6]);
    foreach (['User/get_user_by_token','Sessions/create_session','RateLimit/increase_rate_limit','Unknown/missing'] as $operation) {
        check('/developer/api/'.$operation, '', 403, 'GET');
        check('/developer/api/'.$operation, 'c', 403);
    }
    foreach (['pending'=>403, 'blocked'=>403, 'missing'=>401, 'alice'=>200] as $name=>$status) {
        check('/api/Account/login', '', $status, post: ['email'=>"$name@example.invalid",'password'=>'fixture-only'],
            writes: $status === 200 ? 2 : 0);
    }
    foreach (['missing', 'blocked', 'pending', '', null, ['bad']] as $to) {
        foreach (['send_message', 'send_image', 'get_messages', 'check_is_there_an_unread_msgs'] as $operation) {
            check('/api/Messages/'.$operation, 'a', 403, post: ['to'=>$to, 'message'=>'test'], body: '{"error":"Forbidden"}');
        }
        check('/etc/im', 'a', 403, post: ['nickname'=>$to]);
        check('/api/User/get_user_by_nickname', 'a', 403, post: ['nickname'=>$to]);
    }
    check('/etc/im', '', 401);
    check('/api/User/get_user_by_nickname', 'a', 200, post: ['nickname'=>'bob'], body: '"nickname":"bob"');
    check('/api/Messages/get_conversations', 'a', 200, 'GET', body: '[]');
    check('/api/Messages/send_image', 'c', 403, post: ['to'=>'bob']);
    echo "$checks access checks passed.\n";
}

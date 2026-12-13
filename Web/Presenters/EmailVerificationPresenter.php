<?php declare(strict_types=1);
namespace Web\Presenters;
use Utilities\Access;

final class EmailVerificationPresenter
{
    public function load(array $params = []): void
    {
        $db = $GLOBALS['db'];
        $email = $db->fetch('SELECT emailCode, emailFor, activated, reason FROM emails JOIN users ON userID = emailFor WHERE emailType = 0 AND emailCode = ?', $params['code']);
        if (!$email || !hash_equals($email->emailCode, $params['code']) ||
            $email->reason !== '' || (int) $email->activated !== 0) {
            Access::deny(403);
        }
        // A verification link must not function as a reusable login credential.
        $db->query("UPDATE users SET activated = 1 WHERE userID = ? AND activated = 0 AND reason = ''", $email->emailFor);
        $db->query("DELETE FROM emails WHERE emailType = 0 AND emailFor = ?", $email->emailFor);
        header("Location: /login");
        exit;
    }
}
(new EmailVerificationPresenter())->load($params);

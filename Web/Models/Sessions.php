<?php declare(strict_types=1);
namespace Web\Models;
use Utilities\Database;
use Utilities\Strings;
use Web\Models\User;
use Nette;
#[\AllowDynamicProperties]
class Sessions
{
	public function destroy(): void
	{
		$this->removeSession((int) $GLOBALS['session']->sessionID);
	}

	public function get_session(string $session_ident): Nette\Database\Row
	{
		// Compatibility for presenters. Never look up a second identity.
		$current = $GLOBALS['session'] ?? null;
		if (!$current || !hash_equals($current->sessionIdent, $session_ident)) {
			\Utilities\Access::deny(401);
		}
		return $current;
	}

	public function get_sessions(string $token): array
	{
		return $GLOBALS['db']->fetchAll("SELECT sessionID, sessionIP, sessionUA FROM sessions WHERE sessionToken = ? AND sessionExpires > ?", $token, time());
	}

	public function removeSession(int $id): void
	{
		$current = $GLOBALS['session'];
		$db = $GLOBALS['db'];
		if (!$db->fetch("SELECT sessionID FROM sessions WHERE sessionID = ? AND sessionToken = ?", $id, $current->sessionToken)) {
			\Utilities\Access::deny(403);
		}
		$db->query("DELETE FROM sessions WHERE sessionID = ? AND sessionToken = ?", $id, $current->sessionToken);
		if ($id === (int) $current->sessionID) {
			setcookie("zhabbler_session", "", 1, "/");
		}
	}

	public function removeSessions(string $token): void
	{
		$GLOBALS['db']->query("DELETE FROM sessions WHERE sessionToken = ?", $token);
		if (($GLOBALS['session']->sessionToken ?? null) === $token) {
			setcookie("zhabbler_session", "", 1, "/");
		}
	}

	public function create(string $token): string
	{
		$users = $GLOBALS['db']->fetchAll("SELECT * FROM users WHERE token = ? LIMIT 2", $token);
		if($token !== '' && count($users) === 1 && hash_equals($users[0]->token, $token) && \Utilities\Access::active($users[0])){
			$ip = $_SERVER['REMOTE_ADDR'];
			$ua = $_SERVER['HTTP_USER_AGENT'];
			if(!(new Strings())->is_empty($ip) && !(new Strings())->is_empty($ua)){
				$session_ident = (new Strings())->random_string(128);
				$GLOBALS['db']->query("INSERT INTO sessions", [
					"sessionExpires" => time() + 7000000,
					"sessionIdent" => $session_ident,
					"sessionIP" => $ip,
					"sessionUA" => $ua,
					"sessionToken" => $token
				]);
				return $session_ident;
			}else{
				return "ERROR";
			}
		}else{
			return "ERROR";
		}
	}
}
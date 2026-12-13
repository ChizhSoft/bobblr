<?php declare(strict_types=1);
namespace Web\Models;
use Nette;
use Utilities\Access;
use Nette\Database\Row;
use Web\Models\User;
use Utilities\Strings;
use Utilities\Files;
use Utilities\RateLimit;
use Web\Models\Follow;
#[\AllowDynamicProperties]
class Messages
{
    public function get_conversations(string $token): array
    {
        $user = (new User())->get_user_by_token($token);
        $result = [];
        foreach ($GLOBALS['db']->fetchAll("SELECT * FROM conversations WHERE conversationBy = ? OR conversationTo = ? ORDER BY conversationID DESC", $user->userID, $user->userID) as $conversation) {
            $id = $conversation->conversationBy != $user->userID ? $conversation->conversationBy : $conversation->conversationTo;
            $profile = $GLOBALS['db']->fetch("SELECT * FROM users WHERE userID = ?", $id);
            if (!$profile || !Access::active($profile)) {
                continue;
            }
            $result[] = ["userID" => $profile->userID, "profileImage" => $profile->profileImage, "name" => $profile->name, "nickname" => $profile->nickname, "new_msgs" => $this->get_count_of_unreaded_msgs_of_user($user->token, $profile->userID)];
        }
        return $result;
    }

    public function allowed_to_write_msgs(string $token, Row $profile): bool
    {
        $user = (new User())->get_user_by_token($token);
        $id = $profile->userID;
        if($token === $profile->token){
            return true;
        }else{
            if($profile->whoCanWriteMsgs == 0){
                return true;
            }else if($profile->whoCanWriteMsgs == 1 && (new Follow())->check_follow_existence($token, $id) && (new Follow())->check_follow_existence($profile->token, $user->userID)){
                return true;
            }else{
                return false;
            }
        }
    }

    public function delete_message(string $token, int $id): void
    {
        $user = (new User())->get_user_by_token($token);
        $message = $this->get_message($id);
        if($user->userID == $message->messageBy){
            if(!empty($message->messageImage)){
                $image_path = $_SERVER['DOCUMENT_ROOT']."/Web/public".openssl_decrypt($message->messageImage, 'aes-256-ecb', ENCRYPTION_KEY.md5($message->nickname));
                unlink($image_path);
            }
            $GLOBALS['db']->query("DELETE FROM messages WHERE messageID = ?", $id);
        }
    }

    public function get_message(int $id): Nette\Database\Row
    {
        return $GLOBALS['db']->fetch("SELECT * FROM messages LEFT JOIN users ON userID = messageBy WHERE messageID = ?", $id);
    }

    public function get_conversation(string $token, int $to): Nette\Database\Row
    {
        $user = (new User())->get_user_by_token($token);
        if((new User())->check_user_existence_by_id($to)){
            return $GLOBALS['db']->fetch("SELECT * FROM conversations WHERE (conversationBy = ? AND conversationTo = ?) OR (conversationBy = ? AND conversationTo = ?)", $user->userID, $to, $to, $user->userID);
        }
    }

    public function new_conversation(string $token, int $to): void
    {
        $user = (new User())->get_user_by_token($token);
        if((new User())->check_user_existence_by_id($to)){
            $GLOBALS['db']->query("INSERT INTO conversations", [
                "conversationBy" => $user->userID,
                "conversationTo" => $to
            ]);
        }
    }

    public function get_count_of_unreaded_msgs_of_user(string $token, int $to): int
    {
        $user = (new User())->get_user_by_token($token);
        return $GLOBALS['db']->query("SELECT * FROM messages LEFT JOIN users ON userID = messageBy WHERE messageBy = ? AND messageTo = ? AND messageReaded != 1 AND reason = ''", $to, $user->userID)->getRowCount();
    }

    public function update_conversation(string $token, int $to): void
    {
        $user = (new User())->get_user_by_token($token);
        if((new User())->check_user_existence_by_id($to)){
            $conversation = $this->get_conversation($token, $to);
            $GLOBALS['db']->query("DELETE FROM conversations WHERE conversationBy = ? AND conversationTo = ?", $conversation->conversationBy, $conversation->conversationTo);
            $this->new_conversation($token, $to);
        }
    }

    public function check_conversation_existence(string $token, int $to): bool
    {
        $user = (new User())->get_user_by_token($token);
        return ($GLOBALS['db']->query("SELECT * FROM conversations WHERE (conversationBy = ? AND conversationTo = ?) OR (conversationBy = ? AND conversationTo = ?)", $user->userID, $to, $to, $user->userID)->getRowCount() > 0 ? true : false);
    }

    public function get_count_of_unread_messages(string $token): int
    {
        $user = (new User())->get_user_by_token($token);
        return $GLOBALS['db']->query("SELECT * FROM messages LEFT JOIN users ON userID = messageBy WHERE messageTo = ? AND messageReaded != 1 AND reason = ''", $user->userID)->getRowCount();
    }

    private function checkSend(string $token, mixed $nickname): Row
    {
        $profile = (new User())->requireActiveProfile($nickname);
        if (!$this->allowed_to_write_msgs($token, $profile)) {
            Access::deny(403);
        }
        if ((new Strings())->is_empty(ENCRYPTION_KEY)) {
            Access::deny(503);
        }
        return $profile;
    }

    private function recordConversation(string $token, int $to): void
    {
        if ($this->check_conversation_existence($token, $to)) {
            $this->update_conversation($token, $to);
        } else {
            $this->new_conversation($token, $to);
        }
    }

    public function send_message(string $token, mixed $nickname, mixed $message): void
    {
        $profile = $this->checkSend($token, $nickname);
        $user = (new User())->get_user_by_token($token);
        $message = is_string($message) ? (new Strings())->convert($message) : '';
        if ((new Strings())->is_empty($message)) {
            Access::deny(400);
        }
        $encrypted = openssl_encrypt($message, 'aes-256-ecb', ENCRYPTION_KEY.md5($user->nickname));
        if ($encrypted === false) {
            Access::deny(503);
        }
        $this->recordConversation($token, $profile->userID);
        (new RateLimit())->increase_rate_limit($token);
        $GLOBALS['db']->query("INSERT INTO messages", [
            "messageBy" => $user->userID,
            "messageTo" => $profile->userID,
            "messageContent" => $encrypted,
            "messageImage" => "",
            "messageAdded" => date("Y-m-d H:i:s"),
            "messageReaded" => ($user->userID == $profile->userID ? 1 : 0)
        ]);
        header('Content-Type: application/json');
        exit(json_encode(["error" => null]));
    }

    public function check_is_there_an_unread_msgs(string $token, mixed $to): void
    {
        header('Content-Type: application/json');
        $user = (new User())->get_user_by_token($token);
        $profile = (new User())->requireActiveProfile($to);
        $result = ["result" => 0];
        foreach($GLOBALS['db']->fetchAll("SELECT * FROM messages LEFT JOIN users ON userID = messageBy WHERE (messageBy = ? AND messageTo = ?) OR (messageBy = ? AND messageTo = ?)", $user->userID, $profile->userID, $profile->userID, $user->userID) as $message){
            if($message->messageReaded == 0){
                $result = ["result" => 1];
            }
        }
        die(json_encode($result));
    }
    
    public function send_image(string $token, mixed $to, ?array $file): void
    {
        $profile = $this->checkSend($token, $to);
        $user = (new User())->get_user_by_token($token);
        $image = (new Files())->upload_image($token, $file, false);
        if (!empty($image['error']) || empty($image['url'])) {
            Access::deny(400);
        }
        $encrypted = openssl_encrypt($image['url'], 'aes-256-ecb', ENCRYPTION_KEY.md5($user->nickname));
        if ($encrypted === false) {
            Access::deny(503);
        }
        $this->recordConversation($token, $profile->userID);
        $GLOBALS['db']->query("INSERT INTO messages", [
            "messageBy" => $user->userID,
            "messageTo" => $profile->userID,
            "messageContent" => "",
            "messageImage" => $encrypted,
            "messageAdded" => date("Y-m-d H:i:s"),
            "messageReaded" => ($user->userID == $profile->userID ? 1 : 0)
        ]);
        header('Content-Type: application/json');
        exit(json_encode(["error" => null]));
    }

    public function get_messages(string $token, mixed $nickname): void
    {
        header('Content-Type: application/json');
        $to = (new User())->requireActiveProfile($nickname)->userID;
        $user = (new User())->get_user_by_token($token);
        $result = [];
        foreach($GLOBALS['db']->fetchAll("SELECT * FROM messages LEFT JOIN users ON userID = messageBy WHERE (messageBy = ? AND messageTo = ?) OR (messageBy = ? AND messageTo = ?) AND reason = ''", $user->userID, $to, $to, $user->userID) as $message){
            $msg = openssl_decrypt($message->messageContent, 'aes-256-ecb', ENCRYPTION_KEY.md5($message->nickname));
            $msg = (!empty($msg) && empty($message->messageImage) ? $msg : "");
            $image = (!empty($message->messageImage) ? openssl_decrypt($message->messageImage, 'aes-256-ecb', ENCRYPTION_KEY.md5($message->nickname)) : "");
            $result[] = ["id" => $message->messageID, "profileImage" => $message->profileImage, "nickname" => $message->nickname, "message" => nl2br($msg), "added" => (string)$message->messageAdded, "image" => $image, "messageByUser" => ($user->userID == $message->messageBy ? 1 : 0), "readed" => $message->messageReaded];
            if($user->userID != $message->userID && $message->messageReaded != 1){
                $GLOBALS['db']->query("UPDATE messages SET messageReaded = 1 WHERE messageID = ?", $message->messageID);
            }
        }
        die(json_encode($result));
    }
}
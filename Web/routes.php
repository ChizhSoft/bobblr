<?php declare(strict_types=1);
$Router = (new Utilities\Router());
// Public APIs
$Router->add("ANY", "/developer/api/{class}/{func}", "closed", "ZhabblerAPIPresenter");
$Router->add("GET", "/developer/api/", "public", "", function(){
    header("Location: https://zhabbler.github.io/docs/");
});

$Router->add("GET", "/", "member", "IndexPresenter");
$Router->add("GET", "/register", "guest", "RegisterPresenter");
$Router->add("GET", "/login", "guest", "LoginPresenter");
$Router->add("GET", "/password_reset", "guest", "PasswordResetPresenter");
$Router->add("GET", "/password_reset/{code}", "guest", "PasswordResetPresenter");
$Router->add("GET", "/dashboard", "member", "DashboardPresenter");
$Router->add("GET", "/help/{page}", "public", "HelpPresenter");
$Router->add("GET", "/tagged/{tagged}", "member", "TaggedPresenter");
$Router->add("GET", "/search", "member", "SearchPresenter");
$Router->add("GET", "/profile/{nickname}", "member", "ProfilePresenter");
$Router->add("GET", "/profile/{nickname}/{section}", "member", "ProfilePresenter");
$Router->add("GET", "/zhab/{id}", "member", "ZhabPresenter");
$Router->add("GET", "/destroy_account", "member", "DestroyAccountPresenter");
$Router->add("GET", "/dashboard/explore", "member", "ExplorePresenter");
$Router->add("GET", "/dashboard/mytags", "member", "MyTagsPresenter");
$Router->add("GET", "/dashboard/popular", "member", "PopularPresenter");
$Router->add("GET", "/admin/users", "admin", "admin/UsersPresenter");
$Router->add("GET", "/admin/questions", "admin", "admin/QuestionsPresenter");
$Router->add("GET|POST", "/admin/users/{nickname}", "admin", "admin/UserPresenter");
$Router->add("GET", "/admin/ban_user", "admin", "admin/BanUserPresenter");
$Router->add("GET", "/admin/comments", "admin", "admin/CommentsPresenter");
$Router->add("GET|POST", "/admin/add_user", "admin", "admin/AddUserPresenter");
$Router->add("GET|POST", "/admin/reports", "admin", "admin/ReportsPresenter");
$Router->add("GET", "/settings/{act}", "member", "SettingsPresenter");
$Router->add("GET", "/verification/{code}", "guest", "EmailVerificationPresenter");
$Router->add("GET", "/inbox", "member", "InboxPresenter");
$Router->add("GET", "/messages", "member", "MessagesPresenter");
$Router->add("GET", "/donate", "public", "DonatePresenter");
$Router->add("GET", "/myblog", "member", "MyBlogPresenter");
$Router->add("GET", "/myblog/{section}", "member", "MyBlogPresenter");
$Router->add("GET", "/me", "member", "", function(){
	header("Location: /profile/".(new Web\Models\User())->get_user_by_token($GLOBALS['session']->sessionToken)->nickname);
	die;
});

// etc
$Router->add("GET|POST", "/etc/post_write", "member", "etc/PostWritePresenter");
$Router->add("GET", "/etc/post_usr_interact", "member", "etc/PostUsrInteractPresenter");
$Router->add("GET", "/etc/messages", "member", "etc/MessagesPresenter");
$Router->add("GET", "/etc/activity", "member", "etc/ActivityPresenter");
$Router->add("POST", "/etc/im", "member", "etc/IMPresenter");
$Router->add("GET", "/etc/add_tags", "member", "etc/AddTagsPresenter");
$Router->add("POST", "/etc/ask_question", "member", "etc/AskQuestionPresenter");

// APIs
$Router->add("POST", "/api/Localization/get_string", "public", "", function(){
	header('Content-Type: application/json');
	echo json_encode((new Web\Entities\Localization())->get_language($_COOKIE['zhabbler_language']));
	die;
});
$Router->add("POST", "/api/Account/register", "closed", "");
$Router->add("POST", "/api/Sessions/destroy", "member", "", function(){
	(new Web\Models\Sessions())->destroy();
});
$Router->add("POST", "/api/Account/login", "guest", "", function(){
	if (!is_string($_POST['email'] ?? null) || !is_string($_POST['password'] ?? null)) {
		Utilities\Access::deny(401);
	}
	(new Web\Models\User())->login($_POST['email'], $_POST['password']);
});
$Router->add("POST", "/api/Files/upload_image", "member", "", function(){
	(new Utilities\Files())->upload_image($GLOBALS['session']->sessionToken, $_FILES['image'], true);
});
$Router->add("POST", "/api/Files/upload_gif", "member", "", function(){
	(new Utilities\Files())->upload_gif($GLOBALS['session']->sessionToken, $_FILES['gif']);
});
$Router->add("POST", "/api/Files/upload_image_by_url", "closed", "");
$Router->add("POST", "/api/Files/upload_video", "member", "", function(){
	(new Utilities\Files())->upload_video($GLOBALS['session']->sessionToken,$_FILES['video'], true);
});
$Router->add("POST", "/api/Files/upload_audio", "member", "", function(){
	(new Utilities\Files())->upload_audio($GLOBALS['session']->sessionToken,$_FILES['audio'], true);
});
$Router->add("POST", "/api/Account/change_profile_image", "member", "", function(){
	(new Web\Models\User())->change_profile_image($GLOBALS['session']->sessionToken, $_FILES['avatar']);
});
$Router->add("POST", "/api/Account/change_profile_cover", "member", "", function(){
	(new Web\Models\User())->change_profile_cover($GLOBALS['session']->sessionToken, $_FILES['cover']);
});
$Router->add("POST", "/api/Account/update_user_info", "member", "", function(){
	(new Web\Models\User())->update_user_info($GLOBALS['session']->sessionToken, $_POST['name'], $_POST['nickname'], $_POST['biography'], $_POST['accent'], $_POST['background']);
});
$Router->add("POST", "/api/User/search_users", "member", "", function(){
	(new Web\Models\User())->search_users($_POST['query'], (int)$_POST['last_id']);
});
$Router->add("POST", "/api/User/get_user_by_nickname", "member", "", function(){
	(new Web\Models\User())->get_user_by_nickname_json($_POST['nickname']);
});
$Router->add("POST", "/api/User/get_user_details", "member", "", function(){
	(new Web\Models\User())->get_user_by_token_json($GLOBALS['session']->sessionToken);
});
$Router->add("POST", "/api/Posts/like", "member", "", function(){
	(new Web\Models\Posts())->like($GLOBALS['session']->sessionToken, $_POST['id']);
});
$Router->add("POST", "/api/Posts/add", "member", "", function(){
	(new Web\Models\Posts())->add($_POST['content'], (!(new Utilities\Strings())->is_empty($_POST['post_id']) ? $_POST['post_id'] : null), (int)$_POST['post_contains'], (int)$_POST['who_can_comment'], (int)$_POST['who_can_repost'], $_POST['repost'], $_POST['question'], $_POST['tags']);
});
$Router->add("POST", "/api/Posts/get_comments", "member", "", function(){
	(new Web\Models\Posts())->get_comments($_POST['id'], $GLOBALS['session']->sessionToken);
});
$Router->add("POST", "/api/Posts/comment", "member", "", function(){
	(new Web\Models\Posts())->comment($GLOBALS['session']->sessionToken, $_POST['id'], $_POST['comment']);
});
$Router->add("POST", "/api/Posts/delete_post", "member", "", function(){
	(new Web\Models\Posts())->delete_post($_POST['id'], $GLOBALS['session']->sessionToken);
});
$Router->add("POST", "/api/Posts/delete_comment", "member", "", function(){
	(new Web\Models\Posts())->delete_comment($_POST['id'], $GLOBALS['session']->sessionToken);
});
$Router->add("POST", "/api/Posts/get_who_liked", "member", "", function(){
	(new Web\Models\Posts())->get_who_liked($_POST['id']);
});
$Router->add("POST", "/api/Follow/follow", "member", "", function(){
	(new Web\Models\Follow())->follow($GLOBALS['session']->sessionToken, (int)$_POST['id']);
});
$Router->add("POST", "/api/Messages/send_message", "member", "", function(){
	(new Web\Models\Messages())->send_message($GLOBALS['session']->sessionToken, (new Web\Models\User())->get_user_by_nickname($_POST['to'])->userID, $_POST['message']);
});
$Router->add("POST", "/api/Messages/check_is_there_an_unread_msgs", "member", "", function(){
	(new Web\Models\Messages())->check_is_there_an_unread_msgs($GLOBALS['session']->sessionToken, $_POST['to']);
});
$Router->add("POST", "/api/Messages/send_image", "member", "", function(){
	(new Web\Models\Messages())->send_image($GLOBALS['session']->sessionToken, $_POST['to'], $_FILES['image']);
});
$Router->add("POST", "/api/Messages/get_messages", "member", "", function(){
	(new Web\Models\Messages())->get_messages($GLOBALS['session']->sessionToken, (new Web\Models\User())->get_user_by_nickname($_POST['to'])->userID);
	die;
});
$Router->add("POST", "/api/Account/check_logged_in", "public", "", function(){
	header('Content-Type: application/json');
	die(json_encode(["result" => (isset($GLOBALS['session']) ? 1 : 0)]));
});
$Router->add("POST", "/api/Personalization/change_navbar_style", "member", "", function(){
	(new Web\Models\Personalization())->change_navbar_style($GLOBALS['session']->sessionToken, (int)$_POST['which']);
});
$Router->add("POST", "/api/Personalization/change_color_pallete", "member", "", function(){
	(new Web\Models\Personalization())->change_color_pallete($GLOBALS['session']->sessionToken, $_POST['color_pallete']);
});
$Router->add("POST", "/api/Posts/get_reposts", "member", "", function(){
	(new Web\Models\Posts())->get_reposts($_POST['id']);
});
$Router->add("POST", "/api/User/report", "member", "", function(){
	(new Web\Models\User())->report($GLOBALS['session']->sessionToken, $_POST['nickname']);
});
$Router->add("POST", "/api/Posts/get_posts_by_tag", "member", "", function(){
	(new Web\Models\Posts())->get_posts_by_tag((int)$_POST['last_id'], $GLOBALS['session']->sessionToken, $_POST['tag']);
});
$Router->add("POST", "/api/Posts/get_posts_by_tag_count", "member", "", function(){
	echo((new Web\Models\Posts())->get_posts_by_tag_count($_POST['tag']));
	die;
});
$Router->add("POST", "/api/Posts/get_all_posts", "member", "", function(){
	(new Web\Models\Posts())->get_all_posts((int)$_POST['last_id'], $GLOBALS['session']->sessionToken);
});
$Router->add("POST", "/api/Posts/get_posts_by_followings", "member", "", function(){
	(new Web\Models\Posts())->get_posts_by_followings((int)$_POST['last_id'], $GLOBALS['session']->sessionToken);
});
$Router->add("POST", "/api/Inbox/deleteMessage", "member", "", function(){
	(new Web\Models\Inbox())->deleteMessage($GLOBALS['session']->sessionToken, (int)$_POST['id']);
});
$Router->add("POST", "/api/Posts/get_all_popular_posts", "member", "", function(){
	(new Web\Models\Posts())->get_all_popular_posts($GLOBALS['session']->sessionToken);
});
$Router->add("GET", "/api/Posts/get_all_posts_count", "member", "", function(){
	echo((new Web\Models\Posts())->get_all_posts_count());
	die;
});
$Router->add("GET", "/api/Posts/get_posts_by_followings_count", "member", "", function(){
	echo((new Web\Models\Posts())->get_posts_by_followings_count($GLOBALS['session']->sessionToken));
	die;
});
$Router->add("POST", "/api/Posts/get_posts_by_tags", "member", "", function(){
	(new Web\Models\Posts())->get_posts_by_tags((int)$_POST['last_id'], $GLOBALS['session']->sessionToken);
	die;
});
$Router->add("GET", "/api/Posts/get_posts_by_tags_count", "member", "", function(){
	echo((new Web\Models\Posts())->get_posts_by_tags_count($GLOBALS['session']->sessionToken));
	die;
});
$Router->add("POST", "/api/Posts/get_posts_by_user_count", "member", "", function(){
	echo((new Web\Models\Posts())->get_posts_by_user_count($_POST['nickname']));
	die;
});
$Router->add("POST", "/api/Posts/get_posts_by_user", "member", "", function(){
	(new Web\Models\Posts())->get_posts_by_user((int)$_POST['last_id'], $_POST['nickname'], $GLOBALS['session']->sessionToken);
});
$Router->add("POST", "/api/Sessions/removeSession", "member", "", function(){
	(new Web\Models\Sessions())->removeSession((int) ($_POST['ident'] ?? 0));
});
$Router->add("POST", "/api/Sessions/removeSessions", "member", "", function(){
	(new Web\Models\Sessions())->removeSessions($GLOBALS['session']->sessionToken);
});
$Router->add("POST", "/api/User/change_email", "member", "", function(){
	(new Web\Models\User())->change_email($_POST['email'], $_POST['password'], $GLOBALS['session']->sessionToken);
	die;
});
$Router->add("POST", "/api/User/change_password", "member", "", function(){
	(new Web\Models\User())->change_password($_POST['password'], $_POST['new_password'], $GLOBALS['session']->sessionToken);
	die;
});
$Router->add("POST", "/api/Account/delete_account", "member", "", function(){
	(new Web\Models\User())->delete_account($_POST['password']);
});
$Router->add("POST", "/api/Follow/get_following", "member", "", function(){
	(new Web\Models\Follow())->get_following($_POST['nickname'], $GLOBALS['session']->sessionToken, (int)$_POST['last_id']);
});
$Router->add("POST", "/api/Follow/get_followings_count", "member", "", function(){
	echo((new Web\Models\Follow())->get_followings_count($_POST['nickname']));
	die;
});
$Router->add("POST", "/api/Posts/get_liked_posts_count", "member", "", function(){
	echo((new Web\Models\Posts())->get_liked_posts_count($_POST['nickname']));
	die;
});
$Router->add("POST", "/api/Posts/get_liked_posts", "member", "", function(){
	(new Web\Models\Posts())->get_liked_posts((int)$_POST['last_id'], $_POST['nickname'], $GLOBALS['session']->sessionToken);
});
$Router->add("POST", "/api/User/change_confidential_settings", "member", "", function(){
	(new Web\Models\User())->change_confidential_settings($GLOBALS['session']->sessionToken, (int)$_POST['liked'], (int)$_POST['following'], (int)$_POST['questions'], (int)$_POST['write_msgs']);
	die;
});
$Router->add("POST", "/api/Posts/search_posts", "member", "", function(){
	(new Web\Models\Posts())->search_posts((int)$_POST['last_id'], $_POST['query'], $GLOBALS['session']->sessionToken);
});
$Router->add("POST", "/api/Posts/search_posts_count", "member", "", function(){
	echo((new Web\Models\Posts())->search_posts_count($_POST['query']));
	die;
});
$Router->add("POST", "/api/User/get_query_count", "member", "", function(){
	echo((new Web\Models\User())->get_query_count($_POST['query']));
	die;
});
$Router->add("POST", "/api/Questions/ask_question", "member", "", function(){
	(new Web\Models\Questions())->ask_question($GLOBALS['session']->sessionToken, $_POST['question'], $_POST['to'], (int)$_POST['anonymous']);
});
$Router->add("GET", "/api/Posts/search_tags", "member", "", function(){
	(new Web\Models\Posts())->search_tags($_GET['query']);
});
$Router->add("GET", "/api/Posts/add_followed_tags", "member", "", function(){
	(new Web\Models\Posts())->add_followed_tags($GLOBALS['session']->sessionToken, $_GET['tags']);
});
$Router->add("GET", "/api/Messages/get_conversations", "member", "", function(){
	header('Content-Type: application/json');
	echo(json_encode((new Web\Models\Messages())->get_conversations($GLOBALS['session']->sessionToken)));
});
$Router->add("POST", "/api/Messages/delete_message", "member", "", function(){
	(new Web\Models\Messages())->delete_message($GLOBALS['session']->sessionToken, (int)$_POST['id']);
});
$Router->add("POST", "/api/Account/password_reset", "guest", "", function(){
	(new Web\Models\User())->password_reset($_POST['email']);
});
$Router->add("POST", "/api/Account/password_reset_change", "guest", "", function(){
	(new Web\Models\User())->password_reset_change($_POST['code'], $_POST['password'], $_POST['repassword']);
});
$Router->add("POST", "/api/Posts/edit_post", "member", "", function(){
	(new Web\Models\Posts())->edit_post($GLOBALS['session']->sessionToken, $_POST['content'], $_POST['urlid'], $_POST['tags']);
});
$Router->add("POST", "/api/Posts/save_draft", "member", "", function(){
	(new Web\Models\Posts())->save_draft($GLOBALS['session']->sessionToken, $_POST['tags'], $_POST['content'], $_POST['repost'], $_POST['question']);
});
$Router->add("POST", "/api/Posts/get_drafts", "member", "", function(){
	(new Web\Models\Posts())->get_drafts((int)$_POST['last_id'], $GLOBALS['session']->sessionToken);
});
$Router->add("GET", "/api/Posts/get_drafts_count", "member", "", function(){
	echo (new Web\Models\Posts())->get_drafts_count($GLOBALS['session']->sessionToken);
	die;
});
$Router->add("POST", "/api/Posts/delete_draft", "member", "", function(){
	(new Web\Models\Posts())->delete_draft($GLOBALS['session']->sessionToken, (int)$_POST['id']);
});
$Router->add("POST", "/api/Posts/edit_draft", "member", "", function(){
	(new Web\Models\Posts())->edit_draft($GLOBALS['session']->sessionToken, $_POST['content'], (int)$_POST['id'], $_POST['tags']);
});
$Router->add("POST", "/api/Posts/publish_draft", "member", "", function(){
	(new Web\Models\Posts())->publish_draft($GLOBALS['session']->sessionToken, (int)$_POST['draft_id'], $_POST['content'], $_POST['urlid'], (int)$_POST['contains'], (int)$_POST['who_comment'], (int)$_POST['who_repost'], $_POST['tags']);
});
$Router->add("POST", "/api/Follow/get_followers", "member", "", function(){
	(new Web\Models\Follow())->get_followers($GLOBALS['session']->sessionToken, (int)$_POST['last_id']);
});
$Router->add("POST", "/api/Follow/get_my_followers_count", "member", "", function(){
	echo((new Web\Models\Follow())->get_my_followers_count($GLOBALS['session']->sessionToken));
	die;
});
$Router->add("POST", "/api/Posts/get_post_by_id", "member", "", function(){
	(new Web\Models\Posts())->get_post_by_id($GLOBALS['session']->sessionToken, $_POST['post_id']);
});

// 404
$Router->add("ANY", "/404", "public", "NotFoundPresenter");

// Run with jquery 3.7.1 and jsdom 26.1.0. No external requests.
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {JSDOM} = require('jsdom');

const dom = new JSDOM(`<div id="app">
    <form method="post" action="/api/Account/login">
        <input name="email"><button type="submit">Login</button>
    </form>
</div>`, {url: 'https://example.invalid/login', runScripts: 'outside-only'});
const {window} = dom;
const $ = window.$ = require('jquery')(window);
const malicious = '<img src=x onerror=alert(1)>';
const dictionary = {
    access_login: 'Войдите снова',
    access_credentials: 'Проверьте почту и пароль',
    access_denied: 'Нет доступа',
    access_login_denied: 'Вход недоступен',
    access_recipient: 'Получатель недоступен',
    something_went_wrong: 'Ошибка'
};
let status = 401;
let finishLocalization;
$.ajaxTransport('+*', options => ({
    send(headers, complete) {
        if (options.url === '/api/Localization/get_string') {
            finishLocalization = () => complete(200, 'OK', {json: dictionary});
        } else {
            complete(status, 'Error', {json: {error: malicious, detail: 'internal'}});
        }
    },
    abort() {}
}));

window.eval(readFileSync(__dirname + '/../../Web/public/static/js/main.js', 'utf8'));
function verify(message) {
    assert.equal($('.error').length, 1);
    assert.equal($('.error span').text(), message);
    assert.equal($('.error img').length, 0);
    assert.equal($('button').prop('disabled'), false);
    assert.equal($('.new_btn_loader').length, 0);
    $('.errors').remove();
}

async function run() {
    await new Promise(resolve => $(resolve));
    assert.equal($('.error').length, 0);
    $('form').trigger('submit');
    finishLocalization();
    verify(dictionary.access_credentials);
    status = 403;
    $('form').trigger('submit');
    verify(dictionary.access_login_denied);
    $.post('/api/Messages/send_message').fail(window.requestFailed);
    verify(dictionary.access_recipient);
    $.post('/api/Sessions/removeSession');
    verify(dictionary.access_denied);
    status = 401;
    $.post('/api/Messages/send_image').fail(window.requestFailed);
    verify(dictionary.access_login);
    status = 500;
    $('form').trigger('submit');
    verify(dictionary.something_went_wrong);
    dictionary.access_denied = malicious;
    status = 403;
    $.post('/api/Posts/delete_draft');
    verify(malicious);
    window.WebSocket = class { addEventListener() {} };
    const scripts = __dirname + '/../../Web/public/static/js/';
    window.eval(readFileSync(scripts + 'new_messenger.js', 'utf8') + '\nwindow.chat = messenger;');
    window.eval(readFileSync(scripts + 'messages.js', 'utf8'));
    window.connection = true;
    $('#app').append('<div class="new_msgr_msgs_wmform_input"><textarea id="message"></textarea></div>' +
        '<div class="main_messages_write_message_textarea"><textarea></textarea></div>');
    $('textarea').val('unsent');
    for (const ui of [window.chat, window]) {
        ui.sendMessage('unavailable');
        verify(dictionary.access_recipient);
        assert.deepEqual($('textarea').map((_, el) => el.value).get(), ['unsent', 'unsent']);
        ui.sendImage({files: [new window.File(['fixture'], 'fixture.png')]}, 'unavailable');
        verify(dictionary.access_recipient);
    }
    console.log('11 interface scenarios passed.');
}
run().finally(() => window.close());

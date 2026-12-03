// Telegram relay for subhamoy.co.in — the hosting blocks api.telegram.org,
// so the site sends Bot API calls here and Google forwards them.
const ALLOWED = ['getMe', 'setWebhook', 'deleteWebhook', 'setMyCommands', 'sendMessage',
                 'answerCallbackQuery', 'editMessageText'];

function doPost(e) {
  let d;
  try { d = JSON.parse(e.postData.contents); } catch (err) { return reply({ ok: false, description: 'bad json' }); }
  if (!/^\d{5,15}:[A-Za-z0-9_-]{30,60}$/.test(d.token || '') || ALLOWED.indexOf(d.method) < 0) {
    return reply({ ok: false, description: 'not allowed' });
  }
  const res = UrlFetchApp.fetch('https://api.telegram.org/bot' + d.token + '/' + d.method, {
    method: 'post', contentType: 'application/json',
    payload: JSON.stringify(d.params || {}), muteHttpExceptions: true
  });
  return ContentService.createTextOutput(res.getContentText()).setMimeType(ContentService.MimeType.JSON);
}

function doGet() { return reply({ ok: true, relay: 'telegram' }); }

function reply(o) {
  return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON);
}

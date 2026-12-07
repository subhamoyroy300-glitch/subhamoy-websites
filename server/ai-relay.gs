// Relay for the shop AI agent (subhamoy.co.in/ai) — only needed if the hosting
// blocks outbound calls to Anthropic, Meta, Telegram or CallMeBot.
// Deploy: Apps Script → New project → paste → Project Settings → Script properties:
//   RELAY_SECRET = a long random string (same value in AI admin → Settings → Relay secret)
// Deploy → New deployment → Web app → Execute as: Me, Who has access: Anyone → copy the URL
// into AI admin → Settings → Relay URL.
const HOSTS = ['api.anthropic.com', 'graph.facebook.com', 'api.telegram.org', 'api.callmebot.com'];

function doPost(e) {
  let d;
  try { d = JSON.parse(e.postData.contents); } catch (err) { return out({ code: 0, body: 'bad json' }); }
  const secret = PropertiesService.getScriptProperties().getProperty('RELAY_SECRET') || '';
  if (!secret || d.secret !== secret) return out({ code: 0, body: 'not allowed' });
  const m = String(d.url || '').match(/^https:\/\/([^\/?#]+)/);
  if (!m || HOSTS.indexOf(m[1]) < 0) return out({ code: 0, body: 'host not allowed' });
  const opt = { method: String(d.method || 'post').toLowerCase(), headers: d.headers || {}, muteHttpExceptions: true, followRedirects: true };
  if (opt.headers['Content-Type']) { opt.contentType = opt.headers['Content-Type']; delete opt.headers['Content-Type']; }
  if (d.body) opt.payload = d.body;
  const res = UrlFetchApp.fetch(d.url, opt);
  return out({ code: res.getResponseCode(), body: res.getContentText() });
}

function doGet() { return out({ ok: true, relay: 'ai-agent' }); }

function out(o) {
  return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON);
}

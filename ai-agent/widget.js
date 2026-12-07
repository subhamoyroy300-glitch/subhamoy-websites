/* Dokaner AI chat widget.
   <script src="https://subhamoy.co.in/ai/widget.js" data-shop="shop-slug" defer></script>
   Optional: data-color="#1e3a5f"  data-title="Ma Kali Store"  data-greeting="Namaskar! Ki lagbe?"
             data-inline="#box"  (draws the chat inside that element instead of a floating button) */
(function () {
  var me = document.currentScript || document.querySelector('script[data-shop][src*="widget.js"]');
  if (!me) return;
  var shop = me.getAttribute('data-shop');
  var api = me.getAttribute('data-api') || me.src.replace(/widget\.js.*$/, 'chat.php');
  var color = me.getAttribute('data-color') || '#1e3a5f';
  var title = me.getAttribute('data-title') || 'চ্যাট করুন';
  var greet = me.getAttribute('data-greeting') || 'নমস্কার! 🙏 কী জানতে চান? দাম, অফার, দোকানের সময় — যা খুশি জিজ্ঞেস করুন।';
  var inlineSel = me.getAttribute('data-inline');
  var key = 'aiw_sid_' + shop, sid;
  try { sid = localStorage.getItem(key); } catch (e) {}
  if (!sid) {
    sid = '';
    var a = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(a);
    for (var i = 0; i < a.length; i++) sid += ('0' + a[i].toString(16)).slice(-2);
    try { localStorage.setItem(key, sid); } catch (e) {}
  }

  var host = document.createElement('div');
  var root = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host;
  var inline = inlineSel ? document.querySelector(inlineSel) : null;
  root.innerHTML =
    '<style>' +
    ':host{all:initial}*{box-sizing:border-box;font-family:"Hind Siliguri",system-ui,-apple-system,"Segoe UI",sans-serif}' +
    '.btn{position:fixed;right:18px;bottom:18px;width:58px;height:58px;border-radius:50%;border:0;background:' + color + ';color:#fff;font-size:26px;cursor:pointer;box-shadow:0 6px 20px rgba(0,0,0,.25);z-index:2147483000}' +
    '.box{display:flex;flex-direction:column;background:#fff;color:#1b1f24;overflow:hidden}' +
    '.float{position:fixed;right:18px;bottom:88px;width:min(360px,calc(100vw - 24px));height:min(540px,calc(100vh - 110px));border-radius:16px;box-shadow:0 12px 40px rgba(0,0,0,.25);z-index:2147483000;display:none}' +
    '.float.open{display:flex}.inl{width:100%;height:100%;min-height:420px;border-radius:14px;border:1px solid #dde2e8}' +
    '.top{background:' + color + ';color:#fff;padding:12px 14px;display:flex;align-items:center;gap:10px}' +
    '.top b{font-size:15px;flex:1}.top small{display:block;font-weight:400;opacity:.85;font-size:12px}.x{background:none;border:0;color:#fff;font-size:22px;cursor:pointer}' +
    '.log{flex:1;overflow-y:auto;padding:14px;background:#f2f4f7;display:flex;flex-direction:column;gap:8px}' +
    '.m{max-width:82%;padding:8px 11px;border-radius:12px;font-size:14.5px;line-height:1.45;white-space:pre-wrap;word-wrap:break-word}' +
    '.a{background:#fff;align-self:flex-start;border-bottom-left-radius:4px;box-shadow:0 1px 2px rgba(0,0,0,.08)}' +
    '.u{background:' + color + ';color:#fff;align-self:flex-end;border-bottom-right-radius:4px}' +
    '.dots{opacity:.6;font-style:italic}' +
    'form{display:flex;gap:8px;padding:10px;border-top:1px solid #e5e8ec;background:#fff}' +
    'input{flex:1;border:1px solid #d5dae1;border-radius:22px;padding:10px 14px;font-size:15px;outline:none;color:#1b1f24;background:#fff}' +
    'input:focus{border-color:' + color + '}' +
    'form button{border:0;background:' + color + ';color:#fff;border-radius:22px;padding:0 16px;font-size:15px;cursor:pointer}' +
    'form button:disabled{opacity:.5}' +
    '</style>' +
    (inline ? '' : '<button class="btn" aria-label="চ্যাট খুলুন">💬</button>') +
    '<div class="box ' + (inline ? 'inl' : 'float') + '">' +
    '<div class="top"><b></b>' + (inline ? '' : '<button class="x" aria-label="বন্ধ">×</button>') + '</div>' +
    '<div class="log" aria-live="polite"></div>' +
    '<form><input placeholder="এখানে লিখুন…" maxlength="800" aria-label="মেসেজ"><button>পাঠান</button></form></div>';
  root.querySelector('.top b').innerHTML = '';
  root.querySelector('.top b').appendChild(document.createTextNode(title));
  var sub = document.createElement('small');
  sub.textContent = 'সাধারণত সঙ্গে সঙ্গে উত্তর';
  root.querySelector('.top b').appendChild(sub);
  (inline || document.body).appendChild(host);
  if (inline) host.style.cssText = 'display:block;width:100%;height:100%';

  var box = root.querySelector('.box'), log = root.querySelector('.log'), form = root.querySelector('form');
  var input = root.querySelector('input'), send = root.querySelector('form button'), loaded = false;

  function add(text, who) {
    var d = document.createElement('div');
    d.className = 'm ' + who;
    d.textContent = text;
    log.appendChild(d);
    log.scrollTop = log.scrollHeight;
    return d;
  }
  function post(body) {
    return fetch(api, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json(); });
  }
  function load() {
    if (loaded) return;
    loaded = true;
    add(greet, 'a');
    post({ shop: shop, sid: sid, history: true }).then(function (j) {
      (j.messages || []).forEach(function (m) { add(m.text, m.role === 'user' ? 'u' : 'a'); });
    }).catch(function () {});
  }
  if (inline) load();
  else {
    root.querySelector('.btn').onclick = function () { box.classList.toggle('open'); load(); if (box.classList.contains('open')) input.focus(); };
    root.querySelector('.x').onclick = function () { box.classList.remove('open'); };
  }
  form.onsubmit = function (e) {
    e.preventDefault();
    var t = input.value.trim();
    if (!t) return;
    input.value = '';
    add(t, 'u');
    var wait = add('লিখছে…', 'a dots');
    send.disabled = true;
    post({ shop: shop, sid: sid, text: t }).then(function (j) {
      wait.className = 'm a';
      wait.textContent = j.reply || 'একটু পরে আবার চেষ্টা করুন 🙏';
    }).catch(function () {
      wait.className = 'm a';
      wait.textContent = 'নেটওয়ার্কে সমস্যা — আবার চেষ্টা করুন।';
    }).then(function () { send.disabled = false; input.focus(); log.scrollTop = log.scrollHeight; });
  };
})();

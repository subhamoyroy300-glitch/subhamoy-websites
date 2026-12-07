# Dokaner AI agent

One AI agent answers a shop's customers on **WhatsApp, Facebook Messenger, Instagram DM and
the shop's website**, using only the shop's own data (rates, offers, timings). It saves leads
and alerts the owner on WhatsApp (CallMeBot) or Telegram, with a daily summary.
One install serves many shops.

- Admin: `https://subhamoy.co.in/ai/admin.php`
- Sales page: `/ai-agent.html` · Flow diagram: `/ai-flow.html`
- Data (SQLite + log): `~/ai-agent-data/` (outside public_html)

## Setup (once)

1. Deploy (cPanel Git → Deploy HEAD). Then **open `/ai/admin.php` right away** and set the
   admin password. The first visitor sets it, so do not leave this step for later.
2. Settings → paste an **Anthropic API key** (console.anthropic.com → API keys). Choose the model:
   Opus 5.5 is the best; Haiku 5.5 costs much less for every message. Watch the cost table on
   the dashboard.
3. Shops → **"ডেমো দোকান বানান"**. This creates the `demo` shop that the sales page's live chat uses.
4. Settings → Telegram bot token (make a **new** bot with @BotFather, not the site's bot) if
   owners want Telegram alerts.
5. cPanel → Cron Jobs, daily at 21:00: the `curl …/cron.php?key=…` line shown in Settings.

If the host blocks outgoing calls (as it blocks api.telegram.org), deploy `server/ai-relay.gs`
as a Google Apps Script web app and put its URL and secret in Settings → Relay.

## Adding a shop

1. Shops → New shop. Fill in the shop information box: products and rates, offers, timings,
   address, delivery and payment. The AI quotes only from this box.
2. Owner alerts: the owner's WhatsApp number plus a CallMeBot key (the owner sends
   "I allow callmebot to send me messages" to CallMeBot's number once and gets a key), and/or
   a Telegram chat id (the owner messages your bot, then use the "খুঁজুন" link).
3. Press "AI টেস্ট করুন" and chat like a customer.

### WhatsApp (Cloud API)
developers.facebook.com → your app → WhatsApp. Add the shop's number and copy its **Phone number ID**
and a **permanent access token** (System user in Business Settings → assign the app → generate a token
with `whatsapp_business_messaging`). Put both in the shop.

### Facebook Page + Instagram
In the same app, add Messenger (and Instagram). Connect the shop's Page (and its linked Instagram
professional account). Generate a **Page access token** (`pages_messaging`, `instagram_manage_messages`).
Put the Page ID, the Instagram account ID and the token in the shop.

### Webhook (one for all shops)
In the app → Webhooks: Callback URL `https://subhamoy.co.in/ai/webhook.php` and the verify token
from Settings. Copy the **App secret** (App settings → Basic) into Settings. Subscribe to
`messages` for WhatsApp, Page (`messages`) and Instagram (`messages`).
The app must be **Live** (and pass App Review for Messenger/Instagram permissions) to answer
customers other than the app's testers.

### Website chat
Turn on "ওয়েবসাইট চ্যাট" in the shop and paste the code shown there into the shop's website.

## How it behaves
- It replies in the customer's language and script (Bengali, Banglish, Hindi, English), in short
  messages. It quotes prices and offers only from the shop information.
- Tools: `save_lead` (name, phone, interest) and `alert_owner` (order, booking, an unknown answer,
  bargaining). Both send the owner an alert.
- The owner can pause the AI for one customer and reply from admin → কথোপকথন.
  WhatsApp only allows free-form replies within 24 hours of the customer's last message.
- Website chat is rate-limited per visitor, per IP and per shop per day, to protect cost.
- If the AI fails, the customer gets a polite holding message and the owner gets an alert.

Phone calls are not handled yet (planned: phase 2).

# AI dokan agent: setup

The agent runs on subhamoy.co.in. A customer messages the shop on WhatsApp, Instagram or Facebook, and Meta sends it to
`https://subhamoy.co.in/agent/webhook.php`. Claude reads the shop info and replies. The agent saves leads and alerts the
owner on WhatsApp.

Files:
- `webhook.php` – the address Meta calls
- `admin.php` – your panel: shop info, test box, leads, chats
- `lib.php` – shared code
- On the server, outside public_html: `~/agent-data/config.php` holds the keys and shops, and `~/agent-data/agent.sqlite` holds the data

## 1. Deploy once

Merge the PR. Then in cPanel → Git Version Control → Deploy. This creates `public_html/agent/` and
`~/agent-data/config.php`. The config file is created only the first time, so later deploys never overwrite your keys.

## 2. Claude API key

console.anthropic.com → API keys → Create key. In cPanel File Manager, open `~/agent-data/config.php` and paste the key
into `anthropic_key`. Also set `admin_password` and `verify_token` (any random word).

Then open `https://subhamoy.co.in/agent/admin.php`, log in, add sample shop info and send a message in the **Test** box.
If the log says "cannot reach api.anthropic.com", the hosting is blocking it (like it blocked Telegram), and we need a
relay. Tell Claude.

## 3. Meta app + WhatsApp Cloud API (per shop)

1. Go to developers.facebook.com → My Apps → Create app → type **Business**.
2. Add the **WhatsApp** product. Under API setup, add the shop's phone number. That number must not be active in the
   normal WhatsApp app, or must use the WhatsApp Business app "coexistence" flow. Copy the **Phone number ID**.
3. Business settings → System users → create one → generate a token with `whatsapp_business_messaging` and
   `whatsapp_business_management`. This is the permanent `wa_token`.
4. App settings → Basic → copy the **App secret** into `meta_app_secret`.
5. WhatsApp → Configuration → Webhook:
   - Callback URL: `https://subhamoy.co.in/agent/webhook.php`
   - Verify token: the same word as in the config
   - Subscribe to the **messages** field
6. In config.php, fill the shop's `wa_phone_number_id`, `wa_token`, `name`, and the owner's number in `owner_wa`
   (with 91 in front).

## 4. Instagram / Facebook DM (optional)

1. In the same app, add **Messenger** (and **Instagram**). Connect the shop's Facebook page, plus the Instagram
   professional account linked to that page.
2. Generate a page access token with `pages_messaging` and `instagram_manage_messages`. This is `page_token`.
3. Set the webhook for Page and Instagram to the same URL and verify token, and subscribe to **messages**.
4. Fill in `page_id` and `ig_id` in config.php.
5. Before real customers can use it, the app needs **App Review** for `pages_messaging` and
   `instagram_manage_messages`, and **Business verification** for the business.

## 5. Owner alerts

WhatsApp lets a business number send free text only within 24 hours of the person's last message. So:
- The owner should send `hi` to the shop number from their own WhatsApp every day. Commands work from there:
  `today`, `leads`, `pause 98XXXXXXXX`, `resume 98XXXXXXXX`.
- Or create a **Utility template** in WhatsApp Manager, e.g. `lead_alert` with body `New customer: {{1}}`. Once Meta
  approves it, put its name in `owner_template`. Alerts then work any time (Meta charges a little per message).

## 6. Adding a new shop

Add another entry under `shops` in config.php. A Meta app can hold many numbers, so each shop needs its own phone
number ID and token. In admin.php, pick that shop, add its rates/offers, and test it.

## Costs (approximate)

- Meta: customer-started chats are free to answer within 24 hours. Template messages are charged per message.
- Claude: billed per token at console.anthropic.com. The shop info is cached, so repeat messages cost less. Set the
  model in `config.php` → `model` (default `claude-opus-5-5`).

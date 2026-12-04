<?php
/* AI shop agent settings.
   Deploy copies this file to ~/agent-data/config.php only if that file does not
   exist yet. Fill in the real values there (on the server), never in the repo. */
return [
    // Claude API key from console.anthropic.com → API keys
    'anthropic_key' => '',
    'model' => 'claude-opus-5-5',
    'effort' => 'low',            // low = fast short chat replies

    // Meta app (developers.facebook.com → your app → App settings → Basic → App secret)
    'meta_app_secret' => '',
    // any random word; type the same word in the Meta webhook settings
    'verify_token' => '',
    'graph_version' => 'v23.0',

    // password for agent/admin.php
    'admin_password' => '',

    // one entry per shop; the key (e.g. 'demo') is the shop's short id
    'shops' => [
        'demo' => [
            'name' => 'Ma Tara Bastralaya',
            // WhatsApp Cloud API: WhatsApp → API setup → Phone number ID, and a permanent token
            'wa_phone_number_id' => '',
            'wa_token' => '',
            // Facebook page + linked Instagram account (optional)
            'page_id' => '',
            'ig_id' => '',
            'page_token' => '',
            // owner's own WhatsApp number with 91, gets lead alerts and can send commands
            'owner_wa' => '91',
            // optional: name of an approved WhatsApp template with one {{1}} body variable,
            // used for alerts when the owner has not messaged the shop number in 24 hours
            'owner_template' => '',
            'owner_template_lang' => 'en',
        ],
    ],
];

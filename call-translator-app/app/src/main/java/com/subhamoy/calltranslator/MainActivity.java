package com.subhamoy.calltranslator;

import android.Manifest;
import android.app.Activity;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.speech.RecognitionListener;
import android.speech.RecognizerIntent;
import android.speech.SpeechRecognizer;
import android.speech.tts.TextToSpeech;
import android.speech.tts.UtteranceProgressListener;
import android.webkit.JavascriptInterface;
import android.webkit.WebSettings;
import android.webkit.WebView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.util.ArrayList;
import java.util.Locale;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class MainActivity extends Activity {

    private WebView web;
    private SpeechRecognizer sr;
    private TextToSpeech tts;
    private boolean ttsReady = false;
    private final Handler main = new Handler(Looper.getMainLooper());
    private final ExecutorService pool = Executors.newCachedThreadPool();

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        web = new WebView(this);
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        web.addJavascriptInterface(new Bridge(), "Android");
        web.loadUrl("file:///android_asset/index.html");
        setContentView(web);

        tts = new TextToSpeech(this, status -> ttsReady = (status == TextToSpeech.SUCCESS));
        tts.setOnUtteranceProgressListener(new UtteranceProgressListener() {
            @Override public void onStart(String id) {}
            @Override public void onDone(String id) { js("onSpeakDone()"); }
            @Override public void onError(String id) { js("onSpeakDone()"); }
        });

        if (checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[]{Manifest.permission.RECORD_AUDIO}, 1);
        }
    }

    private void js(String code) {
        main.post(() -> { if (web != null) web.evaluateJavascript(code, null); });
    }

    private static String q(String s) {
        return s == null ? "null" : JSONObject.quote(s);
    }

    class Bridge {
        @JavascriptInterface public void listen(String lang) { main.post(() -> startListen(lang)); }
        @JavascriptInterface public void stopListen() { main.post(MainActivity.this::killRecognizer); }
        @JavascriptInterface public void speak(String text, String lang) { main.post(() -> doSpeak(text, lang)); }
        @JavascriptInterface public void stopSpeak() { main.post(() -> { if (tts != null) tts.stop(); }); }
        @JavascriptInterface public void translate(int id, String text, String from, String to) {
            pool.execute(() -> doTranslate(id, text, from, to));
        }
    }

    private void killRecognizer() {
        if (sr != null) {
            try { sr.cancel(); sr.destroy(); } catch (Exception ignored) {}
            sr = null;
        }
    }

    private void startListen(String lang) {
        if (checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[]{Manifest.permission.RECORD_AUDIO}, 1);
            js("onSRError('perm')");
            return;
        }
        lastLang = lang;
        if (useDialog || !SpeechRecognizer.isRecognitionAvailable(this)) {
            openDialog(lang);
            return;
        }
        killRecognizer();
        sr = SpeechRecognizer.createSpeechRecognizer(this);
        Intent i = new Intent(RecognizerIntent.ACTION_RECOGNIZE_SPEECH);
        i.putExtra(RecognizerIntent.EXTRA_LANGUAGE_MODEL, RecognizerIntent.LANGUAGE_MODEL_FREE_FORM);
        i.putExtra(RecognizerIntent.EXTRA_LANGUAGE, lang);
        i.putExtra(RecognizerIntent.EXTRA_LANGUAGE_PREFERENCE, lang);
        i.putExtra(RecognizerIntent.EXTRA_PARTIAL_RESULTS, true);
        i.putExtra(RecognizerIntent.EXTRA_CALLING_PACKAGE, getPackageName());
        sr.setRecognitionListener(new RecognitionListener() {
            @Override public void onReadyForSpeech(Bundle b) { js("onSRReady()"); }
            @Override public void onBeginningOfSpeech() {}
            @Override public void onRmsChanged(float v) {}
            @Override public void onBufferReceived(byte[] b) {}
            @Override public void onEndOfSpeech() {}
            @Override public void onEvent(int t, Bundle b) {}
            @Override public void onError(int e) {
                // 5 client, 8 busy, 9 perms, 10 too many, 11 server disconnected, 12/13 language not supported/available
                if (e == 5 || e == 8 || e == 10 || e == 11 || e == 12 || e == 13) {
                    useDialog = true;
                    main.post(() -> { killRecognizer(); openDialog(lastLang); });
                } else {
                    js("onSRError('" + e + "')");
                }
            }
            @Override public void onPartialResults(Bundle b) {
                ArrayList<String> r = b.getStringArrayList(SpeechRecognizer.RESULTS_RECOGNITION);
                if (r != null && !r.isEmpty()) js("onSRPartial(" + q(r.get(0)) + ")");
            }
            @Override public void onResults(Bundle b) {
                ArrayList<String> r = b.getStringArrayList(SpeechRecognizer.RESULTS_RECOGNITION);
                js("onSRResult(" + q(r != null && !r.isEmpty() ? r.get(0) : "") + ")");
            }
        });
        sr.startListening(i);
    }

    private boolean useDialog = false;
    private String lastLang = "bn-IN";

    private void openDialog(String lang) {
        Intent i = new Intent(RecognizerIntent.ACTION_RECOGNIZE_SPEECH);
        i.putExtra(RecognizerIntent.EXTRA_LANGUAGE_MODEL, RecognizerIntent.LANGUAGE_MODEL_FREE_FORM);
        i.putExtra(RecognizerIntent.EXTRA_LANGUAGE, lang);
        i.putExtra(RecognizerIntent.EXTRA_LANGUAGE_PREFERENCE, lang);
        i.putExtra(RecognizerIntent.EXTRA_PROMPT, "বলুন…");
        try {
            startActivityForResult(i, 77);
        } catch (Exception ex) {
            js("onSRError('na')");
        }
    }

    @Override
    protected void onActivityResult(int req, int res, Intent data) {
        super.onActivityResult(req, res, data);
        if (req != 77) return;
        if (res == RESULT_OK && data != null) {
            ArrayList<String> r = data.getStringArrayListExtra(RecognizerIntent.EXTRA_RESULTS);
            js("onSRResult(" + q(r != null && !r.isEmpty() ? r.get(0) : "") + ")");
        } else {
            js("onSRError('7')");
        }
    }

    @Override
    public void onRequestPermissionsResult(int req, String[] perms, int[] grants) {
        super.onRequestPermissionsResult(req, perms, grants);
        boolean ok = grants.length > 0 && grants[0] == PackageManager.PERMISSION_GRANTED;
        js("onPerm(" + ok + ")");
    }

    private void doSpeak(String text, String lang) {
        if (!ttsReady || tts == null) { js("onSpeakDone()"); return; }
        int r = tts.setLanguage(Locale.forLanguageTag(lang));
        if (r == TextToSpeech.LANG_MISSING_DATA || r == TextToSpeech.LANG_NOT_SUPPORTED) {
            js("onTTSMissing(" + q(lang) + ")");
        }
        tts.speak(text, TextToSpeech.QUEUE_FLUSH, null, "u" + System.currentTimeMillis());
    }

    private static String get(String url) throws Exception {
        HttpURLConnection c = (HttpURLConnection) new URL(url).openConnection();
        c.setConnectTimeout(10000);
        c.setReadTimeout(10000);
        c.setRequestProperty("User-Agent", "Mozilla/5.0");
        try (BufferedReader br = new BufferedReader(new InputStreamReader(c.getInputStream(), "UTF-8"))) {
            StringBuilder sb = new StringBuilder();
            String line;
            while ((line = br.readLine()) != null) sb.append(line);
            return sb.toString();
        } finally {
            c.disconnect();
        }
    }

    private void doTranslate(int id, String text, String from, String to) {
        String enc;
        try { enc = URLEncoder.encode(text, "UTF-8"); } catch (Exception e) { enc = text; }
        try {
            String body = get("https://translate.googleapis.com/translate_a/single?client=gtx&dt=t&sl="
                    + from + "&tl=" + to + "&q=" + enc);
            JSONArray parts = new JSONArray(body).getJSONArray(0);
            StringBuilder out = new StringBuilder();
            for (int k = 0; k < parts.length(); k++) {
                JSONArray p = parts.optJSONArray(k);
                if (p != null) out.append(p.optString(0, ""));
            }
            js("onTr(" + id + "," + q(out.toString()) + ",null)");
            return;
        } catch (Exception ignored) {}
        try {
            String body = get("https://api.mymemory.translated.net/get?langpair=" + from + "%7C" + to + "&q=" + enc);
            String res = new JSONObject(body).getJSONObject("responseData").getString("translatedText");
            js("onTr(" + id + "," + q(res) + ",null)");
        } catch (Exception e) {
            js("onTr(" + id + ",null,'err')");
        }
    }

    @Override
    protected void onDestroy() {
        killRecognizer();
        if (tts != null) tts.shutdown();
        pool.shutdownNow();
        super.onDestroy();
    }
}

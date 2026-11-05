package ir.menucafe24.manage;

import android.Manifest;
import android.app.Activity;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.media.AudioAttributes;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.provider.Settings;
import android.view.Gravity;
import android.view.View;
import android.webkit.*;
import android.widget.*;

/** Management WebView with authenticated FCM token registration through the staff UI. */
public final class MainActivity extends Activity {
    private static final String ORIGIN = "https://menucafe24.ir";
    /** Existing channel id — changing sound requires a new channel id on Android 8+. */
    private static final String CHANNEL_ORDERS = "cafe24_orders_v2";
    private WebView web;
    private LinearLayout root;
    private TextView status;
    private PermissionRequest camera;
    private ValueCallback<Uri[]> files;

    private static boolean trusted(Uri uri) {
        return "https".equals(uri.getScheme()) && "menucafe24.ir".equals(uri.getHost())
            && (uri.getPort() == -1 || uri.getPort() == 443) && uri.getUserInfo() == null;
    }

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        refreshPushToken();
        ensureOrderChannel();
        root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setBackgroundColor(Color.rgb(250, 247, 241));
        root.setOnApplyWindowInsetsListener((view, insets) -> {
            view.setPadding(insets.getSystemWindowInsetLeft(), insets.getSystemWindowInsetTop(),
                insets.getSystemWindowInsetRight(), insets.getSystemWindowInsetBottom());
            return insets;
        });
        LinearLayout nav = new LinearLayout(this);
        nav.setGravity(Gravity.END);
        Button refresh = new Button(this);
        refresh.setText(R.string.refresh);
        refresh.setOnClickListener(v -> web.reload());
        nav.addView(refresh, new LinearLayout.LayoutParams(
            LinearLayout.LayoutParams.WRAP_CONTENT,
            48 * (int) getResources().getDisplayMetrics().density));
        root.addView(nav);
        status = new TextView(this);
        status.setText(R.string.offline);
        status.setPadding(16, 16, 16, 16);
        status.setVisibility(View.GONE);
        root.addView(status);
        web = new WebView(this);
        root.addView(web, new LinearLayout.LayoutParams(-1, 0, 1));
        setContentView(root);
        WebSettings settings = web.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setAllowFileAccess(false);
        settings.setAllowContentAccess(false);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        settings.setMediaPlaybackRequiresUserGesture(true);
        settings.setCacheMode(WebSettings.LOAD_NO_CACHE);
        CookieManager.getInstance().setAcceptCookie(true);
        CookieManager.getInstance().setAcceptThirdPartyCookies(web, false);
        web.setWebViewClient(new WebViewClient() {
            @Override public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                if (trusted(request.getUrl())) return false;
                if (request.isForMainFrame() && request.hasGesture()) external(request.getUrl());
                return true;
            }
            @Override public boolean shouldOverrideUrlLoading(WebView view, String url) {
                if (trusted(Uri.parse(url))) return false;
                external(Uri.parse(url));
                return true;
            }
            @Override public void onPageFinished(WebView view, String url) { CookieManager.getInstance().flush(); }
            @Override public void onPageStarted(WebView view, String url, android.graphics.Bitmap icon) { status.setVisibility(View.GONE); }
            @Override public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame()) status.setVisibility(View.VISIBLE);
            }
            @Override public void onReceivedSslError(WebView view, SslErrorHandler handler, android.net.http.SslError error) {
                handler.cancel();
                status.setVisibility(View.VISIBLE);
            }
        });
        web.setWebChromeClient(new WebChromeClient() {
            @Override public void onPermissionRequest(PermissionRequest request) {
                runOnUiThread(() -> {
                    if (!trusted(request.getOrigin()) || request.getResources().length != 1
                        || !PermissionRequest.RESOURCE_VIDEO_CAPTURE.equals(request.getResources()[0])) {
                        request.deny();
                        return;
                    }
                    if (camera != null) camera.deny();
                    camera = request;
                    if (checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) grantCamera();
                    else requestPermissions(new String[]{Manifest.permission.CAMERA}, 24);
                });
            }
            @Override public void onPermissionRequestCanceled(PermissionRequest request) {
                if (camera == request) camera = null;
            }
            @Override public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
                if (!trusted(Uri.parse(view.getUrl()))) return false;
                if (files != null) files.onReceiveValue(null);
                files = callback;
                Intent pick = new Intent(Intent.ACTION_OPEN_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("image/*");
                pick.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, params.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE);
                try { startActivityForResult(pick, 25); }
                catch (android.content.ActivityNotFoundException e) { files.onReceiveValue(null); files = null; }
                return true;
            }
        });
        web.setDownloadListener((url, agent, disposition, type, length) -> external(Uri.parse(url)));
        web.addJavascriptInterface(new Cafe24NativeBridge(), "Cafe24Native");
        if (state == null || web.restoreState(state) == null) {
            web.loadUrl(ORIGIN + getString(R.string.launch_path));
        }
    }

    /** Audible staff channel. Migrating sound settings needs a new channel id (v2). */
    private void ensureOrderChannel() {
        if (Build.VERSION.SDK_INT < 26) return;
        NotificationManager nm = getSystemService(NotificationManager.class);
        if (nm == null) return;
        NotificationChannel channel = new NotificationChannel(
            CHANNEL_ORDERS,
            getString(R.string.orders_channel),
            NotificationManager.IMPORTANCE_HIGH
        );
        channel.setDescription(getString(R.string.orders_channel_desc));
        channel.enableVibration(true);
        channel.setSound(
            Settings.System.DEFAULT_NOTIFICATION_URI,
            new AudioAttributes.Builder()
                .setUsage(AudioAttributes.USAGE_NOTIFICATION_EVENT)
                .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                .build()
        );
        nm.createNotificationChannel(channel);
    }

    private final class Cafe24NativeBridge {
        @JavascriptInterface public String getPushPlatform() {
            return "android-fcm";
        }
        @JavascriptInterface public boolean isNativeManageApp() { return true; }
        @JavascriptInterface public void setPushAccount(String account) {
            android.content.SharedPreferences prefs = getSharedPreferences("push", MODE_PRIVATE);
            if (account.equals(prefs.getString("account", ""))) return;
            prefs.edit().putString("account", account).remove("token").remove("registeredToken").remove("installationSecret").commit();
            runOnUiThread(() -> com.google.firebase.messaging.FirebaseMessaging.getInstance().deleteToken()
                .addOnSuccessListener(unused -> refreshPushToken()));
        }
        @JavascriptInterface public synchronized String getInstallationSecret() {
            android.content.SharedPreferences prefs = getSharedPreferences("push", MODE_PRIVATE);
            String secret = prefs.getString("installationSecret", "");
            if (secret.isEmpty()) {
                secret = java.util.UUID.randomUUID().toString().replace("-", "") + java.util.UUID.randomUUID().toString().replace("-", "");
                prefs.edit().putString("installationSecret", secret).commit();
            }
            return secret;
        }
        @JavascriptInterface public String getPreviousPushToken() {
            return getSharedPreferences("push", MODE_PRIVATE).getString("registeredToken", "");
        }
        @JavascriptInterface public void markPushTokenRegistered(String token) {
            if (token.equals(getPushToken())) getSharedPreferences("push", MODE_PRIVATE).edit().putString("registeredToken", token).apply();
        }
        @JavascriptInterface public String getPushToken() {
            return getSharedPreferences("push", MODE_PRIVATE).getString("token", "");
        }
        @JavascriptInterface public String getNotificationPermission() {
            NotificationManager nm = getSystemService(NotificationManager.class);
            if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) return getSharedPreferences("push", MODE_PRIVATE).getBoolean("asked", false) ? "denied" : "default";
            return nm != null && (Build.VERSION.SDK_INT < 24 || nm.areNotificationsEnabled()) ? "granted" : "denied";
        }

        @JavascriptInterface public String getNotificationChannelId() { return CHANNEL_ORDERS; }
        @JavascriptInterface public void requestNotificationPermission() {
            runOnUiThread(() -> {
                if (Build.VERSION.SDK_INT >= 33
                    && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
                    requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS}, 26);
                }
            });
        }
    }

    private void external(Uri uri) {
        if (!"https".equals(uri.getScheme())) return;
        try { startActivity(new Intent(Intent.ACTION_VIEW, uri)); }
        catch (android.content.ActivityNotFoundException e) {
            Toast.makeText(this, R.string.no_browser, Toast.LENGTH_LONG).show();
        }
    }

    private void grantCamera() {
        if (camera == null) return;
        if (trusted(Uri.parse(web.getUrl()))) camera.grant(new String[]{PermissionRequest.RESOURCE_VIDEO_CAPTURE});
        else camera.deny();
        camera = null;
    }

    @Override public void onRequestPermissionsResult(int code, String[] permissions, int[] results) {
        super.onRequestPermissionsResult(code, permissions, results);
        if (code == 26) getSharedPreferences("push", MODE_PRIVATE).edit().putBoolean("asked", true).apply();
        if (code == 24 && camera != null) {
            if (results.length > 0 && results[0] == PackageManager.PERMISSION_GRANTED) grantCamera();
            else { camera.deny(); camera = null; }
        }
    }

    @Override protected void onActivityResult(int request, int result, Intent data) {
        super.onActivityResult(request, result, data);
        if (request != 25 || files == null) return;
        Uri[] selected = null;
        if (result == RESULT_OK && data != null) {
            if (data.getClipData() != null) {
                selected = new Uri[data.getClipData().getItemCount()];
                for (int i = 0; i < selected.length; i++) selected[i] = data.getClipData().getItemAt(i).getUri();
            } else if (data.getData() != null) selected = new Uri[]{data.getData()};
        }
        files.onReceiveValue(selected);
        files = null;
    }

    @Override protected void onSaveInstanceState(Bundle state) {
        super.onSaveInstanceState(state);
        web.saveState(state);
    }

    @Override public void onBackPressed() {
        if (web.canGoBack()) web.goBack();
        else super.onBackPressed();
    }

    private void refreshPushToken() {
        String account = getSharedPreferences("push", MODE_PRIVATE).getString("account", "");
        com.google.firebase.messaging.FirebaseMessaging.getInstance().getToken().addOnSuccessListener(token -> {
            if (!account.equals(getSharedPreferences("push", MODE_PRIVATE).getString("account", ""))) return;
            getSharedPreferences("push", MODE_PRIVATE).edit().putString("token", token).apply();
            if (web != null && trusted(Uri.parse(web.getUrl() == null ? "" : web.getUrl())))
                web.evaluateJavascript("window.dispatchEvent(new Event('cafe24-native-push'))", null);
        });
    }

    @Override protected void onResume() {
        super.onResume();
        refreshPushToken();
    }

    @Override protected void onPause() {
        CookieManager.getInstance().flush();
        super.onPause();
    }

    @Override protected void onDestroy() {
        if (camera != null) camera.deny();
        if (files != null) files.onReceiveValue(null);
        root.removeView(web);
        web.destroy();
        super.onDestroy();
    }
}

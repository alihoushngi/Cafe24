package ir.menucafe24.manage;

import android.app.job.*;
import android.content.*;
import java.net.*;
import java.nio.charset.StandardCharsets;
import org.json.JSONObject;

/** Background token rotation uses a scoped installation credential, never WordPress passwords. */
public final class PushTokenSync extends JobService {
    private volatile boolean stopped;
    public static void schedule(Context context) {
        SharedPreferences prefs = context.getSharedPreferences("push", MODE_PRIVATE);
        if (prefs.getString("registeredToken", "").isEmpty()) return;
        JobScheduler jobs = context.getSystemService(JobScheduler.class);
        if (jobs != null) jobs.schedule(new JobInfo.Builder(2443, new ComponentName(context, PushTokenSync.class))
            .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).setPersisted(true)
            .setBackoffCriteria(30000, JobInfo.BACKOFF_POLICY_EXPONENTIAL).build());
    }
    @Override public boolean onStartJob(JobParameters parameters) {
        stopped = false;
        new Thread(() -> {
            boolean retry = sync(this);
            if (!stopped) jobFinished(parameters, retry);
        }, "Cafe24-token-sync").start();
        return true;
    }
    static synchronized boolean sync(Context context) {
        SharedPreferences prefs = context.getSharedPreferences("push", MODE_PRIVATE);
        String previous = prefs.getString("registeredToken", "");
        String token = prefs.getString("token", "");
        String secret = prefs.getString("installationSecret", "");
        if (previous.isEmpty() || token.isEmpty() || secret.isEmpty() || token.equals(previous)) return false;
        javax.net.ssl.HttpsURLConnection connection = null;
        try {
            byte[] body = new JSONObject().put("previous_token", previous).put("token", token)
                .put("installation_secret", secret).toString().getBytes(StandardCharsets.UTF_8);
            connection = (javax.net.ssl.HttpsURLConnection) new URL("https://menucafe24.ir/wp-json/cafe24/v1/push/native-token").openConnection();
            connection.setConnectTimeout(10000); connection.setReadTimeout(10000);
            connection.setInstanceFollowRedirects(false); connection.setRequestMethod("POST");
            connection.setRequestProperty("Content-Type", "application/json");
            connection.setFixedLengthStreamingMode(body.length); connection.setDoOutput(true);
            try (java.io.OutputStream stream = connection.getOutputStream()) { stream.write(body); }
            int code = connection.getResponseCode();
            if (code == 200 && previous.equals(prefs.getString("registeredToken", "")) && secret.equals(prefs.getString("installationSecret", "")))
                prefs.edit().putString("registeredToken", token).apply();
            return code >= 500 || code == 429;
        } catch (Exception network) { return true; }
        finally { if (connection != null) connection.disconnect(); }
    }
    @Override public boolean onStopJob(JobParameters parameters) { stopped = true; return true; }
}

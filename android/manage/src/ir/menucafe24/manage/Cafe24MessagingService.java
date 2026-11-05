package ir.menucafe24.manage;

import android.app.*;
import android.content.Intent;
import android.os.Build;
import android.provider.Settings;
import com.google.firebase.messaging.FirebaseMessagingService;
import com.google.firebase.messaging.RemoteMessage;

/** FCM displays background notification payloads; this handles foreground delivery. */
public final class Cafe24MessagingService extends FirebaseMessagingService {
    @Override public void onNewToken(String token) {
        getSharedPreferences("push", MODE_PRIVATE).edit().putString("token", token).apply();
        if (PushTokenSync.sync(this)) PushTokenSync.schedule(this);
    }
    @Override public void onMessageReceived(RemoteMessage message) {
        NotificationManager nm = getSystemService(NotificationManager.class);
        if (nm == null || (Build.VERSION.SDK_INT >= 24 && !nm.areNotificationsEnabled())) return;
        RemoteMessage.Notification note = message.getNotification();
        String title = note == null ? message.getData().get("title") : note.getTitle();
        String body = note == null ? message.getData().get("body") : note.getBody();
        String tag = message.getData().get("tag");
        Intent intent = new Intent(this, MainActivity.class).addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        PendingIntent tap = PendingIntent.getActivity(this, 0, intent, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
        Notification.Builder builder = Build.VERSION.SDK_INT >= 26 ? new Notification.Builder(this, "cafe24_orders_v2") : new Notification.Builder(this);
        builder.setSmallIcon(R.drawable.notification).setContentTitle(title == null ? "کافه ۲۴" : title)
            .setContentText(body).setContentIntent(tap).setAutoCancel(true).setVisibility(Notification.VISIBILITY_PRIVATE)
            .setPriority(Notification.PRIORITY_HIGH).setSound(Settings.System.DEFAULT_NOTIFICATION_URI);
        try { nm.notify(tag == null ? "cafe24" : tag, 24, builder.build()); }
        catch (SecurityException denied) { /* OS permission may change while receiving. */ }
    }
}

package com.premiercare.premier_dashboard

import android.content.ActivityNotFoundException
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import io.flutter.embedding.android.FlutterFragmentActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

/**
 * FlutterFragmentActivity rather than FlutterActivity: local_auth shows the system biometric
 * prompt through AndroidX BiometricPrompt, which needs a FragmentActivity to attach to. With
 * a plain FlutterActivity the unlock screen throws at the moment it is needed most.
 */
class MainActivity : FlutterFragmentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        // Keep the figures out of the Recents thumbnail. Android snapshots the screen as the
        // app goes to the background, and that snapshot is what anyone pressing the task
        // button sees — a month's revenue, on a handset that is often face up on a table
        // (FLU-09).
        //
        // setRecentsScreenshotEnabled, not FLAG_SECURE: FLAG_SECURE would also stop the owner
        // taking a screenshot of a figure to send to their accountant, which is something they
        // do. Android 13 is where the narrower control arrives; below it the thumbnail is left
        // as it was rather than paid for with the screenshot.
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            setRecentsScreenshotEnabled(false)
        }
    }

    /**
     * The key of a new second factor, to whichever app on this phone keeps such keys. No other
     * address is opened from here. See `lib/platform/authenticator_app.dart`.
     */
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)

        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "premier/authenticator")
            .setMethodCallHandler { call, result ->
                val key = (call.arguments as? String)?.let(Uri::parse)

                if (call.method != "open" || key?.scheme != "otpauth") {
                    result.notImplemented()
                } else {
                    try {
                        startActivity(Intent(Intent.ACTION_VIEW, key))
                        result.success(true)
                    } catch (_: ActivityNotFoundException) {
                        result.success(false)
                    }
                }
            }
    }
}

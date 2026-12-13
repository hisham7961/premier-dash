package com.premiercare.premier_dashboard

import io.flutter.embedding.android.FlutterFragmentActivity

/**
 * FlutterFragmentActivity rather than FlutterActivity: local_auth shows the system biometric
 * prompt through AndroidX BiometricPrompt, which needs a FragmentActivity to attach to. With
 * a plain FlutterActivity the unlock screen throws at the moment it is needed most.
 */
class MainActivity : FlutterFragmentActivity()

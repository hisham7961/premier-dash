/// Hands the key of a new second factor to an app on this phone that keeps such keys.
///
/// Written here and not taken from a package: this is the one address the app ever hands to another
/// one, and whatever opens addresses for it should be able to open nothing else.
library;

import 'package:flutter/services.dart';

abstract final class AuthenticatorApp {
  static const channel = MethodChannel('premier/authenticator');

  /// False where the phone has no app that takes it, and on a build that cannot ask.
  static Future<bool> open(String key) async {
    if (!key.startsWith('otpauth://')) return false;

    try {
      return await channel.invokeMethod<bool>('open', key) ?? false;
    } on PlatformException {
      return false;
    } on MissingPluginException {
      return false;
    }
  }
}

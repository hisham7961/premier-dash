/// Where the session token lives.
///
/// The Keychain on iOS and the EncryptedSharedPreferences on Android, never a plain
/// preferences file: a bearer token for a dashboard of company finances is the one secret
/// this app holds, and an unencrypted copy of it on a lost phone is the whole of the breach.
library;

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class SecureStore {
  SecureStore([FlutterSecureStorage? storage])
    : _storage =
          storage ??
          const FlutterSecureStorage(
            // The default Android options already wrap the key with RSA-OAEP and encrypt
            // with AES-GCM. On Apple platforms the item is pinned to this device, so a
            // restored backup on another handset does not carry the session with it.
            aOptions: AndroidOptions(),
            iOptions: IOSOptions(accessibility: KeychainAccessibility.first_unlock_this_device),
          );

  final FlutterSecureStorage _storage;

  static const _tokenKey = 'premier.api_token';
  static const _deviceKey = 'premier.device_id';
  static const _recoveryKey = 'premier.recovery';

  Future<String?> readToken() => _storage.read(key: _tokenKey);

  Future<void> writeToken(String token) => _storage.write(key: _tokenKey, value: token);

  Future<void> clearToken() => _storage.delete(key: _tokenKey);

  Future<String?> readDeviceId() => _storage.read(key: _deviceKey);

  Future<void> writeDeviceId(String id) => _storage.write(key: _deviceKey, value: id);

  /// What goes on in place of a recovery link once it is used up, for the few minutes it lasts. The
  /// phone may put this app away while its reader is in the authenticator app.
  Future<String?> readRecovery() => _storage.read(key: _recoveryKey);

  Future<void> writeRecovery(String kept) => _storage.write(key: _recoveryKey, value: kept);

  Future<void> clearRecovery() => _storage.delete(key: _recoveryKey);

  /// Signing out removes the token and the device identity together, so the next sign-in
  /// registers as a fresh device rather than inheriting the last person's.
  Future<void> clearAll() async {
    await _storage.delete(key: _tokenKey);
    await _storage.delete(key: _deviceKey);
  }
}

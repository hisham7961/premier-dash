# Release — iOS and Android

How to get the mobile app onto the owner's phones.

> **Nothing in this document has been executed.** No build has been produced, nothing has been
> signed, nothing has been uploaded and nothing has been submitted to a store. This container
> has no Android SDK and no macOS, so `flutter analyze` and `flutter test` are the only
> verification that exists. Every step below is a step for the owner or their developer to
> carry out on their own machines.

---

## 1. First decide how it is distributed

This is a private app for one company's leadership. The public stores are not the only route,
and for an app like this they are rarely the best one.

| Route | What it costs | What it means |
|---|---|---|
| **Apple Business Manager / custom app** | $99/yr, Apple Developer Program | Distributed privately to the owner's own organisation. No public listing, no review of the business model, no screenshots for strangers. **The right choice for iOS.** |
| **TestFlight** | Same | Up to 100 internal testers, builds expire after 90 days. Fine while the app is being finished, not a permanent home. |
| **App Store, public** | Same | A public listing for an app nobody outside the company can use. Apple frequently rejects internal business tools submitted publicly, and rightly. |
| **Play Console, internal app sharing or a closed track** | $25 once | Private distribution by email address. **The right choice for Android.** |
| **Direct APK** | Nothing | An APK the owner installs. No automatic updates, and "install from unknown sources" has to stay on. Workable, poor hygiene. |

The rest of this document assumes the private routes.

---

## 2. Before any build

- [ ] Set the bundle identifier and application id. Currently `com.premiercare.premier_dashboard`
      in `mobile/android/app/build.gradle.kts` and in the Xcode project. Change it once, before
      the first upload; afterwards it is permanent.
- [ ] Set `version:` in `mobile/pubspec.yaml`. The part before `+` is what people see; the part
      after is the build number, and the stores refuse a build number they have seen before.
- [ ] Produce an app icon. `mobile/assets/` holds a placeholder note, nothing else.
      1024×1024 with no transparency and no rounded corners — both platforms apply their own.
- [ ] Decide the server address. Either ship it with
      `--dart-define=PREMIER_API_BASE=https://…`, or leave it out and let the owner type it
      once on first launch. For two phones, typing it is fine.
- [ ] Confirm `flutter analyze` is clean and `flutter test` passes.

---

## 3. Android

```bash
cd mobile

# A signing key, once. Keep it forever: Play will not accept a build signed with another one.
keytool -genkey -v -keystore premier-release.jks \
  -keyalg RSA -keysize 2048 -validity 10000 -alias premier
```

`mobile/android/key.properties` — already in `.gitignore`, and it must stay there:

```properties
storeFile=../premier-release.jks
storePassword=…
keyAlias=premier
keyPassword=…
```

Then:

```bash
flutter build appbundle --release \
  --dart-define=PREMIER_FLAVOUR=production \
  --build-number=1
```

The bundle lands at `build/app/outputs/bundle/release/app-release.aab`. Upload it to an
**internal testing** track and add the owner's Google account.

Keep the keystore and `key.properties` in the owner's password manager, not on the build
machine and not in the repository. Losing the keystore means the app can never be updated
under the same identity.

---

## 4. iOS

Needs macOS with Xcode. There is no way around that.

```bash
cd mobile
flutter build ipa --release \
  --dart-define=PREMIER_FLAVOUR=production \
  --build-number=1
```

Then open `build/ios/archive/Runner.xcarchive` in Xcode and distribute it — to App Store
Connect for TestFlight, or as a custom app for Apple Business Manager.

Things Xcode will ask for that are not in this repository:

- An Apple Developer account and a team id.
- A distribution certificate and a provisioning profile for the bundle id.
- The **Face ID usage string**, which *is* set (`NSFaceIDUsageDescription` in
  `ios/Runner/Info.plist`). Without it the app terminates the moment it asks for a biometric,
  so do not remove it.
- An answer to the export-compliance question. `ITSAppUsesNonExemptEncryption` is set to
  `false` in the plist: the app uses HTTPS and the platform keychain, and nothing else.

---

## 5. Privacy declarations

Both stores ask what the app collects. The honest answers, which are also short:

| Question | Answer |
|---|---|
| Does it collect data? | No data is collected *by the app vendor*. The app reads the owner's own server. |
| Analytics? | None. There is no analytics SDK, no crash reporter and no third-party telemetry. |
| Advertising? | None. |
| Tracking across apps? | No. No IDFA, no ad identifier, nothing to request App Tracking Transparency for. |
| Data linked to the user? | The account's email and name, held on the owner's own server, used to sign in. |
| Data stored on the device? | A session token in the Keychain / Android's encrypted store, plus the chosen theme, language and server address. |
| Third-party sharing? | None. The app talks to exactly one host: the owner's server. |
| Encryption in transit? | HTTPS only. Cleartext is refused except for three development addresses. |

Android's Data Safety form wants a privacy policy URL even for an internal app. A single
page on the owner's own domain stating the table above is enough.

---

## 6. What to say in the listing

Keep it accurate and dull. It is an internal tool.

- **Name**: Premier Dashboard
- **Subtitle**: Private executive dashboard
- **Description**: "An internal management dashboard for Premier's companies. Access is
  limited to accounts created by the business. There is no public registration and no
  content for general users."
- **Category**: Business
- **Age rating**: 4+ / Everyone
- **Screenshots**: a reviewer will see a sign-in screen and get no further, so provide
  screenshots **and** a reviewer note explaining that the app requires credentials issued by
  the business. For a public submission, provide demo credentials against a demo-mode server
  — never against production.

---

## 7. Updating

1. Raise the build number. Always. Both stores refuse a repeat.
2. Raise the version name when the change is worth a person noticing.
3. Rebuild, upload, release to the internal track.
4. Tag the repository with the same version.

The app has no forced-update mechanism and no version check against the API. If a backend
change ever breaks an older build, the honest fix is a version check in the API rather than
a silent failure in the app — and that does not exist yet. Worth adding before the first
release that changes a response shape.

---

## 8. Checklist

- [ ] Bundle id and application id set, permanently
- [ ] Icon produced
- [ ] `version:` and build number raised
- [ ] `flutter analyze` clean, `flutter test` passing
- [ ] Release build produced on a machine with the right SDK
- [ ] Signed with a key that is backed up outside the build machine
- [ ] Privacy declarations filled in per §5
- [ ] Reviewer note explaining that credentials are issued by the business
- [ ] Installed on the owner's own phone and actually used against the real server before
      anyone calls it done

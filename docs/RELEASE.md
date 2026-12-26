# Release — iOS and Android

How to get the mobile app onto the owner's phones.

> **Almost nothing in this document has been executed.** Nothing has been signed, nothing has
> been uploaded and nothing has been submitted to a store, and no step below has been carried
> out against a store account.
>
> One thing has changed since this was written, and only one: **an unsigned Android release
> bundle is now produced and checked on every push.** CI builds
> `build/app/outputs/bundle/release/app-release.aab` - 60,506,401 bytes - and asserts that it
> contains no `META-INF/*.{RSA,DSA,EC}` signature block, so an unsigned artefact cannot be
> mistaken for a signed one. That is a compile check, not a release: it proves the project
> builds, not that it runs on a phone.
>
> iOS is untouched - no macOS, no Xcode, nothing ever compiled - and no build of either
> platform has run on a device or an emulator. Every step below is still a step for the owner
> or their developer to carry out on their own machines.
>
> What *is* in the repository is the wiring for it. Android release signing reads
> `mobile/android/key.properties`, which is git-ignored, and `key.properties.example` shows the
> four property names. With no `key.properties` the release variant is left **unsigned** — it
> is not signed with the debug key — and Gradle prints a warning saying so. An unsigned bundle
> is a build that announces the problem instead of one that looks releasable and can never be
> updated under the app's identity. Nobody here has run that build either way.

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

      It names the owner's business and it stays. Every other owner-specific identifier was
      replaced with a synthetic one for the public repository; this one was not, for two reasons.
      It is **public by construction** — a bundle identifier is visible in both stores to anybody
      who opens the listing — and it is **permanent**: changing it after an upload orphans every
      install and starts a new app. So it is a necessary identifier rather than an unnecessary one,
      and scrubbing it would cost the owner their app to hide something already on a store page.
- [ ] Set `version:` in `mobile/pubspec.yaml`. The part before `+` is what people see; the part
      after is the build number, and the stores refuse a build number they have seen before.
- [ ] Produce an app icon. `mobile/assets/` holds a placeholder note, nothing else.
      1024×1024 with no transparency and no rounded corners — both platforms apply their own.
- [ ] **Ship the server address.** `--dart-define=PREMIER_API_BASE=https://…` is now the only
      way a build learns where to talk. This bullet used to offer a choice — ship it or let the
      owner type it on first launch — and the second half was not true: `Env.apiBaseUrl` held the
      production host as a compile-time constant and `bootstrap()` attached it before the first-run
      picker could be reached, so every build talked to that host and the picker was dead code.
      The host has been taken out of the repository (the owner's privacy decision) and the define
      is what puts it back, which is what this document always said.

      A build that forgets the define does not fail at startup. It compiles with
      `https://app.example.com`, a domain IANA reserves for documentation, so it reaches nothing
      instead of reaching somebody's server — and the first request says so. The default is a valid
      URL rather than an empty string because `bootstrap()` throws on an invalid one and the whole
      Flutter suite goes through `bootstrap()`.

      ```
      flutter build appbundle --release \
        --dart-define=PREMIER_API_BASE=https://your-api-host \
        --dart-define=PREMIER_FLAVOUR=production
      ```
- [ ] Bring the server first. The app shows a center where the server it talks to has it and the person holds its
      permission, so an app that is newer than its server leaves the workforce center out.
- [ ] Confirm `flutter analyze` is clean and `flutter test` passes.

---

## 3. Android

```bash
cd mobile

# A signing key, once. Keep it forever: Play will not accept a build signed with another one.
keytool -genkey -v -keystore premier-release.jks \
  -keyalg RSA -keysize 2048 -validity 10000 -alias premier
```

`mobile/android/key.properties` — already in `.gitignore`, and it must stay there. Copy
`mobile/android/key.properties.example` and fill in the four values; `storeFile` is resolved
relative to `mobile/android/`, so `../premier-release.jks` is where the `keytool` command
above writes:

```properties
storeFile=../premier-release.jks
storePassword=…
keyAlias=premier
keyPassword=…
```

`mobile/android/app/build.gradle.kts` reads that file at configuration time and behaves in one
of two ways, which is worth knowing before the first build:

* **The file is there and names a `storeFile`** — a `release` signing config is created from it
  and the release build type uses it.
* **The file is absent, or names no `storeFile`** — no signing config is created, the release
  variant is left **unsigned**, and Gradle logs `premier: android/key.properties is absent, so
  the release variant is left UNSIGNED.` The build still succeeds. An unsigned `.aab` cannot be uploaded
  to Play, which is the intended outcome: the alternative, a release signed with the debug
  key, installs and runs and can never be updated under the app's own identity.

Then:

```bash
flutter build appbundle --release \
  --dart-define=PREMIER_FLAVOUR=production \
  --build-number=1
```

The bundle lands at `build/app/outputs/bundle/release/app-release.aab`. Before uploading it,
check that it is signed at all — the build does not fail when it is not:

```bash
# Expect the release key, not "CN=Android Debug", and not "jar is unsigned". This container has
# neither the JDK tooling nor the artifact, so the command has never been run here.
jarsigner -verify -verbose -certs build/app/outputs/bundle/release/app-release.aab | head
```

Then upload it to an **internal testing** track and add the owner's Google account.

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
- The **microphone usage string**, which *is* also set (`NSMicrophoneUsageDescription`, the
  next key in the same plist). The assistant records a spoken question, and without this key
  iOS terminates the app the first time it opens the microphone. Do not remove it, and if the
  assistant's recording behaviour changes, change this sentence with it — Apple reads it as the
  app's own account of why it listens.
- A **privacy manifest**, which is *not* in this repository: there is no
  `ios/Runner/PrivacyInfo.xcprivacy`. App Store Connect expects one, and the app's own
  dependencies — `shared_preferences`, `path_provider`, `file_selector`, `record` among them —
  are what decide which required-reason API categories it has to declare. Nobody has resolved
  that list here, and it cannot be resolved without Xcode. Work it out on the Mac before the
  first upload; §5 below covers the collection side of it, not the API categories.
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
| Microphone / audio? | **Yes, optionally.** The assistant records a spoken question while the reader is recording it, uploads it to the owner's server for transcription, and deletes it — on the handset and on the server both. No recording is stored. The microphone is not offered at all unless the operator has approved a model that may hear one. Declare *Audio → Voice or sound recordings* on Play's Data Safety form, collected and not stored, and give the same purpose on Apple's privacy questions. |
| Android permissions? | `INTERNET` and `USE_BIOMETRIC` are declared in `mobile/android/app/src/main/AndroidManifest.xml`. `RECORD_AUDIO` is **not** declared there but is contributed to the merged manifest by the `record` plugin (`record_android-2.3.0/android/src/main/AndroidManifest.xml`). Check the merged manifest on a machine with the SDK before the first upload; it has not been generated here. |
| Third-party sharing? | **Depends on one setting.** The app itself talks to exactly one host: the owner's server. With the AI assistant switched off — how the app ships — no figure, question or name goes anywhere else; where the operator uses research, the server asks public sites for public pages, and tells them nothing of who asked. With it on, the owner's server sends questions, the text of attached files and recordings through the owner's own gateway to the model provider the owner approved, unless that model runs on the owner's hardware, in which case nothing leaves. Declare it according to how the installation is actually configured, and say so in the listing rather than claiming "no sharing" generically. |
| Encryption in transit? | HTTPS only. Cleartext is refused except for three development addresses. |

Android's Data Safety form wants a privacy policy URL even for an internal app, and Apple asks
for one too. `docs/legal/privacy.en.md` and `docs/legal/privacy.ar.md` are the published text;
each installation serves them at `/legal/privacy`. Publish that page on the owner's domain and
use its URL. Check before submitting that the page's account of the assistant matches how the
installation is configured — the document describes both the off and the on state, and the
reviewer will read whichever one the listing claims.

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
- [ ] `mobile/android/key.properties` present on the build machine, from
      `key.properties.example`, and the keystore it names in place
- [ ] Release build produced on a machine with the right SDK
- [ ] Gradle printed no `key.properties is absent` warning, and the artifact verifies as
      signed with the release key — an unsigned build succeeds silently otherwise (§3)
- [ ] Signed with a key that is backed up outside the build machine
- [ ] `ios/Runner/Info.plist` carries both usage strings: `NSFaceIDUsageDescription` and
      `NSMicrophoneUsageDescription`, each still describing what the app actually does
- [ ] `ios/Runner/PrivacyInfo.xcprivacy` added — it is not in the repository (§4)
- [ ] Merged Android manifest checked for `RECORD_AUDIO` and the Play permissions
      declaration filled in accordingly (§5)
- [ ] Privacy declarations filled in per §5, including the microphone and the AI assistant
- [ ] Published privacy policy URL matches `docs/legal/privacy.*.md` and matches how the
      installation is configured
- [ ] Reviewer note explaining that credentials are issued by the business
- [ ] Installed on the owner's own phone and actually used against the real server before
      anyone calls it done

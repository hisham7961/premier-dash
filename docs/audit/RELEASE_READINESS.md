# Release readiness audit

Executive Review Board · release role · 2026-12-13 · branch
`claude/affectionate-cray-1vk336` at `2195111`.

---

## Verdict

**Not ready to submit, and that is the expected answer.** Nothing has been compiled for iOS or
Android, because this container has no macOS, no Xcode and no Android SDK. The brief is
explicit that claiming otherwise is forbidden, and this report does not.

**Nothing has been uploaded, signed, submitted or published anywhere.** No store account has
been touched.

What *is* ready: the decisions. `docs/RELEASE.md` — eight sections — works through
distribution route, pre-build steps, Android, iOS, privacy declarations, listing text, updating
and a checklist. The thinking is done; the artefacts are not.

---

## 1. The distribution decision — made, and worth reading

`docs/RELEASE.md` §1 reaches a conclusion most projects get wrong:

| Route | Cost | Verdict |
|---|---|---|
| Apple Business Manager / custom app | $99/yr | **The right choice for iOS.** Private to the owner's organisation; no public listing, no review of the business model, no screenshots for strangers. |
| TestFlight | same | Fine while the app is being finished. Builds expire after 90 days, so not a permanent home. |
| App Store, public | same | A public listing for an app nobody outside the company can use. Apple frequently rejects internal business tools submitted publicly, *and rightly*. |
| Play Console, internal sharing or a closed track | $25 once | **The right choice for Android.** Private distribution by email address. |
| Direct APK | nothing | "Workable, poor hygiene" — no automatic updates, and sideloading has to stay enabled. |

This matters because the brief forbids claiming store approval, and because a public store
submission would have been the wrong thing to prepare for. A private executive dashboard
belongs on a private distribution channel.

---

## 2. Privacy declarations — answered

`docs/RELEASE.md` §5 answers both stores' forms, and the answers are short because the app is
honest:

| Question | Answer |
|---|---|
| Does it collect data? | No data is collected by the app vendor. The app reads the owner's own server. |
| Analytics? | **None.** No analytics SDK, no crash reporter, no third-party telemetry. |
| Advertising / tracking across apps? | None. No IDFA, no ad identifier, nothing to request App Tracking Transparency for. |
| Data linked to the user? | Email and name, on the owner's own server, used to sign in. |
| Data on the device? | A session token in the Keychain / Android's encrypted store, plus theme, language and server address. |
| Third-party sharing? | None. The app talks to exactly one host. |
| Encryption in transit? | HTTPS only. Cleartext refused except for three development addresses. |

That "None" against analytics is the consequence of the brief's *"do not add unnecessary AI
services"* and *"do not introduce paid external services"*, and it makes the privacy forms
trivial. Worth noting as a benefit of the constraint rather than a cost of it.

---

## 3. REL-01 (P2, open) — the artefacts the listing needs do not exist

The listing *text* is written (`RELEASE.md` §6: name, subtitle, description, category, age
rating, and the reviewer note explaining that credentials are issued by the business). What
does not exist:

| Missing | Note |
|---|---|
| **An app icon** | `mobile/assets/` holds `README.txt` and nothing else. 1024×1024, no transparency, no rounded corners — both platforms apply their own. |
| **Store screenshots** | The golden harness produces 76 images, but they are 19 screens at one size with Material icons rendered as empty boxes (MOB-03). Not usable as store assets. |
| **A privacy policy URL** | Android's Data Safety form wants one even for an internal app. §5's table is the content; it needs a page on the owner's domain. |
| **A signing key** | Android upload key and iOS certificates. Both are the owner's to generate, and both are permanent decisions. |

The bundle identifier **is** set — `com.premiercare.premier_dashboard`, in
`mobile/android/app/build.gradle.kts` (both `namespace` and `applicationId`) and in the Xcode
project — and `RELEASE.md` warns that it must be changed before the first upload or never.
`version: 1.0.0+1` in `mobile/pubspec.yaml`.

---

## 4. REL-02 (P2, open) — push notifications cannot be received

The backend side is complete and tested: twelve alert types, ten detectors, per-user rules,
quiet hours, a daily cap, an FCM transport with its error handling pinned against recorded
responses (`QA_REPORT.md` §5).

The phone cannot receive any of it.

| Missing | Who |
|---|---|
| A Firebase project | **OWN-07** — the owner |
| An APNs key uploaded to the Firebase console | **OWN-07** — needs an Apple Developer account |
| The Firebase SDK in the Flutter app | **REL-02** — `mobile/pubspec.yaml` has no `firebase_*` dependency |
| An Android notification channel (`premier_alerts`) | **REL-02** |
| `google-services.json` / `GoogleService-Info.plist` | generated by the Firebase project |

The default `push_driver` is `null`, and
`with_no_transport_the_record_says_so_rather_than_claiming_a_send` asserts that a notification
with no transport is **recorded as not sent** rather than reported as delivered. That is the
right default: the in-app notification list works today, and nothing claims a push that did not
happen.

**No notification has ever reached a phone.** That is the single largest untested path in the
product.

---

## 5. What cannot be verified from this container

| | Why |
|---|---|
| iOS compilation | No macOS, no Xcode. **Nothing has been compiled for iOS.** |
| Android compilation | No Android SDK. **Nothing has been compiled for Android.** |
| Behaviour on a device | No device, no simulator |
| Biometric unlock | `lock_screen.dart` uses `LocalAuthentication`; never run against real platform biometrics |
| The native share sheet | Implemented at `ee0b99f`, covered by a widget test, never run on a device |
| Push end to end | §4 |
| App size, cold-start time, battery | Need a build |
| Store review outcome | Nothing submitted |

The golden tests render widgets in a test binding. That is a real check of layout, text,
direction and theme, and it is not a check that the app runs on a phone.

---

## 6. The order of work, when the owner is ready

**OWN-08** is the gate for everything in this file.

1. Generate the app icon and place it in `mobile/assets/`.
2. On a Mac with Xcode: `flutter build ios`. Expect the first build to find things — it always
   does, and nothing here has ever compiled for iOS.
3. With an Android SDK: `flutter build appbundle`. Generate the upload key first; it is
   permanent.
4. **OWN-07** — create the Firebase project, upload an APNs key, download the config files.
5. **REL-02** — add the Firebase SDK and the `premier_alerts` channel, then send one real
   notification to one real phone. That closes the largest untested path.
6. Publish the privacy policy page on the owner's domain.
7. Take store screenshots from a real build, not from the golden harness.
8. Apple Business Manager for iOS; Play Console internal sharing for Android. Not the public
   stores.

Steps 2 and 5 are the two that will take longer than they look.

---

## 7. What this report does not claim

- **No build exists.** Not debug, not release, not for either platform.
- **No store approval, submission or publication.** No store account has been contacted.
- **No device testing of any kind.**
- The checks that *did* pass — `flutter analyze` clean, 103 tests passing, 76 goldens,
  `dart format` clean — are listed in `MOBILE_UI_UX_AUDIT.md` with the commands that produced
  them, and none of them is a substitute for a build.

# Mobile app UI/UX audit

Executive Review Board · mobile-designer and flutter-engineer roles · 2026-12-13 · branch
`claude/affectionate-cray-1vk336` at `831c8e7`.

Flutter 3.50.3 · Dart 3.14.3 · `material_ui` / `cupertino_ui` · plain `ChangeNotifier` state ·
Arabic RTL default, English LTR.

---

## Method

The same method as the web audit, and for the same reason: **a financial app is read, not
queried**, and the defects that matter most are the ones where the data is right and the
reader is misled.

`mobile/test/screen_shots.dart` renders each screen as a golden and writes it to
`mobile/test/shots/` (gitignored; reproducible):

```
cd mobile && flutter test --update-goldens test/screen_shots.dart
```

**76 images: 19 screens × 4 corners** (ar-light, ar-dark, en-light, en-dark). It reads the same
`tools/screens/fixtures/*.json` the web harness reads, so the two surfaces are photographed
showing the same records — which is how a disagreement between them becomes visible.

Screens photographed: dashboard · sales · finance · inventory · orders · order · customers ·
customer · purchases · purchase · suppliers · invoices · invoice · products · product ·
notifications · exports · settings · login.

The matrix grew from 38 to 76 in this cycle (`3768717`), because two corners were not enough:
UI-02 and the `+8.64 %` spacing defect were both visible only in specific corners.

---

## 1. The 17 defects the pictures showed

Two bundles, in two passes.

### MOB-01 (P1, fixed · `07d4373`) — eleven defects, from photographing the phone at all

The first pass. Before this commit the Flutter screens had never been rendered and looked at;
they had been written, analysed and unit-tested. Eleven defects came out of one afternoon of
looking, and the commit message for that work is "Photograph the phone, and fix what the
pictures showed" — which is the honest description.

### MOB-02 (P1, fixed · `bcc9c5c`) — six more, from reading the detail screens as an owner

The second pass asked a different question: not "does this render" but "if I were the owner
reading this record, what would I conclude?" Six defects, of which the ones worth naming:

### UI-02 (P1, fixed · `3768717`) — Arabic counted nouns had two forms where Arabic needs four

The phone read **"7 نتيجة"** where Arabic requires **"7 نتائج"**, and **"2 بنود"** where it
requires **"بندان"**.

Arabic counts in six CLDR categories; the four that matter here are singular, **dual**, **few**
(3–10) and many. The string table had singular and other — the English shape, applied to
Arabic.

In a product whose default language is Arabic and whose entire audience is its Arabic-speaking
owner, grammar that is wrong in **every list and every detail card** does not read as a small
bug. It reads as a translation of an English product, which is exactly what the brief says
this must not feel like.

Fixed with `Strings.plural(key, count, [args])` in `mobile/lib/l10n/strings.dart`:

```dart
if (count == 1) return variant('One') ?? call(key, arguments);
if (isArabic && count == 2) return variant('Two') ?? call(key, arguments);
final within = count % 100;
if (isArabic && within >= 3 && within <= 10) {
  return variant('Few') ?? call(key, arguments);
}
return call(key, arguments);
```

New Arabic dual and few forms for list counts, order counts, line counts and overdue days —
and the base forms corrected to the **accusative** where the count governs the noun
(`'{n} بنداً'`, not `'{n} بند'`). Final parity: 391 English keys, 399 Arabic — the eight extra
being exactly the dual and few forms.

A bug in the first version of this is worth recording: the helper fell back to
`call(key)` **without arguments**, so `list.countFew` rendered as the literal `'{n} نتائج'`.
Found by looking at the picture again after the fix, not by the test.

Regression guards: a `Strings.plural` group in `mobile/test/widget_test.dart`, and
`_parityTests()` in `mobile/test/kpi_labels_test.dart`, which reads `strings.dart` as a file
and regex-extracts both tables so a missing Arabic key fails the suite.

### `+8.64 %` — a space that should not be there

`ChangeBadge` in `mobile/lib/ui/widgets/primitives.dart` put a `SizedBox(width: 3)` between the
number and the `%`. Trivial, and wrong in a product where every delta badge on every screen
showed it. Removed.

### `2 بنود` on a detail card

The same plural defect as UI-02, in the line-count card titles on the order, invoice and
purchase-order detail screens. Now `strings.plural('orders.lines', items.length)`.

### An invoice's overdue chip

`invoice.daysOverdue` is nullable and the plural helper takes an `int`. The analyzer caught it
(`argument type 'int?' can't be assigned to 'int'`) inside an already-guarded
`if ((invoice.daysOverdue ?? 0) > 0)` branch — so the fix was a `!`, and the analyzer earned
its place.

---

## 2. The checks that pass

| Check | Result |
|---|---|
| `flutter analyze` | **No issues found!** |
| `flutter test` | **103 passed, 1 skipped** |
| `dart format --output=none --set-exit-if-changed .` | 47 files, 0 changed |
| `flutter test --update-goldens test/screen_shots.dart` | 76 passed |
| String-table parity | en 391 / ar 399, the 8 extra being Arabic dual and few |
| `grep -rn "print(" mobile/lib` | 0 |

The skipped test is a platform-channel test that needs a device.

---

## 3. One real constraint of the toolkit

`package:material_ui/material_ui.dart` exports its **own** `TextDirection`, which is
incompatible with `package:flutter/widgets.dart`'s. A helper that returns a `TextDirection`
therefore has to live in a file that imports `material_ui`, or the analyzer refuses the
assignment.

That is not a defect, but it shapes the code: direction helpers are not where a Flutter
developer would expect them. It is recorded here because the next person to touch the
localisation code will otherwise rediscover it the hard way.

---

## 4. MOB-03 (P3, fixed · `240bef2`) — the harness drew Material icons as empty boxes

The golden harness renders Material icons as empty boxes, because no icon font is loaded into
the test binding. Every icon in all 76 images is a box.

This is a **harness** limitation, not an app defect — the icons render on a device, and
`MaterialApp` loads the font there. It is open rather than closed because it makes one class of
defect invisible to this method: a wrong icon, or an icon in the wrong place, cannot be seen in
these pictures.

Closing it means loading the icon font into the test binding. Worth doing before the next
visual pass.

---

## 5. Arabic and English, light and dark

Arabic is the default. RTL is the default direction, not a mode.

| Checked | How |
|---|---|
| Every string in both languages | `kpi_labels_test.dart` parity test, reading the table as a file |
| Plurals | `Strings.plural`, with the Arabic dual and few forms |
| Numerals | `Formats.count()` and `MoneyText`, tabular, with the currency code always printed |
| Mirrored layout | all 19 screens photographed in Arabic; the bottom nav, chips, progress bars and chart axes mirror |
| Dark mode | all 19 screens in both languages |
| Native feel | `cupertino_ui` on iOS, `material_ui` on Android, from one widget set |

---

## 6. What has not been verified, and cannot be from here

| | Why |
|---|---|
| **iOS build** | This container has no macOS and no Xcode. Nothing has been compiled for iOS. The brief is explicit that claiming otherwise is forbidden, and this report does not. |
| **Android build** | ~~No Android SDK in this container.~~ **Corrected 2026-12-15:** an unsigned `app-release.aab` of 60,506,401 bytes builds in CI (run 49497175638, and again on `724ba79`), asserted to carry no `META-INF/*.{RSA,DSA,EC}` signature block. Signing is the owner's step. |
| Behaviour on a real device | No device. No emulator either: this container exposes no `/dev/kvm` and no CPU with `vmx` or `svm`, so no Android system image can be virtualised. |
| Push notifications end to end | No Firebase project, no APNs key (**OWN-07**), and the Flutter app has no Firebase SDK yet (**REL-02**) |
| Native share sheet | Implemented (`ee0b99f`); exercised only through a widget test, never on a device |
| Biometric unlock | `lock_screen.dart` exists; not verified against real platform biometrics |
| Store readiness | See `RELEASE_READINESS.md`. No listing, no screenshots, no privacy policy. |

The golden tests render widgets in a test binding. That is a genuine check of layout, text,
direction and theme — and it is not a check that the app runs on a phone. **OWN-08** is the
precondition for the rest.

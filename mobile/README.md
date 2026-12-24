# Premier Dashboard — mobile

The owner's phone app. Flutter, one codebase, iOS and Android.

It is a reader. Nothing in it writes to Odoo, nothing in it writes to the business, and the
only thing it stores is the session token. Every figure it shows comes from the backend's
analytics endpoints, already converted, already scoped to the companies the signed-in person
may see, and already labelled with how fresh it is.

## What it will not do

- Show a missing figure as zero. A metric the backend could not compute arrives as
  `value: null` with a state saying why, and the tile prints that reason.
- Present demo fixtures as the business. Demo mode raises a banner that cannot be dismissed.
- Put money through a `double`. Amounts are decimal strings end to end; see `lib/core/money.dart`.
- Talk to Odoo. There is no Odoo client in this app and no API key ever reaches it.
- Register anyone. Accounts exist because the owner created them.

## Running it

```bash
flutter pub get
flutter run --dart-define=PREMIER_API_BASE=https://your-server/api/v1
```

`PREMIER_API_BASE` is optional. Without it the app asks for the server address on first
launch and keeps it on the device. An `http://` address is accepted only for `localhost`,
`127.0.0.1` and `10.0.2.2` — the Android emulator's name for the host machine — so a
development build can reach a local `php artisan serve`. Everything else must be `https`.

## Tests

```bash
flutter test
```

They cover the decimal arithmetic, the metric envelope and the freshness flags, which is
where a defect would show the owner a number that is not true. `test/compile_test.dart`
imports the widget tree so `flutter test` compiles every screen, not only the libraries the
unit tests happen to touch.

## Which pages a reader has

The server names every page that is theirs with `/auth/me`, and no screen keeps a list of permissions
for one: a menu, a search, a widget or a link asks `auth.opensPage(id)`, and `lib/models/reader_pages.dart`
says at which address each page is. A permission is asked for an act on a page, never for the page.

- `OwnPage` draws a page while it is its reader's, and says what is missing once it is not.
- `closedPart(page, part)` is asked before a section is loaded, and `ClosedSection` stands in its place.
- Every answer carries the rights it was given under. Under other rights than this app holds, `ApiClient`
  drops a figure, has `/auth/me` read again and asks once more. What was written is never sent twice.
- The rights are read again when the session comes back, when the app is looked at after five minutes and
  when other companies are chosen.
- A server of the release before names no pages. `askedBefore` holds what this app asked for then.

`docs/API_CONTRACT.md` says what the server answers.

## Layout

```
lib/
  core/        money, formats, the API client, the secure store, build-time config
  models/      the metric envelope, freshness, the record shapes
  data/        one repository per area of the API
  state/       auth, filters, settings — three ChangeNotifiers, no state package
  l10n/        Arabic and English, Arabic first
  theme/       light and dark, matching the web dashboard's tokens
  ui/          widgets, then screens
```

## Platform notes

- **Android** — `MainActivity` extends `FlutterFragmentActivity` because `local_auth` needs a
  `FragmentActivity` for the system biometric prompt. Backup and device-to-device transfer
  are switched off: a restored copy of this app's storage elsewhere would be a restored
  session elsewhere. Cleartext HTTP is refused except for the three development addresses.
- **iOS** — `NSFaceIDUsageDescription` is set; without it the biometric prompt terminates the
  app. App Transport Security is left at its default, so only HTTPS is allowed.
- **Builds** — the Android and iOS binaries have not been built here: this container has
  neither the Android SDK nor macOS. `flutter analyze` is clean and `flutter test` passes.

## Reports

The Reports screen runs the same six reports the web dashboard runs, in CSV, XLSX and PDF,
over the period the filter sheet is showing. The phone does not render a report itself: the
figures in an exported PDF have to be the figures on the dashboard, and the only way to be
sure of that is for one engine to produce both.

- The file is **streamed to disk**, never held in memory — `ApiClient.openDownload` hands
  back `Stream<List<int>>` and `Downloads.fetch` writes it to a sink a chunk at a time. An
  export of a year of invoices is tens of megabytes, and a phone is free to be killed for
  holding one whole.
- A download link **expires**, and an expired row says so instead of failing when tapped.
  The server keeps the record of a run after the file is gone, so the history stays honest.
- The bearer token travels in a header and never in a URL, and the app rebuilds the download
  request against the server it was configured with rather than following the absolute URL
  the response carries.
- Finished files live under `exports/` in the app's documents directory and are **deleted on
  sign-out**: a download is a snapshot of figures someone was entitled to at the time.
- The handset's own share sheet takes it from there (`share_plus`), anchored for iPadOS.

## Push notifications

The backend takes a device registration at `POST /auth/devices` with a push token, and
`AuthRepository.registerDevice` sends it. No messaging SDK is wired in: adding Firebase
would mean committing a `google-services.json` and an APNs key, which are the owner's to
generate. Until then the app simply never calls that endpoint, and alerts are read in the
app rather than pushed to it.

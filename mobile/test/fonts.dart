/// Real fonts for a widget test, so what it measures is what a reader would see.
///
/// `flutter test` ships no fonts: every glyph draws as a filled box of a fixed width, which
/// is both unreadable in a picture and *wider* than real text, so a layout that fits on a
/// phone reports an overflow that does not exist. Both the picture harness and the layout
/// tests load DejaVu — it covers Latin and Arabic, which is the whole of what this app
/// renders — and the icon font the SDK ships, and then say so on the theme.
library;

import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/services.dart' show FontLoader;
import 'package:material_ui/material_ui.dart';

/// Where the Flutter SDK keeps the icon font it ships with every real build.
///
/// `flutter test` does not load it, so without this every `Icon` in every picture drew as an
/// empty box — the filter button, the refresh, the bookmark, the icon in every empty state.
/// Judging an interface on pictures where a tenth of the glyphs are missing is how a review
/// concludes a screen is fine when a reader cannot tell what a button does (MOB-03).
String? materialIcons() {
  final root = flutterRoot();
  if (root == null) return null;
  final font = File('$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf');
  return font.existsSync() ? font.path : null;
}

/// The Flutter SDK root, found three ways because no one of them is reliable here.
String? flutterRoot() {
  for (final root in [
    Platform.environment['FLUTTER_ROOT'],
    flutterRootFromPath(),
    flutterRootFromDart(),
  ]) {
    if (root == null || root.isEmpty) continue;
    if (Directory('$root/packages/flutter').existsSync()) return root;
  }
  return null;
}

/// The SDK root worked out from the Dart binary running this test.
///
/// `flutter test` runs `$FLUTTER_ROOT/bin/cache/dart-sdk/bin/dart` and does not always pass
/// FLUTTER_ROOT down. When the SDK is not on PATH either — it is invoked by absolute path
/// here — the other two come back empty and every icon silently draws as a box. That is the
/// quiet failure MOB-03 was: a review that read the pictures and could not tell a filter
/// button from a refresh.
String? flutterRootFromDart() {
  const marker = '/bin/cache/dart-sdk/bin/';
  final dart = Platform.resolvedExecutable;
  final at = dart.indexOf(marker);
  return at < 0 ? null : dart.substring(0, at);
}

/// The SDK root worked out from `flutter` on PATH, for a machine that does not set
/// FLUTTER_ROOT.
String? flutterRootFromPath() {
  for (final directory in (Platform.environment['PATH'] ?? '').split(':')) {
    if (File('$directory/flutter').existsSync() && directory.endsWith('/bin')) {
      return directory.substring(0, directory.length - 4);
    }
  }
  return null;
}

Future<void> loadTestFonts() async {
  // DejaVu covers Latin and Arabic, which is the whole of what this app renders. Without a
  // real font the test runner draws every glyph as a filled box and the pictures are useless.
  final icons = materialIcons();
  final faces = {
    'DejaVu': ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'],
    'DejaVuMono': ['/usr/share/fonts/truetype/dejavu/DejaVuSansMono.ttf'],
    if (icons != null) 'MaterialIcons': [icons],
  };

  for (final face in faces.entries) {
    await _load(face.key, face.value);
  }

  if (icons == null) {
    // Said out loud rather than discovered later in a picture.
    // ignore: avoid_print
    print('WARNING: MaterialIcons-Regular.otf was not found; icons will photograph as boxes.');
  }
}

/// The letters an Android handset is drawn with, for whoever measures what a reader would see there.
/// Apart from [loadTestFonts], whose letters every layout test was written against.
Future<void> loadHandsetFont() async {
  final folder = '${flutterRoot()}/bin/cache/artifacts/material_fonts';

  await _load(handsetFont, [
    for (final weight in ['Regular', 'Medium', 'Bold'])
      if (File('$folder/Roboto-$weight.ttf').existsSync()) '$folder/Roboto-$weight.ttf',
  ]);
}

Future<void> _load(String family, Iterable<String> files) async {
  final loader = FontLoader(family);
  for (final path in files) {
    loader.addFont(
      File(path).readAsBytes().then((bytes) => ByteData.view(Uint8List.fromList(bytes).buffer)),
    );
  }
  await loader.load();
}

/// The test runner ships no fonts, so anything left on the default family draws as empty
/// boxes. `textTheme.apply` reaches the body text but not the styles the theme spells out
/// itself — the app bar title, the button label, the navigation bar label — so those are
/// re-stated here. On a real device all of them inherit the platform font and none of this
/// applies; it is the photograph that needs the help, not the app.
///
/// In another [font], what that one has no letters for is drawn in [testFont].
ThemeData withTestFont(ThemeData base, {String font = testFont}) {
  final others = font == testFont ? null : const [testFont];
  TextStyle? named(TextStyle? style) =>
      style?.copyWith(fontFamily: font, fontFamilyFallback: others);

  return base.copyWith(
    textTheme: base.textTheme.apply(fontFamily: font, fontFamilyFallback: others),
    primaryTextTheme: base.primaryTextTheme.apply(fontFamily: font, fontFamilyFallback: others),
    appBarTheme: base.appBarTheme.copyWith(
      titleTextStyle: named(base.appBarTheme.titleTextStyle),
      toolbarTextStyle: named(base.appBarTheme.toolbarTextStyle),
    ),
    navigationBarTheme: base.navigationBarTheme.copyWith(
      labelTextStyle: WidgetStatePropertyAll(
        named(base.navigationBarTheme.labelTextStyle?.resolve({})),
      ),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: (base.filledButtonTheme.style ?? const ButtonStyle()).copyWith(
        textStyle: WidgetStatePropertyAll(
          named(base.filledButtonTheme.style?.textStyle?.resolve({})),
        ),
      ),
    ),
  );
}

const testFont = 'DejaVu';

/// What an Android handset draws Latin letters and figures with. The SDK keeps it beside the icons.
const handsetFont = 'Roboto';

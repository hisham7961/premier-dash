/// A compile guard.
///
/// `flutter test` only builds the libraries a test imports, so without this the screens
/// would be checked by the analyser but never actually compiled by the front end. Importing
/// the root pulls the whole widget tree in, which is enough to catch a type error the
/// analyser lets through.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/app.dart';
import 'package:premier_dashboard/ui/screens/record_detail_screens.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';

void main() {
  test('every screen compiles and the root widget can be constructed', () {
    const app = PremierApp();
    expect(app, isA<PremierApp>());
    expect(RecordKind.values, hasLength(5));
    expect(ShellScreen, isNotNull);
  });
}

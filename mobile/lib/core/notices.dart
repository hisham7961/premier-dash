import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';

/// Puts the pictures of the office, the two typefaces and the icons among the licences of the app. Flutter writes down by
/// itself what others wrote of its code; where our own files come from only we know, and that has to go with
/// every copy.
void registerNotices() {
  LicenseRegistry.addLicense(() async* {
    yield LicenseEntryWithLineBreaks(const [
      'Premier Virtual Office',
    ], await rootBundle.loadString('assets/office/NOTICES.md'));
    yield LicenseEntryWithLineBreaks(const [
      'Alexandria',
    ], await rootBundle.loadString('assets/fonts/OFL.txt'));
    yield LicenseEntryWithLineBreaks(const [
      'Geist',
    ], await rootBundle.loadString('assets/fonts/GEIST-OFL.txt'));
    yield LicenseEntryWithLineBreaks(const [
      'Lucide',
    ], await rootBundle.loadString('assets/fonts/LUCIDE.txt'));
  });
}

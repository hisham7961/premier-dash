import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';

/// Puts the pictures of the office among the licences of the app. Flutter writes down by itself what others
/// wrote of its code; where our pictures come from only we know, and that has to go with every copy.
void registerNotices() {
  LicenseRegistry.addLicense(() async* {
    yield LicenseEntryWithLineBreaks(const [
      'Premier Virtual Office',
    ], await rootBundle.loadString('assets/office/NOTICES.md'));
  });
}

import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';

import 'app.dart';
import 'core/notices.dart';
import 'ui/kit/signs.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  Signs.trim();

  // Portrait only: every screen here is a column of figures, and a landscape phone gives
  // that nothing it does not already have.
  SystemChrome.setPreferredOrientations([
    DeviceOrientation.portraitUp,
    DeviceOrientation.portraitDown,
  ]);

  registerNotices();
  runApp(const PremierApp());
}

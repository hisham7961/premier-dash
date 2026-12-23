/// Why somebody cannot take what is on show in a file, in the server's words.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/papers.dart' show wordsIn;
import 'primitives.dart';

class FileNeeds extends StatelessWidget {
  const FileNeeds(this.needs, {super.key});

  /// `{en, ar}` as the server sends it. Nothing is drawn without it: the file is theirs to take.
  final Object? needs;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return switch (wordsIn(strings, needs)) {
      null => const SizedBox.shrink(),
      final why => ProseText(
        strings('app.noFile', {'why': why}),
        style: Theme.of(context).textTheme.bodySmall,
      ),
    };
  }
}

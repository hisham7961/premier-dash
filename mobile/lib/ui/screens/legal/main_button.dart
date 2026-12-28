/// The one button of a page, over its list.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../kit/signs.dart';

/// Does what the page is for. What that takes comes with the page's own answer, so until the answer is
/// here a press says so, where it once did nothing at all.
class MainButton extends StatelessWidget {
  const MainButton(this.words, this.act, {super.key});

  final String words;

  /// What a press does, or null while the page has no answer to do it with.
  final VoidCallback? Function() act;

  @override
  Widget build(BuildContext context) => FloatingActionButton.extended(
    onPressed: () {
      if (act() case final go?) return go();

      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(Strings.of(context)('legal.frame.notHereYet'))));
    },
    icon: const Icon(Signs.add),
    label: Text(words),
  );
}

/// A panel of rows of which the first few are in sight, and the rest one press further.
library;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart';
import '../../legal/compliance_pieces.dart' show FirstFew;

class PanelOfFew extends StatelessWidget {
  const PanelOfFew({super.key, required this.rows, this.title, this.about, this.few = 6});

  final String? title;
  final String? about;
  final List<Widget> rows;
  final int few;

  @override
  Widget build(BuildContext context) => FirstFew(
    count: rows.length,
    // One row more is not worth a press.
    most: rows.length == few + 1 ? rows.length : few,
    builder: (context, shown, more) => RowPanel(
      title: title,
      about: about,
      foot: more.firstOrNull,
      children: rows.take(shown).toList(),
    ),
  );
}

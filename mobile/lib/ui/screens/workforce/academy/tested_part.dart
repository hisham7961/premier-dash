/// What an employee was tested on and what it was taught here, on its own page. Its exercises and earlier tests
/// are one tap away.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart' show LinkLine;
import '../studio/studio_parts.dart' show linesCard;
import 'academy_words.dart';
import 'learner_screen.dart' show saysOf;

class TestedPart extends StatelessWidget {
  const TestedPart(this.academy, {super.key, required this.deployment, required this.tap});

  final AcademyRepository academy;
  final int deployment;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'employee.$key');

    return AsyncSection<Json>(
      title: word('part'),
      load: () => academy.learner(deployment),
      rows: 4,
      panel: true,
      builder: (context, one) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          linesCard(word('part'), [
            HoldsOf(one, says: saysOf(strings, one)),
            if (tap('/workforce/academy/employees/$deployment') case final open?)
              LinkLine(word('partOpen'), open),
          ]),
          if (rowsOf(mapOf(one['curriculum'])['added']) case final added when added.isNotEmpty)
            AddedByOffice(added, tap: tap),
        ],
      ),
    );
  }
}

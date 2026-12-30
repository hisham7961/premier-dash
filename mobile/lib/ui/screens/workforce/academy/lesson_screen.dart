/// One lesson in the order it happened: what was advised and assumed, what was decided, what was expected and what
/// came, how sure it is that the one came of the other, and what is done differently. It holds once a second person
/// agreed.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/record.dart';
import '../parts/moments.dart';
import '../workforce_page.dart';
import 'academy_words.dart';
import 'led_list.dart' show LedPair;
import 'lesson_acts.dart';
import 'lesson_told.dart';

class LessonScreen extends StatefulWidget {
  const LessonScreen(this.id, {super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  State<LessonScreen> createState() => _LessonScreenState();
}

class _LessonScreenState extends State<LessonScreen> {
  String? _name;

  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.lesson',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);

      return [
        RecordSection(
          missing: academySay(Strings.of(context), 'lessons.gone'),
          load: () async {
            final one = await academy.lesson(widget.id);
            if (mounted) setState(() => _name = '${one['title']}');

            return one;
          },
          builder: (context, one) => _parts(context, academy, one),
        ),
      ];
    },
  );

  Widget _parts(BuildContext context, AcademyRepository academy, Json one) => Sides([
    LedPair(
      above: (grip) => LessonFigures(one, grip: grip),
      below: (grip) => _Step(
        one,
        grip: grip,
        acts: lessonActs(
          Strings.of(context),
          academy,
          one,
          auth: widget.auth,
          filters: widget.filters,
        ),
        toApproval: _tap('/workforce/approvals/${one['approval_id']}'),
      ),
    ),
    Aside(LessonThread(one)),
    if (one['better'] != null) Aside(BetterWay(one)),
    Aside(_about(context, one)),
  ]);

  /// Who wrote, reviewed and settled it, and where it came from.
  Widget _about(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'lessons.$key');
    String? by(String who, String at) => one[who] == null
        ? null
        : together(strings, [
            isolated(ownWords(strings, mapOf(one[who])) ?? ''),
            if (one[at] != null) momentOf(context, one[at]),
          ]);

    return Tile(
      title: word('about'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            if (by('made_by', 'made_at') case final said?) (word('by'), said),
            if (by('reviewed_by', 'reviewed_at') case final said?) (word('reviewedBy'), said),
            if (by('settled_by', 'settled_at') case final said?) (word('settledBy'), said),
          ]),
          if (one['settled_note'] case final String note)
            ProseText(written(note), style: context.type.bodyLarge),
          for (final (key, id, to) in [
            ('work', one['order_id'], '/workforce/work/'),
            ('result', one['result_id'], '/workforce/results/'),
            ('decision', one['decision_id'], '/strategy/decisions/'),
            ('memory', one['knowledge_id'], '/workforce/memory/'),
          ])
            if (id != null)
              if (_tap('$to$id') case final open?) WayOn(word(key), open),
          Quiet(word('stays')),
        ],
      ),
    );
  }
}

/// How a lesson stands and what comes next, with its buttons: on the signal only where this reader can move it on.
class _Step extends StatelessWidget {
  const _Step(this.one, {required this.acts, this.toApproval, this.grip});

  final Json one;
  final List<PageAct> acts;

  /// The way to who agrees to it, where the reader has it.
  final VoidCallback? toApproval;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final state = mapOf(one['state'])['key'];
    final moves = movesOn(one);

    return Tile(
      rank: moves ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(wordOf(strings, one['state']) ?? '');

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              ProseText(
                academySay(strings, 'lessons.next.$state'),
                style: context.type.titleMedium,
              ),
              if (state == 'proposed' && one['approval_id'] != null)
                if (toApproval case final open?)
                  WayOn(academySay(strings, 'lessons.toApproval'), open),
              if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.sublist(1), firm: moves),
            ],
          );
        },
      ),
    );
  }
}

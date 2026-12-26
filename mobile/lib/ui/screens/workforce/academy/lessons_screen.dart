/// What this office learned from what came of its advice, and what it is still finding out: expected beside what
/// came, for each.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/questions.dart' show askInSteps;
import '../parts/who.dart';
import '../workforce_page.dart';
import 'academy_words.dart';
import 'lesson_form.dart';

class LessonsScreen extends StatefulWidget {
  const LessonsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// What a link narrows them to, `state` and `deployment_id`. A `result` or a `decision` opens the form of a lesson
  /// that is tied to it.
  final Map<String, String> start;

  @override
  State<LessonsScreen> createState() => _LessonsScreenState();
}

class _LessonsScreenState extends State<LessonsScreen> {
  final _foot = FootActs();
  bool _mayWrite = false;

  /// Whose lessons a link narrowed them to, until the reader asks for all.
  late Map<String, String> _whose = {'deployment_id': ?widget.start['deployment_id']};

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (widget.start['result'] != null || widget.start['decision'] != null) {
      return LessonForm(auth: widget.auth, filters: widget.filters, from: widget.start);
    }

    return WorkforcePage(
      page: 'workforce.lessons',
      auth: widget.auth,
      filters: widget.filters,
      foot: FootBar(_foot),
      regions: (context, office) {
        final academy = AcademyRepository(office.desk);
        final strings = Strings.of(context);
        String word(String key) => academySay(strings, 'lessons.$key');
        final whose = office.stillFor(_whose);

        return [
          QuietLine(word('subtitle')),
          if (whose.isNotEmpty)
            LinkLine(
              strings('workforce.phone.academy.all'),
              () => setState(() => _whose = const {}),
              below: QuietLine(strings('workforce.phone.academy.onlyOne')),
            ),
          AsyncSection<Json>(
            load: academy.choices,
            rows: 6,
            panel: true,
            builder: (context, choices) => SaysItsActs(
              _foot,
              acts: [
                if (_mayWrite)
                  PageAct.asking(
                    word('add'),
                    (page) =>
                        askInSteps(page, LessonForm(auth: widget.auth, filters: widget.filters)),
                  ),
              ],
              child: CenterList(
                key: ValueKey(whose.length),
                title: academySay(strings, 'pages.lessons'),
                start: {'state': ?widget.start['state']},
                filters: [
                  FormAsk.choice(
                    'state',
                    strings('workforce.academy.state'),
                    choicesOf(strings, choices['lesson_states']),
                  ),
                ],
                isNarrowed: office.isNarrowed || whose.isNotEmpty,
                ask: (narrowed, page) async {
                  final answer = await academy.lessons({...whose, ...narrowed}, page);
                  final may = mapOf(mapOf(answer['meta'])['may'])['write'] == true;
                  if (mounted && may != _mayWrite) setState(() => _mayWrite = may);

                  return answer;
                },
                none: (_, {required isNarrowed}) =>
                    isNarrowed ? academySay(strings, 'nothingFits') : word('none'),
                row: (row) => RowTile(
                  title: isolated('${row['title']}'),
                  chips: [markFor(strings, 'lesson', row['state'])],
                  onTap: anywhere(
                    context,
                    '/workforce/lessons/${row['id']}',
                    auth: widget.auth,
                    filters: widget.filters,
                  ),
                  children: [
                    if (row['employee'] != null) WhoLine(row['employee'], size: 28),
                    WhatCame(row, isShort: true),
                    if (wordOf(strings, row['cause']) case final cause?)
                      QuietLine('${word('cause')} $cause'),
                  ],
                ),
              ),
            ),
          ),
        ];
      },
    );
  }
}

/// What was expected beside what came, and by how much they differ. A figure nobody has yet is said to be not known,
/// never nought. Whether a difference is good hangs on the measure, so it has a sign and no colour.
class WhatCame extends StatelessWidget {
  const WhatCame(this.lesson, {super.key, this.isShort = false});

  final Json lesson;

  /// In a line of a list: without what was before, and nothing where nothing was measured.
  final bool isShort;

  /// Between two shares lie points: from 55 % to 61 % is no growth by 6 %.
  String? _told(Strings strings, String key) {
    final amount = mapOrNull(lesson[key]);
    if (key != 'difference' || amount?['unit'] != '%') {
      return amountTold(amount, isDifference: key == 'difference');
    }

    return strings.plural(
      'workforce.academy.lessons.points',
      (num.tryParse('${amount!['value']}') ?? 0).abs().round(),
      {
        'n': amountTold({...amount, 'unit': null}, isDifference: true),
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'lessons.$key');
    if (lesson['measure'] == null) return QuietLine(word('noFigures'));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        QuietLine(isolated('${lesson['measure']}')),
        for (final key in const ['before', 'forecast', 'observed', 'difference'])
          if (key != 'before' || (!isShort && lesson[key] != null))
            FactRow(
              word(key),
              value: _told(strings, key) ?? word('notYet'),
              quiet: lesson[key] == null,
            ),
      ],
    );
  }
}

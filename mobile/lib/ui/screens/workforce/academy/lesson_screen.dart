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
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show bothAsks;
import '../../strategy/parts/record.dart';
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/questions.dart' show askInSteps;
import '../parts/who.dart';
import '../studio/studio_parts.dart' show factOr, linesCard;
import '../workforce_page.dart';
import 'academy_words.dart';
import 'lesson_form.dart';
import 'lessons_screen.dart' show WhatCame;

class LessonScreen extends StatefulWidget {
  const LessonScreen(this.id, {super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  State<LessonScreen> createState() => _LessonScreenState();
}

class _LessonScreenState extends State<LessonScreen> {
  final _foot = FootActs();
  String? _name;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.lesson',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    foot: FootBar(_foot),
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
          builder: (context, one) => SaysItsActs(
            _foot,
            acts: _acts(Strings.of(context), academy, one),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 14,
              children: _parts(context, one),
            ),
          ),
        ),
      ];
    },
  );

  List<Widget> _parts(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'lessons.$key', args);
    final state = mapOf(one['state'])['key'];
    final theme = Theme.of(context).textTheme;
    String? by(String who, String at) => one[who] == null
        ? null
        : together(strings, [
            isolated(ownWords(strings, mapOf(one[who])) ?? ''),
            if (one[at] != null) momentOf(context, one[at]),
          ]);
    Widget said(Object? words, String none) =>
        words is String ? ProseText(written(words)) : QuietLine(word(none));

    return [
      SectionCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: markFor(strings, 'lesson', one['state']),
            ),
            ProseText(word('next.$state')),
            if (one['employee'] != null) WhoLine(one['employee'], size: 32),
            if (state == 'proposed' && one['approval_id'] != null)
              if (_tap('/workforce/approvals/${one['approval_id']}') case final open?)
                LinkLine(word('toApproval'), open),
          ],
        ),
      ),
      linesCard(word('advised'), [
        ProseText(written('${one['recommended']}')),
        Text(word('assumed'), style: theme.titleSmall),
        if (listOf(one['assumed']) case final lines when lines.isNotEmpty)
          for (final line in lines) ProseText('• ${written('$line')}')
        else
          QuietLine(word('assumedNone')),
      ]),
      linesCard(word('decided'), [
        said(one['decided'], 'decidedNone'),
        if (one['decided_on'] case final Object day)
          QuietLine(word('decidedOn', {'day': dayOf(context, day)})),
      ]),
      linesCard(word('figures'), [
        WhatCame(one),
        if (one['observed_on'] case final Object day)
          QuietLine(word('observedOn', {'day': dayOf(context, day)})),
        if (one['measured_by_the_board'] == true) QuietLine(word('board')),
        if (one['came_of_it'] case final String words) ...[
          Text(word('cameOfIt'), style: theme.titleSmall),
          ProseText(written(words)),
        ],
      ]),
      linesCard(word('cause'), [
        if (wordOf(strings, one['cause']) case final cause?)
          ProseText(cause, style: theme.bodyLarge?.copyWith(fontWeight: FontWeight.w600))
        else
          QuietLine(word('causeNone')),
        if (one['cause_note'] case final String note) ProseText(written(note)),
      ]),
      linesCard(word('better'), [said(one['better'], 'betterNone')]),
      linesCard(word('about'), [
        ?factOr(word('by'), by('made_by', 'made_at')),
        ?factOr(word('reviewedBy'), by('reviewed_by', 'reviewed_at')),
        ?factOr(word('settledBy'), by('settled_by', 'settled_at')),
        if (one['settled_note'] case final String note) ProseText(written(note)),
        for (final (key, id, to) in [
          ('work', one['order_id'], '/workforce/work/'),
          ('result', one['result_id'], '/workforce/results/'),
          ('decision', one['decision_id'], '/strategy/decisions/'),
          ('memory', one['knowledge_id'], '/workforce/memory/'),
        ])
          if (id != null)
            if (_tap('$to$id') case final open?) LinkLine(word(key), open),
        QuietLine(word('stays')),
      ]),
    ];
  }

  /// What moves it on comes first.
  List<PageAct> _acts(Strings strings, AcademyRepository academy, Json one) {
    final may = mapOf(one['may']);
    String word(String key) => academySay(strings, 'lessons.act.$key');
    Future<void> send(String act, Json said) => academy.onLesson(one, act, said);

    return [
      if (may['propose'] == true)
        askAct(
          word('propose'),
          title: word('proposeTitle'),
          body: word('proposeBody'),
          asks: () async =>
              (_) => [noteAsk('note', word('note'), required: false)],
          send: (answers) => send('propose', answers),
          done: word('proposed'),
        ),
      if (may['review'] == true)
        askAct(
          word('review'),
          title: word('reviewTitle'),
          body: word('reviewBody'),
          held: {
            'cause': mapOf(one['cause'])['key'],
            'cause_note': one['cause_note'],
            'better': one['better'],
          },
          asks: () async {
            final causes = choicesOf(strings, (await academy.choices())['causes']);

            return (_) => [
              FormAsk.choice('cause', word('cause'), causes, required: true),
              noteAsk('cause_note', word('causeNote'), required: false),
              noteAsk('better', word('better')),
            ];
          },
          send: (answers) => send('review', answers),
          done: word('reviewed'),
        ),
      if (may['offer_to_all'] == true)
        askAct(
          word('offer'),
          title: word('offerTitle'),
          body: word('offerBody'),
          boxes: const {
            'title_en': 'title',
            'title_ar': 'title_ar',
            'text_en': 'text',
            'text_ar': 'text_ar',
            'names_a_company': 'text',
          },
          asks: () async =>
              (_) => [
                ...bothAsks(strings, 'title', word('offerName'), required: true),
                ...bothAsks(strings, 'text', word('offerText'), required: true, lines: 4),
              ],
          send: (answers) => send('offer_to_all', {
            'title_en': answers['title'],
            'title_ar': answers['title_ar'],
            'text_en': answers['text'],
            'text_ar': answers['text_ar'],
          }),
          done: word('offered'),
        ),
      if (may['change'] == true)
        PageAct.asking(
          word('change'),
          (page) => askInSteps(
            page,
            LessonForm(auth: widget.auth, filters: widget.filters, change: widget.id),
          ),
        ),
      if (may['end'] == true)
        askAct(
          word('end'),
          title: word('endTitle'),
          body: word('endBody'),
          danger: true,
          boxes: const {'say_why': 'note'},
          asks: () async =>
              (_) => [noteAsk('note', word('endNote'))],
          send: (answers) => send('end', answers),
          done: word('ended'),
        ),
    ];
  }
}

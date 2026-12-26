/// One paper: the words employees are told of it, for whom it is, and what has to happen before it is used. Its
/// words are read as text and can never act as an instruction.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, NoteBox;
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/record.dart';
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/questions.dart' show askInSteps;
import '../studio/studio_parts.dart' show factOr, linesCard;
import '../workforce_page.dart';
import 'academy_words.dart';
import 'add_paper.dart';

class PaperScreen extends StatefulWidget {
  const PaperScreen(this.id, {super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  State<PaperScreen> createState() => _PaperScreenState();
}

class _PaperScreenState extends State<PaperScreen> {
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
    page: 'workforce.material',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    foot: FootBar(_foot),
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);

      return [
        RecordSection(
          missing: academySay(Strings.of(context), 'papers.gone'),
          load: () async {
            final one = await academy.paper(widget.id);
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
        academySay(strings, 'papers.$key', args);
    final state = mapOf(one['state'])['key'];
    final proposed = mapOrNull(one['proposed']);
    final reading = mapOf(proposed?['state']);
    final words = '${one['text'] ?? proposed?['text'] ?? ''}'.trim();
    final orders = countIn(
      one['text'] == null
          ? proposed?['attempts_to_give_orders'] ?? one['attempts_to_give_orders']
          : one['attempts_to_give_orders'],
    );
    String? by(String who, String at) => one[who] == null
        ? null
        : together(strings, [
            isolated(ownWords(strings, mapOf(one[who])) ?? ''),
            if (one[at] != null) momentOf(context, one[at]),
          ]);
    final ways = [
      if (one['knowledge_id'] case final Object id)
        if (_tap('/workforce/memory/$id') case final open?) (word('memory'), open),
      if (one['replaces_id'] case final Object id)
        if (_tap('/workforce/academy/materials/$id') case final open?) (word('before'), open),
    ];

    return [
      // It is read on the server while nobody looks.
      WhileUnderWay(isOn: const {'being_read', 'awaits_a_scan'}.contains(reading['key'])),
      SectionCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: markFor(strings, 'state', one['standing']),
            ),
            if (state == 'draft' || state == 'read') ProseText(word('way.$state')),
            if (one['waits_for_another'] == true)
              ProseText(academySay(strings, 'anotherApproves')),
            if (one['by_one_person'] == true) QuietLine(academySay(strings, 'onePerson')),
            if (one['ended_why'] case final String why)
              QuietLine(
                why == 'replaced'
                    ? academySay(strings, 'replaced')
                    : '${word('why')}: ${written(why)}',
              ),
          ],
        ),
      ),
      if (orders > 0)
        NoteBox(
          tone: Urgency.warning,
          lines: [academyMany(strings, 'papers.orders', orders)],
        ),
      linesCard(word('words'), subtitle: word(one['text'] == null ? 'wordsNote' : 'wordsKept'), [
        if (words.isEmpty)
          QuietLine(wordOf(strings, reading) ?? word('emptyWords'))
        else
          SelectionArea(
            child: Directionality(
              textDirection: one['language'] == 'ar' ? TextDirection.rtl : TextDirection.ltr,
              child: ProseText(words),
            ),
          ),
        if (proposed?['cut_off'] == true && one['text'] == null) WarnLine(word('cut')),
        QuietLine(word('gave')),
      ]),
      linesCard(word('about'), [
        ?factOr(word('act.kind'), wordOf(strings, one['kind'])),
        ?factOr(word('for'), forWhom(strings, one)),
        ?factOr(word('language'), word('languages.${one['language']}')),
        if (one['effective_from'] case final Object day)
          ?factOr(word('from'), dayOf(context, day)),
        if (one['effective_from'] != null)
          ?factOr(
            word('until'),
            one['until'] == null ? word('noEnd') : dayOf(context, one['until']),
          ),
        ?factOr(word('needs'), [
          for (final right in rowsOf(one['needs_said'])) namedWord(strings, right),
        ].join(strings.isArabic ? '، ' : ', ')),
        ?factOr(academySay(strings, 'employee.version'), '${one['version']}'),
        ?factOr(word('addedBy'), by('made_by', 'created_at')),
        ?factOr(word('readBy'), by('read_by', 'read_at')),
        ?factOr(word('approvedBy'), by('approved_by', 'approved_at')),
        for (final (label, open) in ways) LinkLine(label, open),
      ]),
    ];
  }

  /// What waits for this reader comes first: approving once the words are confirmed, and reading them before.
  List<PageAct> _acts(Strings strings, AcademyRepository academy, Json one) {
    final may = mapOf(one['may']);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'papers.act.$key', args);
    final title = isolated('${one['title']}');
    Future<void> send(String act, Json said) =>
        academy.onPaper(widget.id, act, one['lock_version'], said);
    final read = askAct(
      word('read'),
      title: word('readTitle'),
      body: word('readBody'),
      held: {'text': one['text'] ?? mapOf(one['proposed'])['text']},
      boxes: const {'nothing_to_read': 'text', 'too_long': 'text', 'holds_a_secret': 'text'},
      asks: () async =>
          (_) => [FormAsk.words('text', word('words'), required: true, lines: 12)],
      send: (answers) => send('read', {'text': answers['text']}),
      done: word('readDone'),
    );
    final approve = askAct(
      word('approve'),
      title: word('approveTitle', {'title': title}),
      body: word('approveBody'),
      held: {'from': one['today']},
      boxes: const {
        'reads_like_an_order': 'in_short',
        'a_figure_is_read': 'in_short',
        'holds_a_secret': 'in_short',
        'too_long': 'in_short',
        'ends_before_it_begins': 'until',
      },
      asks: () async =>
          (_) => [
            FormAsk.day('from', word('from'), required: true),
            FormAsk.day('until', word('until'), hint: word('untilHint')),
            FormAsk.words('in_short', word('inShort'), hint: word('inShortHint'), lines: 3),
          ],
      send: (answers) => send('approve', {
        'from': answers['from'],
        'until': ?answers['until'],
        'in_short': ?answers['in_short'],
        'confirm': true,
      }),
      done: word('approved'),
    );

    return [
      if (may['approve'] == true) approve,
      if (may['read'] == true) read,
      if (may['replace'] == true)
        PageAct.asking(
          word('replace'),
          (page) => askInSteps(
            page,
            AddPaperScreen(
              auth: widget.auth,
              filters: widget.filters,
              replaces: one,
              onAdded: (id) => _tap('/workforce/academy/materials/$id')?.call(),
            ),
          ),
        ),
      if (may['end'] == true)
        askAct(
          word('end'),
          title: word('endTitle', {'title': title}),
          body: word('endBody'),
          danger: true,
          boxes: const {'say_why': 'why'},
          asks: () async =>
              (_) => [noteAsk('why', word('endWhy'))],
          send: (answers) => send('end', {'why': answers['why'], 'confirm': true}),
          done: word('ended'),
        ),
    ];
  }
}

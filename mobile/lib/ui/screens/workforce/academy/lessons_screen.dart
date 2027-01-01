/// What this office learned from what came of its advice, and what it is still finding out: expected beside what
/// came, for each.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../parts/questions.dart' show askInSteps;
import '../parts/who.dart';
import '../workforce_page.dart';
import 'academy_words.dart';
import 'led_list.dart';
import 'lesson_acts.dart';
import 'lesson_form.dart';
import 'what_came.dart';

export 'what_came.dart' show WhatCame;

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
  /// Whose lessons a link narrowed them to, until the reader asks for all.
  late Map<String, String> _whose = {'deployment_id': ?widget.start['deployment_id']};

  VoidCallback? _tap(BuildContext context, String link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) {
    if (widget.start['result'] != null || widget.start['decision'] != null) {
      return LessonForm(auth: widget.auth, filters: widget.filters, from: widget.start);
    }

    return WorkforcePage(
      page: 'workforce.lessons',
      auth: widget.auth,
      filters: widget.filters,
      regions: (context, office) {
        final academy = AcademyRepository(office.desk);
        final strings = Strings.of(context);
        String word(String key) => academySay(strings, 'lessons.$key');
        final whose = office.stillFor(_whose);
        Widget? add(Json meta, {bool firm = false}) => mapOf(meta['may'])['write'] == true
            ? ActBar(
                firm: firm,
                first: PageAct.asking(
                  word('add'),
                  (page) =>
                      askInSteps(page, LessonForm(auth: widget.auth, filters: widget.filters)),
                ),
              )
            : null;

        return [
          LedList(
            key: ValueKey(whose.length),
            academy: academy,
            states: 'lesson_states',
            start: widget.start['state'],
            isNarrowed: office.isNarrowed || whose.isNotEmpty,
            none: word('none'),
            first: (meta) => add(meta, firm: true),
            ask: (narrowed, page) => academy.lessons({...whose, ...narrowed}, page),
            cautions: (_) => [
              if (whose.isNotEmpty)
                Caution(
                  title: strings('workforce.phone.academy.onlyOne'),
                  news: News.calm,
                  sign: Signs.filter,
                ),
            ],
            act: whose.isEmpty
                ? null
                : WordLink(
                    strings('workforce.phone.academy.all'),
                    onPressed: () => setState(() => _whose = const {}),
                  ),
            draw: (context, rows, told) =>
                _drawn(context, academy, rows, told.line, add(told.meta)),
          ),
        ];
      },
    );
  }

  Widget _drawn(
    BuildContext context,
    AcademyRepository academy,
    List<Json> rows,
    Widget Function(int above) line,
    Widget? add,
  ) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'lessons.$key');
    bool isMeasured(Json one) => one['measure'] != null && one['observed'] != null;
    bool stands(Json one) => !const {'ended', 'refused'}.contains(mapOf(one['state'])['key']);
    // What came of an advice leads, of one that still holds before one that is over.
    final first =
        rows.where((one) => isMeasured(one) && stands(one)).firstOrNull ??
        rows.where(isMeasured).firstOrNull ??
        rows.first;
    final next = movesOn(first) ? first : rows.where(movesOn).firstOrNull;
    final others = [
      for (final one in rows)
        if (one['id'] != first['id'] && one['id'] != next?['id']) one,
    ];
    Widget lead(Cuts? grip) =>
        _First(first, grip: grip, open: _tap(context, '/workforce/lessons/${first['id']}'));

    return Sides([
      if (next == null)
        lead(null)
      else
        LedPair(
          above: lead,
          below: (grip) => _Next(
            next,
            grip: grip,
            isNamed: next['id'] != first['id'],
            open: _tap(context, '/workforce/lessons/${next['id']}'),
            acts: lessonActs(strings, academy, next, auth: widget.auth, filters: widget.filters),
          ),
        ),
      Aside(
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            line(rows.length - others.length),
            if (others.isEmpty)
              ?add
            else
              RowPanel(
                foot: add,
                children: [
                  for (final one in others)
                    EntryRow(
                      name: isolated('${one['title']}'),
                      about: together(strings, [
                        if (one['measure'] == null) word('noFigures'),
                        if (one['employee'] != null)
                          isolated(ownWords(strings, mapOf(one['employee'])) ?? ''),
                        if (wordOf(strings, one['cause']) case final cause?)
                          '${word('cause')} $cause',
                      ]),
                      state: newsMark(strings, 'lesson', one['state']),
                      figureText: differenceTold(strings, one),
                      under: one['difference'] == null ? null : word('difference'),
                      beneath: one['measure'] == null ? null : WhatCame(one, isShort: true),
                      goesOn: true,
                      onTap: _tap(context, '/workforce/lessons/${one['id']}'),
                    ),
                ],
              ),
          ],
        ),
      ),
    ]);
  }
}

/// The lesson that leads: its name, by how much it came otherwise than expected, and both on one scale. One that nobody
/// measured leads with what was advised.
class _First extends StatelessWidget {
  const _First(this.one, {required this.open, this.grip});

  final Json one;
  final VoidCallback? open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'lessons.$key');
    final title = '${one['title']}';
    final advice = '${one['recommended']}';

    return Tile(
      title: academySay(strings, 'pages.lessons'),
      beside: Builder(builder: (context) => newsMark(strings, 'lesson', one['state'])),
      rank: Rank.lead,
      grip: grip,
      onOpen: open == null ? null : (_) => open!(),
      openSays: '${strings('kit.open')}: $title',
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Text(
              title,
              textDirection: directionOf(title),
              textAlign: readersEdge(context),
              style: context.type.titleLarge,
            ),
            if (one['employee'] != null) WhoLine(one['employee'], size: 32),
            if (one['measure'] != null)
              WhatCame(one, isBrief: true)
            else ...[
              Text(
                advice,
                textDirection: directionOf(advice),
                textAlign: readersEdge(context),
                style: context.type.headlineMedium,
              ),
              Quiet(word('noFigures')),
            ],
            if (wordOf(strings, one['cause']) case final cause?)
              InFoot(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Quiet(word('cause')),
                    Text(cause, style: context.type.titleMedium),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// The lesson this reader can move on, with what comes next of it and the button.
class _Next extends StatelessWidget {
  const _Next(this.one, {required this.acts, required this.isNamed, required this.open, this.grip});

  final Json one;
  final List<PageAct> acts;

  /// It is another one than the one that leads.
  final bool isNamed;
  final VoidCallback? open;
  final Cuts? grip;

  /// Whose it is, what was expected and what came, and why.
  String _soFar(Strings strings) {
    String word(String key) => academySay(strings, 'lessons.$key');
    String? told(String key) => amountTold(one[key]);

    return [
      if (one['employee'] != null) isolated(ownWords(strings, mapOf(one['employee'])) ?? ''),
      if (one['measure'] == null)
        word('noFigures')
      else ...[
        isolated('${one['measure']}'),
        for (final key in const ['forecast', 'observed'])
          '${word(key)}: ${told(key) ?? word('notYet')}',
        if (one['difference'] != null) '${word('difference')}: ${differenceTold(strings, one)}',
      ],
      if (wordOf(strings, one['cause']) case final cause?) '${word('cause')} $cause',
    ].join('\n');
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final title = '${one['title']}';

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(
            isNamed ? wordOf(strings, one['state']) ?? '' : strings('workforce.phone.academy.next'),
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              if (isNamed)
                Text(
                  title,
                  textDirection: directionOf(title),
                  textAlign: readersEdge(context),
                  style: context.type.titleLarge,
                ),
              // Its own page says all of it; here what the next step rests on.
              if (isNamed) Quiet(_soFar(strings)),
              Quiet(academySay(strings, 'lessons.next.${mapOf(one['state'])['key']}')),
              ActBar(first: acts.first, others: acts.sublist(1)),
              if (isNamed)
                if (open case final open?) WayOn(strings('kit.open'), open),
            ],
          );
        },
      ),
    );
  }
}

/// What stands under the answer of a meeting: what the options were judged by, their money, the voices, what is still
/// open, what lay before the board, and the meeting itself.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show ActBar;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../look/look_words.dart' show doesAtOnce;
import '../office/brief_points.dart' show PointLight, asSaid;
import '../parts/facts.dart';
import '../parts/figures.dart' show daysTold;
import '../parts/project.dart' show ProjectFigures, amountSaid;
import '../parts/said.dart';
import 'board_forms.dart';
import 'board_parts.dart';
import 'board_words.dart';
import 'decision_content.dart';
import 'session_lead.dart';

/// What the options are judged by, the heaviest first, with where each stands on it.
class JudgedBy extends StatelessWidget {
  const JudgedBy(this.result, {super.key});

  final Json result;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final strings = words.strings;
    final options = rowsOf(result['options']);
    if (options.isEmpty) return const SizedBox.shrink();
    final hues = huesOfOptions(options, context.hues);
    final shares = sharesOf(result['weights']);
    final criteria = [...rowsOf(options.first['marks'])]
      ..sort(
        (a, b) => (shares['${b['criterion']}'] ?? 0).compareTo(shares['${a['criterion']}'] ?? 0),
      );
    Json? markOf(Json option, Object? criterion) =>
        rowsOf(option['marks']).where((mark) => mark['criterion'] == criterion).firstOrNull;

    return RowPanel(
      title: words('matrix.title'),
      about: words('matrix.subtitle'),
      children: [
        for (final first in criteria)
          () {
            final marks = [
              for (final option in options) (option, markOf(option, first['criterion'])),
            ];
            final unknown = [
              for (final (option, mark) in marks)
                if (mark?['value'] == null) isolated('${option['name']}'),
            ];

            return FoldRow(
              name: words.named(first['name']),
              figureText: shareText(shares['${first['criterion']}']),
              about: unknown.isEmpty
                  ? null
                  : strings('strategy.parts.says', {
                      'name': words.notKnown,
                      'value': words.list(unknown),
                    }),
              beneath: _Beside([
                for (final (option, mark) in marks)
                  if (shareOf(mark?['value']) case final value?)
                    (value.toDouble(), hues['${option['key']}']),
              ]),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (option, mark) in marks)
                    EntryRow(
                      name: isolated('${option['name']}'),
                      lead: PointLight(hues['${option['key']}']),
                      about: words.line([
                        if (mark?['stands_in_the_way'] == true)
                          strings('strategy.phone.room.inTheWay'),
                        words.said(mark?['why']),
                      ]),
                      figureText: pointsSaid(strings, mark?['value']),
                    ),
                ],
              ),
            );
          }(),
      ],
    );
  }
}

/// The options on one line of nought to a hundred that rises with the reading. Those that stand at the same place stand over each other.
class _Beside extends StatelessWidget {
  const _Beside(this.points);

  final List<(double, HueStep?)> points;

  @override
  Widget build(BuildContext context) {
    const size = Space.three;
    final places = <double, List<HueStep?>>{};
    for (final (value, hue) in points) {
      (places[value.clamp(0, 100).toDouble()] ??= []).add(hue);
    }
    final most = places.values.fold(1, (most, one) => one.length > most ? one.length : most);

    return ExcludeSemantics(
      child: SizedBox(
        height: size * most,
        child: LayoutBuilder(
          builder: (context, room) => Stack(
            children: [
              Positioned(
                left: 0,
                right: 0,
                bottom: size / 2 - 1,
                height: 2,
                child: ColoredBox(color: context.shades.line),
              ),
              for (final MapEntry(key: value, value: hues) in places.entries)
                for (final (at, hue) in hues.indexed)
                  PositionedDirectional(
                    start: value / 100 * (room.maxWidth - size),
                    bottom: size * at,
                    child: DecoratedBox(
                      decoration: BoxDecoration(shape: BoxShape.circle, color: context.shades.tile),
                      child: PointLight(hue),
                    ),
                  ),
            ],
          ),
        ),
      ),
    );
  }
}

/// What each option may bring or cost, and the whole calculation under it. Nothing where nobody worked anything out.
class MoneyOfEach extends StatelessWidget {
  const MoneyOfEach(this.session, {super.key});

  final Json session;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final strings = words.strings;
    final worked = workedOptions(session);
    if (worked.isEmpty) return const SizedBox.shrink();
    final hues = huesOfOptions(rowsOf(mapOf(session['version'])['options']), context.hues);
    String word(String key, [Json? args]) => words('money.$key', args);

    return RowPanel(
      title: word('title'),
      about: word('subtitle'),
      children: [
        for (final one in worked)
          () {
            String? amount(String line) =>
                amountSaid(strings, one.more?[line], one.more?['currency']);

            return FoldRow(
              name: isolated('${one.option['name']}'),
              lead: PointLight(hues['${one.option['key']}']),
              about: one.more == null
                  ? word('nobody')
                  : '${word('base')}: ${amount('base') ?? word('nobody')}',
              within: (_) => MoneyOfOption(one),
            );
          }(),
      ],
    );
  }
}

/// The money of one option: what it comes to in a bad and a good case, what its levers would do, and the whole calculation.
class MoneyOfOption extends StatelessWidget {
  const MoneyOfOption(this.one, {super.key, this.isWhole = false});

  final ({Json option, Json? more, Json? change}) one;

  /// With the likely case, where no line over it says it.
  final bool isWhole;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final strings = words.strings;
    String word(String key, [Json? args]) => words('money.$key', args);
    String? amount(String line) => amountSaid(strings, one.more?[line], one.more?['currency']);
    final figures = mapOrNull(one.more?['figures']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (one.more != null)
          Pairs([
            for (final line in [if (isWhole) 'base', 'worst', 'best', 'lowest_cash'])
              (
                word(line),
                amount(line) ?? word(const {'worst', 'best'}.contains(line) ? 'noCase' : 'nobody'),
              ),
          ]),
        if (one.change case final change?) ...[
          ProseText('${word('change')}. ${word('changeNote')}', style: context.type.bodySmall),
          FactValue({
            'figure': {'metric': change['then'], 'kind': 'money'},
            if (change['waits'] case final waits? when waits != false)
              'why_none': {'text': word('waits')},
          }),
        ],
        if (figures?['cases'] != null)
          FoldRow(
            // The option it is of stands right over it.
            name: strings('strategy.phone.room.work'),
            within: (_) => ProjectFigures(figures!),
          ),
      ],
    );
  }
}

/// The voices, those that speak for something first. They are rules over the same facts and are never called people.
class VoicesPanel extends StatelessWidget {
  const VoicesPanel(this.one, {super.key, required this.desk, this.isOpen = false});

  final Json one;
  final BoardDesk desk;

  /// A link leads to them: each stands open.
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key, [Json? args]) => words('voices.$key', args);
    final version = mapOf(one['version']);
    final isWithheld = one['voices_withheld'] == true;
    String named(Object? key) => isolated(optionName(version, key) ?? '$key');
    final hues = huesOfOptions(rowsOf(version['options']), context.hues);
    final facts = {for (final fact in rowsOf(one['facts'])) fact['key']: fact['said']};
    int rank(Json voice) => voice['position'] == 'for'
        ? 0
        : listOf(voice['against']).isNotEmpty
        ? 1
        : voice['withheld'] == true || voice['position'] == 'failed'
        ? 3
        : 2;
    final voices = [
      for (final at in const [0, 1, 2, 3])
        for (final voice in rowsOf(one['voices']))
          if (rank(voice) == at) voice,
    ];

    return RowPanel(
      title: word('title'),
      // Of voices this reader may not hear, nobody can say that they agree.
      about: word(switch (one['do_they_disagree']) {
        true => 'disagree',
        false when !isWithheld => 'agree',
        _ => 'cannotTell',
      }),
      foot: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          SaidLines(one['agreement_note'], isQuiet: true),
          ProseText(word('subtitle'), style: context.type.bodySmall),
        ],
      ),
      children: [
        if (isWithheld) const RegionNotes(isWithheld: true),
        for (final voice in voices)
          FoldRow(
            isOpen: isOpen,
            name: words.named(voice['name']),
            lead: PointLight(switch (voice) {
              {'position': 'for'} => hues['${voice['option']}'],
              {'position': 'failed'} => context.hues.coral,
              _ when listOf(voice['against']).isNotEmpty => context.hues.amber,
              _ => null,
            }),
            about: words.line([
              if (voice['withheld'] == true)
                word('withheld')
              else if (voice['position'] != null)
                switch (voice['position']) {
                  'for' => word('for', {'what': named(voice['option'])}),
                  'failed' => word('failed'),
                  _ => word('abstains'),
                },
              if (listOf(voice['against']) case final against when against.isNotEmpty)
                word('against', {'what': words.list(against.map(named))}),
            ]),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (words.named(voice['answers_for']) case final what when what.isNotEmpty)
                  ProseText(what, style: context.type.bodySmall),
                if (voice['withheld'] != true) ...[
                  SaidLines(voice['reasons'], title: word('reasons')),
                  SaidLines(voice['challenges'], title: word('challenges')),
                  SaidLines(voice['alternatives'], title: word('alternatives')),
                  if (mapOrNull(voice['confidence']) case final confidence?)
                    ConfidenceNote(confidence),
                  if ([for (final key in listOf(voice['rests_on'])) ?facts[key]] case final rests
                      when rests.isNotEmpty)
                    FoldRow(name: word('rests'), within: (_) => SaidLines(rests)),
                  if (voice['position'] != null && voice['position'] != 'failed')
                    InWords(desk: desk, session: one, voice: '${voice['voice']}'),
                ],
                if (words.named(mapOf(voice['seat'])['name']) case final seat when seat.isNotEmpty)
                  ProseText(word('seat', {'name': isolated(seat)}), style: context.type.bodySmall),
              ],
            ),
          ),
      ],
    );
  }
}

/// What is not settled: what is not known of the options, what the audit found, what would turn the order, and who was
/// asked to find out.
class OpenPoints extends StatelessWidget {
  const OpenPoints(this.one, {super.key, required this.desk, this.isOpen = false});

  final Json one;
  final BoardDesk desk;
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key) => words('open.$key');
    final result = mapOrNull(one['result']);
    final gaps = rowsOf(result?['gaps']);
    final work = rowsOf(one['work_to_settle']);
    final gives = desk.can(mayPrepare);

    return RowPanel(
      title: words('session.tabs.open'),
      children: [
        if (gaps.isEmpty)
          EntryRow(
            name: word('title'),
            about: one['result_withheld'] == true
                ? words.strings('strategy.parts.region.withheld')
                : result == null
                ? words('voices.notHeard')
                : word('none'),
          )
        else
          FoldRow(
            isOpen: isOpen,
            name: word('title'),
            figureText: words.count(gaps.length),
            about: word('subtitle'),
            within: (_) => GapRows(one, desk: desk),
          ),
        if (result != null) ...[
          if (listOf(result['checks']) case final checks when checks.isNotEmpty)
            FoldRow(
              isOpen: isOpen,
              name: word('checks'),
              figureText: words.count(checks.length),
              about: word('checksNote'),
              beneath: result['checks_withheld'] == true
                  ? const RegionNotes(isWithheld: true)
                  : null,
              within: (_) => SaidLines(checks),
            )
          else
            EntryRow(
              name: word('checks'),
              figureText: result['checks_withheld'] == true ? null : words.count(0),
              about: word('checksNote'),
              beneath: result['checks_withheld'] == true
                  ? const RegionNotes(isWithheld: true)
                  : null,
            ),
          _turns(words, rowsOf(result['sensitivity'])),
          FoldRow(
            isOpen: isOpen && work.isNotEmpty,
            name: word('work'),
            figureText: work.isEmpty ? null : words.count(work.length),
            about: work.isEmpty ? word('noWork') : null,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final task in work) GivenWork(task, words: words),
                if (gives)
                  WordLink.on(
                    words('form.task'),
                    onPressed: () => giveGap(desk, words, one['id']).form!(context),
                  ),
              ],
            ),
          ),
        ],
        if (desk.tap(context, '/strategy/research') case final open?)
          EntryRow(
            name: word('research'),
            lead: const SignMark(Signs.search),
            goesOn: true,
            onTap: open,
          ),
      ],
    );
  }

  /// Which option would lead if one criterion counted for nothing, for half or for twice as much.
  Widget _turns(BoardWords words, List<Json> turns) {
    String word(String key, [Json? args]) => words('turns.$key', args);
    String? weightOf(Object? weight) => switch (shareOf(weight)) {
      0 => 'none',
      0.5 => 'half',
      2 => 'twice',
      _ => null,
    };
    final turning = {
      for (final one in turns)
        if (one['turns'] == true) '${one['criterion']}',
    };
    if (turning.isEmpty) return EntryRow(name: word('title'), about: word('nothing'));

    return FoldRow(
      name: word('title'),
      about: word('some', {
        'of': words.list([for (final one in turning) words('criteria.$one')]),
      }),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(word('subtitle'), style: context.type.bodySmall),
          for (final criterion in turning) ...[
            Text(words('criteria.$criterion'), style: context.type.labelLarge),
            Pairs([
              for (final weight in const ['none', 'half', 'twice'])
                if (turns
                        .where(
                          (one) =>
                              one['criterion'] == criterion && weightOf(one['weight']) == weight,
                        )
                        .firstOrNull
                    case final one?)
                  (
                    word(weight),
                    words.line([
                      switch (one['first_name']) {
                        final String name when name.isNotEmpty => isolated(name),
                        _ => word('nobody'),
                      },
                      if (one['turns'] == true) word('turned'),
                    ]),
                  ),
            ]),
          ],
        ],
      ),
    );
  }
}

/// Work that was given out: for whom and until when, with a teal light once it is done.
class GivenWork extends StatelessWidget {
  const GivenWork(this.one, {super.key, required this.words});

  final Json one;
  final BoardWords words;

  @override
  Widget build(BuildContext context) {
    final isOver = const {'done', 'cancelled'}.contains(one['state']);

    return EntryRow(
      name: isolated('${one['title']}'),
      lead: PointLight(
        one['state'] == 'done'
            ? context.hues.teal
            : isOver
            ? null
            : context.hues.amber,
      ),
      about: words.line([
        if (isOver) words.strings('strategy.state.${one['state']}'),
        switch (one['assigned_to']) {
          final String who when who.isNotEmpty => words('work.forWhom', {'name': isolated(who)}),
          _ => words('work.forNobody'),
        },
        if (words.day(one['target_on']) case final day?) words('work.due', {'day': day}),
      ]),
    );
  }
}

/// What lay before the board, by what it is about, kept as it was on that day: how far each fact can be relied on and the
/// days it is about. And the question as it was asked.
class BeforeIt extends StatelessWidget {
  const BeforeIt(
    this.one, {
    super.key,
    required this.desk,
    this.isOpen = false,
    this.isQuestionOpen = false,
  });

  final Json one;
  final BoardDesk desk;
  final bool isOpen;
  final bool isQuestionOpen;

  static const _sections = [
    'goal',
    'profile',
    'figures',
    'forecast',
    'money',
    'whatif',
    'law',
    'evidence',
    'assumptions',
    'lessons',
    'other',
  ];

  static String _sectionOf(Json fact) =>
      _sections.contains(fact['section']) ? '${fact['section']}' : _sections.last;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key, [Json? args]) => words('facts.$key', args);
    final isWithheld = one['facts_withheld'] == true;
    final all = rowsOf(one['facts']);
    final missing = [for (final part in rowsOf(one['missing'])) part['said']];
    // Two of them have one name for whoever reads.
    final parts = <String, List<Json>>{};
    for (final section in _sections) {
      final here = all.where((fact) => _sectionOf(fact) == section).toList();
      if (here.isNotEmpty) (parts[word('sections.$section')] ??= []).addAll(here);
    }

    return RowPanel(
      title: word('title'),
      about: word('subtitle'),
      beside: all.isEmpty
          ? null
          : Text(words.count(all.length), style: FigureSize.head.style(context)),
      children: [
        if (isWithheld) const RegionNotes(isWithheld: true),
        if (all.isEmpty && !isWithheld) EntryRow(name: word('none')),
        for (final (at, MapEntry(key: name, value: facts)) in parts.entries.indexed)
          FoldRow(
            isOpen: isOpen && at == 0,
            name: name,
            figureText: words.count(facts.length),
            within: (_) =>
                ShortList([for (final fact in facts) _Fact(fact, words: words, desk: desk)]),
          ),
        if (missing.isNotEmpty)
          FoldRow(
            isOpen: isOpen,
            name: word('missing'),
            figureText: words.count(missing.length),
            about: word('missingNote'),
            within: (_) => SaidLines(missing, isInTheWay: true),
          ),
        FoldRow(
          isOpen: isQuestionOpen,
          name: words('session.tabs.question'),
          about: words.strings('strategy.phone.room.asAsked'),
          within: (_) => DecisionContent(desk: desk, version: mapOrNull(one['version'])),
        ),
      ],
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact(this.fact, {required this.words, required this.desk});

  final Json fact;
  final BoardWords words;
  final BoardDesk desk;

  @override
  Widget build(BuildContext context) {
    final open = desk.tap(context, fact['link'] as String?);

    return EntryRow(
      name: asSaid(words.strings, words.said(fact['said']) ?? ''),
      about:
          daysTold(
            words.strings,
            fact['on'] ??
                (fact['from'] == null && fact['to'] == null
                    ? null
                    : {'start': fact['from'] ?? fact['to'], 'end': fact['to'] ?? fact['from']}),
          ) ??
          words('facts.noDays'),
      beneath: Wrap(
        spacing: Space.three,
        runSpacing: Space.one,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [StandingChip('${fact['standing']}'), ?_value(context)],
      ),
      goesOn: open != null,
      onTap: open,
    );
  }

  Widget? _value(BuildContext context) {
    if (mapOrNull(fact['figure']) case final figure?) {
      return FactValue({
        'figure': {'metric': figure, 'kind': figure['currency'] == null ? 'count' : 'money'},
      });
    }
    final more = mapOf(fact['more']);
    final amount = fact['section'] == 'money'
        ? amountSaid(words.strings, more['base'], more['currency'])
        : null;
    if (amount != null) return Text(words('facts.likely', {'amount': amount}));

    // What was told in words says all of itself in its name.
    return fact['is_known'] == true ? null : Text(words('facts.unknown'));
  }
}

/// The meeting itself: who called it and why, what a model made of it in words, and whether it was of use.
class AboutSession extends StatelessWidget {
  const AboutSession(this.one, {super.key, required this.desk});

  final Json one;
  final BoardDesk desk;

  static const _marksInOrder = ['useful', 'incomplete', 'irrelevant', 'wrong'];

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final isHeard = one['state'] == 'heard';
    final hasResult = isHeard && mapOrNull(one['result']) != null;

    return RowPanel(
      title: words('session.about'),
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: Pairs([
            (words('session.because'), words.named(one['because_name'])),
            (
              words('session.called'),
              words('session.calledBy', {
                'who': words.person(one['called_by']) ?? words('decision.byTheCenter'),
                'when': words.moment(one['called_at']) ?? '',
              }),
            ),
            if (isHeard)
              (words('session.finished'), words.moment(one['finished_at']) ?? words.notKnown)
            else
              (words('room.state'), words.named(one['state_name'])),
          ]),
        ),
        if (hasResult)
          FoldRow(
            name: words('words.title'),
            about: words('words.subtitle'),
            within: (_) => InWords(desk: desk, session: one),
          ),
        if (hasResult && one['result_withheld'] != true) _marks(context, words),
      ],
    );
  }

  /// What people made of it, one mark a person.
  Widget _marks(BuildContext context, BoardWords words) {
    String word(String key) => words('marks.$key');
    final marks = rowsOf(one['marks']);
    final mine = marks.where((mark) => mark['is_yours'] == true).firstOrNull;
    final id = idOf(one['id']);

    return FoldRow(
      name: word('title'),
      figureText: marks.isEmpty ? null : words.count(marks.length),
      about: marks.isEmpty ? word('none') : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ProseText(word('subtitle'), style: context.type.bodySmall),
          for (final mark in marks)
            EntryRow(
              name: mark['is_yours'] == true
                  ? word('you')
                  : words.person(mark['by']) ?? word('somebody'),
              about: words.line([word('of.${mark['mark']}'), words.day(mark['at'])]),
              lead: PointLight(switch (mark['mark']) {
                'useful' => context.hues.teal,
                'wrong' => context.hues.coral,
                _ => context.hues.amber,
              }),
              beneath: switch (mark['because']) {
                final String because when because.isNotEmpty => QuoteText(because),
                _ => null,
              },
            ),
          ActBar(
            firm: false,
            first: asksAbout(
              word(mine == null ? 'mark' : 'change'),
              title: word('mark'),
              said: word('marked'),
              held: {'mark': mine?['mark'], 'because': mine?['because']},
              asks: (_) => [
                FormAsk.choice('mark', word('what'), [
                  for (final mark in _marksInOrder) (mark, word('of.$mark'), null),
                ], required: true),
                FormAsk.words('because', word('because'), lines: 3),
              ],
              send: (sent) async {
                await desk.repository.judge(id, sent);

                return null;
              },
            ),
            others: [
              if (mine != null)
                doesAtOnce(
                  word('takeBack'),
                  word('takenBack'),
                  () => desk.repository.takeJudgingBack(id),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

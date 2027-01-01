/// What could be done about the sites, the channels and what is said of us, by priority. Every step is a
/// person's, a draft stays a draft, and nothing is published, sent or scheduled from here.
library;

import 'package:flutter/services.dart' show Clipboard, ClipboardData;
import 'package:material_ui/material_ui.dart';

import '../../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../../../core/formats.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/asking.dart';
import '../parts/former.dart';
import '../know/brands_drawn.dart' show leading;
import '../parts/law_link.dart';
import '../parts/lights.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'advice_drawn.dart';
import 'presence_words.dart';

class AdviceScreen extends StatefulWidget {
  const AdviceScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<AdviceScreen> createState() => _AdviceScreenState();
}

class _AdviceScreenState extends State<AdviceScreen> {
  late final _link = LinkStart(widget.at);

  /// A link asked for one site, until somebody asks for all of them.
  bool _isOfAll = false;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.presenceAdvice',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final reader = PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject);
      final start = _link.of(subject);
      final place = _isOfAll ? null : int.tryParse(start['place'] ?? '');
      String t(String key, [Map<String, Object?>? args]) =>
          presenceSays(context, 'advice.$key', args);

      return [
        CenterList(
          key: ValueKey(place),
          title: '',
          start: {'state': 'live', ...start},
          opening: Opening('state', value: 'live', all: 'all', said: t('live')),
          ask: (filters, page) => reader.repository.advice({
            // Asked for no state, the server leaves out what is over.
            'state': 'all',
            ...filters,
            if (place != null) 'place': '$place',
          }, page),
          filters: [
            FormAsk.choice(
              'state',
              presenceSays(context, 'state'),
              wordsOf(context, 'advice.', [
                'live',
                'proposed',
                'taken',
                'done',
                'dropped',
                'past',
                'all',
              ]),
            ),
            FormAsk.choice(
              'area',
              t('area'),
              wordsOf(context, 'advice.areas.', ['site', 'content', 'reputation']),
            ),
            FormAsk.choice('asks_the_law', t('law'), [('1', t('lawOnly'), null)]),
          ],
          none: (filters, {required isNarrowed}) =>
              place == null && filters.length == 1 && filters['state'] == 'live'
              ? t('none')
              : presenceSays(context, 'findings.noneSo'),
          // Advice comes of what was found on the sites and the channels, so that is where the reader goes on to.
          firstStep: (context) => switch (reader.tap(context, '/strategy/presence')) {
            final open? => WordLink.on(presenceSays(context, 'pages.presence'), onPressed: open),
            null => null,
          },
          isNarrowed: place != null,
          notes: (_) => [t('subtitle')],
          act: place == null
              ? null
              : Wrap(
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    // The space belongs to the words: how wide a wrap would like to be leaves its own spaces out.
                    Padding(
                      padding: const EdgeInsetsDirectional.only(end: Space.three),
                      child: Text(t('ofOneSite'), style: context.type.bodySmall),
                    ),
                    WordLink(t('ofAll'), onPressed: () => setState(() => _isOfAll = true)),
                  ],
                ),
          row: (one) => _row(context, reader, one),
          leads: (context, rows, about) => _pieces(context, reader, rows, about.line()),
        ),
      ];
    },
  );

  static VoidCallback? _open(BuildContext context, PresenceReader reader, Json one) =>
      reader.tap(context, '/strategy/presence-advice?advice=${one['id']}');

  /// The field of all that are here, the first nobody has taken up gripping into it, then what is under way and the rest by
  /// how much it weighs.
  Widget _pieces(BuildContext context, PresenceReader reader, List<Json> rows, Widget line) {
    if (rows.isEmpty) return line;
    List<Json> of(String state) => [
      for (final one in rows)
        if (stateOfAdvice(one) == state) one,
    ];
    final proposed = of('proposed');
    final first = proposed.firstOrNull;
    final taken = of('taken');
    final rest = [
      for (final one in rows)
        if (one != first && !taken.contains(one)) one,
    ];
    final priorities = {for (final one in rest) (shareOf(one['priority']) ?? 0).toInt()}.toList()
      ..sort();
    Widget panel(String title, List<Json> some) =>
        RowPanel(title: title, children: [for (final one in some) _row(context, reader, one)]);

    return Sides.led([
      leading(
        context,
        (grip) => AdviceField(rows, grip: grip, open: (one) => _open(context, reader, one)),
        first == null
            ? null
            : (grip) => BeginWith(
                first,
                grip: grip,
                isAsked: reader.mayPrepare,
                open: _open(context, reader, first),
              ),
      ),
      PartsBelow(spacing: Space.two, [
        line,
        if (taken.isNotEmpty)
          RowPanel(
            title: presenceSays(context, 'advice.taken'),
            children: [for (final one in taken) _row(context, reader, one, saysPriority: true)],
          ),
        for (final priority in priorities)
          panel(presenceSays(context, 'advice.priority', {'n': countOf(context, priority)}), [
            for (final one in rest)
              if (shareOf(one['priority']) == priority) one,
          ]),
      ]),
    ]);
  }

  /// What to do and what it takes. Whether somebody has taken it up is in the ball before it, and any other state in a word.
  /// Where the rows over it are not of one priority, each says its own.
  Widget _row(BuildContext context, PresenceReader reader, Json one, {bool saysPriority = false}) {
    final strings = Strings.of(context);
    final open = _open(context, reader, one);
    final isOver = !const {'proposed', 'taken'}.contains(stateOfAdvice(one));

    return EntryRow(
      lead: AdviceMark(one),
      name: _said(strings, one),
      about: beside(strings, [
        if (isOver) codedOf(strings, one['state']),
        if (saysPriority)
          presenceSays(context, 'advice.priority', {'n': countOf(context, one['priority'])}),
        saysPriority || isOver
            ? amidLine(codedOf(strings, one['effort']))
            : codedOf(strings, one['effort']),
        if (one['asks_the_law'] == true) amidLine(presenceSays(context, 'asksLaw')),
        namesOf(context, calledOf(strings, one['offers'], one['called'])),
      ]),
      goesOn: open != null,
      onTap: open,
    );
  }
}

/// One piece of advice: why, what is supposed to come of it, how somebody would see whether it did, its steps,
/// its draft, and the work that came of it.
class OneAdviceScreen extends StatelessWidget {
  const OneAdviceScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.presenceAdvice',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final reader = PresenceReader(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.oneAdvice(id),
          builder: (context, answer) {
            final one = mapOf(answer['data']);

            return Sides.led([
              leading(
                context,
                (grip) => _head(context, reader, one, grip),
                (grip) => _steps(context, reader, one, grip),
              ),
              _aim(context, reader, one, mapOf(answer['meta'])['called']),
              _work(context, reader, one),
              _draft(context, reader, mapOrNull(one['draft'])),
              ..._behind(context, reader, one),
              if (one['asks_the_law'] == true || one['law_link'] != null)
                LawQuestion(
                  link: one['law_link'] as String?,
                  reader: reader,
                  keep: reader.mayPrepare
                      ? (link) => reader.repository.keepLaw('advice', id, link)
                      : null,
                ),
            ]);
          },
        ),
      ];
    },
  );

  static const _way = ['proposed', 'taken', 'done'];

  /// What to do, how far it has come, and why.
  Widget _head(BuildContext context, PresenceReader reader, Json one, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'advice.$key', args);
    final at = _way.indexOf(stateOfAdvice(one));

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          Text(
            beside(strings, [
              t('priority', {'n': countOf(context, one['priority'])}),
              amidLine(codedOf(strings, one['effort'])),
            ]),
            style: context.type.titleSmall,
          ),
          Semantics(
            header: true,
            child: LargeSentence(
              sentenceOf(strings, one['said']) ?? strings('strategy.parts.notKnown'),
              style: context.type.headlineSmall,
            ),
          ),
          if (at < 0)
            codedChip(context, one['state'], signalOfState)
          else
            AdviceWay(
              [
                for (final (index, step) in _way.indexed)
                  index == at ? codedOf(strings, one['state']) ?? t(step) : t(step),
              ],
              at: at,
              area: one['area'],
            ),
          DecidedNote(one),
          if (one['because'] case final String why) QuoteText(why),
          FormerAnswers(one['answered_before']),
          // What is read has the whole width; the one short line alone keeps clear of what grips into it.
          if (mapOrNull(one['confidence']) case final sure?) ...[
            SaidLines(one['why'], title: t('why')),
            AboveGrip(grip, child: ConfidenceNote(sure)),
          ] else
            AboveGrip(grip, isRead: true, child: SaidLines(one['why'], title: t('why'))),
        ]),
      ),
    );
  }

  Widget _answer(BuildContext context, PresenceReader reader, Json one) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'advice.$key');
    PageAct take(String label) => _move(context, reader, 'taken', label, 'isTaken');
    final drop = actAsking(
      t('drop'),
      title: t('dropTitle'),
      about: sentenceOf(strings, one['said']),
      done: t('isDropped'),
      danger: true,
      asks: (_) => [reasonAsked(strings)],
      send: (said) async {
        await reader.repository.moveAdvice(id, 'dropped', because: '${said['because']}');

        return null;
      },
    );

    return switch (stateOfAdvice(one)) {
      'proposed' => ActBar(first: take('take'), others: [drop]),
      'taken' => ActBar(first: _move(context, reader, 'done', 'doneAct', 'isDone'), others: [drop]),
      'done' || 'dropped' => ActBar(firm: false, first: take('takeAgain')),
      _ => const SizedBox.shrink(),
    };
  }

  PageAct _move(BuildContext context, PresenceReader reader, String to, String label, String done) {
    final said = presenceSays(context, 'advice.$done');

    return PageAct(presenceSays(context, 'advice.$label'), (_) async {
      await reader.repository.moveAdvice(id, to);

      return said;
    });
  }

  /// The steps one after the other, with the answer under them. On the signal while it is open and this reader may move it.
  Widget _steps(BuildContext context, PresenceReader reader, Json one, Cuts? grip) {
    final strings = Strings.of(context);
    final isLive = const {'proposed', 'taken'}.contains(stateOfAdvice(one));

    return Tile(
      rank: isLive && reader.mayPrepare ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(
            grip,
            child: Text(presenceSays(context, 'advice.steps'), style: context.type.titleSmall),
          ),
          for (final (at, step) in sentencesOf(strings, one['steps']).indexed)
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.three,
              children: [
                Text(countOf(context, at + 1), style: context.type.headlineSmall),
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.only(top: Space.one),
                    child: ProseText(step, style: context.type.titleMedium),
                  ),
                ),
              ],
            ),
          if (reader.mayPrepare) _answer(context, reader, one),
        ]),
      ),
    );
  }

  /// What is supposed to come of it, how somebody would see whether it did, and what it is about.
  Widget _aim(BuildContext context, PresenceReader reader, Json one, Object? called) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'advice.$key');
    final place = mapOrNull(one['place']);
    final host = isolated('${place?['host'] ?? ''}');
    final open = place == null
        ? null
        : reader.tap(
            context,
            place['kind'] == 'site'
                ? '/strategy/presence/${place['id']}'
                : '/strategy/channels?channel=${place['id']}',
          );
    final effect = sentenceOf(strings, one['supposed_effect']);

    return Tile(
      title: t('effect'),
      about: t('effectNote'),
      child: PartsBelow(spacing: Space.three, [
        if (effect != null) ProseText(effect, style: context.type.titleMedium),
        Pairs([
          if (sentenceOf(strings, one['how_to_measure']) case final how?) (t('measure'), how),
          if (namesOf(context, calledOf(strings, one['offers'], called)) case final names?)
            (t('products'), names),
          if (place != null && open == null) (t('for'), host),
        ]),
        if (open != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on('${t('for')}: $host', onPressed: open),
          ),
      ]),
    );
  }

  /// The text that could be said. It is written, worded and copied here, and goes nowhere by itself.
  Widget _draft(BuildContext context, PresenceReader reader, Json? draft) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'advice.$key', args);
    final text = '${draft?['text'] ?? ''}';
    final language = languageName(strings, draft?['language']) ?? '';
    final by = draft == null
        ? null
        : draft['person'] != null && mapOf(draft['by'])['value'] == 'person'
        ? t('byPerson', {'name': isolated('${draft['person']}'), 'language': language})
        : t('by', {'who': codedOf(strings, draft['by']), 'language': language});
    final languages = FormAsk.choice('language', t('language'), [
      ('ar', t('arabic'), null),
      ('en', t('english'), null),
    ], required: true);
    final chosen = {'language': draft?['language'] ?? (strings.isArabic ? 'ar' : 'en')};
    final copied = t('copied');
    final acts = [
      if (draft != null)
        PageAct.taking(t('copy'), (_) async {
          await Clipboard.setData(ClipboardData(text: text));

          return copied;
        }),
      if (reader.mayPrepare)
        actAsking(
          t(draft == null ? 'write' : 'edit'),
          done: t('written'),
          action: strings('app.save'),
          held: {...chosen, 'text': text},
          asks: (_) => [languages, FormAsk.words('text', t('text'), required: true, lines: 8)],
          send: (said) async {
            await reader.repository.keepDraft(
              id,
              text: '${said['text']}',
              language: '${said['language']}',
            );

            return null;
          },
        ),
      if (reader.mayWord)
        actAsking(
          t('word'),
          body: t('wordBody'),
          done: t('worded'),
          held: chosen,
          asks: (_) => [languages],
          send: (said) async {
            await reader.repository.wordDraft(id, '${said['language']}');

            return null;
          },
        ),
    ];

    return Tile(
      title: t('draft'),
      about: t('draftSubtitle'),
      child: PartsBelow(spacing: 8, [
        if (draft == null)
          ProseText(t('noDraft'))
        else ...[
          Directionality(
            textDirection: draft['language'] == 'ar' ? TextDirection.rtl : TextDirection.ltr,
            child: SelectableText(text),
          ),
          ProseText(by!, style: Theme.of(context).textTheme.bodySmall),
        ],
        if (acts.isNotEmpty) ActBar(firm: false, first: acts.first, others: acts.skip(1).toList()),
      ]),
    );
  }

  List<Widget> _behind(BuildContext context, PresenceReader reader, Json one) {
    String t(String key) => presenceSays(context, 'advice.$key');
    final findings = rowsOf(one['findings']);
    final mention = one['mention_id'] == null
        ? null
        : reader.tap(context, '/strategy/reputation?mention=${one['mention_id']}');

    return [
      if (findings.isNotEmpty || mention != null)
        RowPanel(
          title: t('findings'),
          children: [
            for (final row in findings)
              if (reader.tap(context, row['link'] as String?) case final open)
                EntryRow(
                  lead: PointLight(hueOfGravity(row['severity'], context.hues)),
                  name: _said(Strings.of(context), row),
                  about: beside(Strings.of(context), [
                    presenceSays(context, 'severities.${row['severity']}'),
                    codedOf(Strings.of(context), row['nature']),
                    if (mapOf(row['state'])['value'] != 'open')
                      codedOf(Strings.of(context), row['state']),
                    if (row['asks_the_law'] == true) amidLine(presenceSays(context, 'asksLaw')),
                    row['first_seen_on'] == row['last_seen_on']
                        ? presenceSays(context, 'seenOnce', {
                            'day': dayOf(context, row['first_seen_on']),
                          })
                        : presenceSays(context, 'seen', {
                            'first': dayOf(context, row['first_seen_on']),
                            'last': dayOf(context, row['last_seen_on']),
                          }),
                  ]),
                  goesOn: open != null,
                  onTap: open,
                ),
            if (mention != null) EntryRow(name: t('toMention'), goesOn: true, onTap: mention),
          ],
        ),
    ];
  }

  Widget _work(BuildContext context, PresenceReader reader, Json one) {
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'advice.$key', args);
    final isLive = const {'proposed', 'taken'}.contains(mapOf(one['state'])['value']);

    final tasks = rowsOf(one['tasks']);

    return RowPanel(
      title: t('work'),
      foot: reader.mayPrepare && isLive
          ? ActBar(
              firm: false,
              first: PageAct.asking(t('give'), (page) async {
                final people = await reader.repository.people(id);
                if (page.mounted) await _give(page, reader, people).form!(page);
              }),
            )
          : null,
      children: [
        if (tasks.isEmpty) ProseText(t('noWork')),
        for (final task in tasks)
          if (reader.tap(context, '/legal/inbox?task=${task['id']}') case final open)
            EntryRow(
              name: isolated('${task['title']}'),
              about: beside(Strings.of(context), [
                task['assigned_to'] == null
                    ? t('unheld')
                    : t('holds', {'name': isolated('${task['assigned_to']}')}),
                if (dayInRow(context, task['target_on']) case final day?) t('due', {'day': day}),
              ]),
              goesOn: open != null,
              onTap: open,
            ),
      ],
    );
  }

  PageAct _give(BuildContext context, PresenceReader reader, List<Json> people) {
    String t(String key) => presenceSays(context, 'advice.$key');

    return actAsking(
      t('give'),
      title: t('giveTitle'),
      done: t('given'),
      asks: (_) => [
        FormAsk.choice('assigned_to', t('givenTo'), [
          for (final person in people) ('${person['id']}', calledApart(person), null),
        ], hint: t('nobody')),
        FormAsk.day('until', t('until'), from: Formats.toBusiness(DateTime.now())),
      ],
      send: (said) async {
        await reader.repository.openTask(id, {
          if (said['assigned_to'] != null) 'assigned_to': int.parse('${said['assigned_to']}'),
          'until': ?said['until'],
        });

        return null;
      },
    );
  }
}

/// A sentence as the name of a row: its figures keep their order in an Arabic one.
String _said(Strings strings, Json one) {
  final said = sentenceOf(strings, one['said']) ?? '';

  return strings.isArabic ? isolateFiguresInProse(said) : said;
}

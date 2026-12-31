/// What could be done about the sites, the channels and what is said of us, by priority. Every step is a
/// person's, a draft stays a draft, and nothing is published, sent or scheduled from here.
library;

import 'package:flutter/services.dart' show Clipboard, ClipboardData;
import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/asking.dart';
import '../parts/former.dart';
import '../parts/law_link.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'finding_pieces.dart';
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
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final reader = PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject);
      final start = _link.of(subject);
      final place = _isOfAll ? null : int.tryParse(start['place'] ?? '');
      String t(String key, [Map<String, Object?>? args]) =>
          presenceSays(context, 'advice.$key', args);

      return [
        ListNote(t('subtitle')),
        if (place != null)
          NoteBox(
            lines: [t('ofOneSite')],
            action: LinkLine(t('ofAll'), () => setState(() => _isOfAll = true)),
          ),
        CenterList(
          key: ValueKey(place),
          title: t('title'),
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
          row: (one) => RowTile(
            title: sentenceOf(strings, one['said']) ?? '',
            chips: [codedChip(context, one['state'], signalOfState)],
            lines: [
              '${t('priority', {'n': countOf(context, one['priority'])})}. '
                  '${t('effort', {'effort': codedOf(strings, one['effort'])})}',
              sentenceOf(strings, one['supposed_effect']),
              if (one['asks_the_law'] == true) presenceSays(context, 'asksLaw'),
              ?namesOf(context, calledOf(strings, one['offers'], one['called'])),
            ],
            onTap: reader.tap(context, '/strategy/presence-advice?advice=${one['id']}'),
          ),
        ),
      ];
    },
  );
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
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final reader = PresenceReader(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.oneAdvice(id),
          builder: (context, answer) {
            final one = mapOf(answer['data']);

            return PartsBelow([
              _head(context, reader, one),
              _steps(context, reader, one, mapOf(answer['meta'])['called']),
              if (one['asks_the_law'] == true || one['law_link'] != null)
                LawQuestion(
                  link: one['law_link'] as String?,
                  reader: reader,
                  keep: reader.mayPrepare
                      ? (link) => reader.repository.keepLaw('advice', id, link)
                      : null,
                ),
              _draft(context, reader, mapOrNull(one['draft'])),
              ..._behind(context, reader, one),
              _work(context, reader, one),
            ]);
          },
        ),
      ];
    },
  );

  Widget _head(BuildContext context, PresenceReader reader, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'advice.$key', args);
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

    return SectionCard(
      child: PartsBelow(spacing: 8, [
        Semantics(
          header: true,
          child: ProseText(
            sentenceOf(strings, one['said']) ?? strings('strategy.parts.notKnown'),
            style: Theme.of(context).textTheme.titleMedium,
          ),
        ),
        Wrap(children: [codedChip(context, one['state'], signalOfState)]),
        ProseText(t('priority', {'n': countOf(context, one['priority'])})),
        DecidedNote(one),
        if (one['because'] case final String why) QuoteText(why),
        FormerAnswers(one['answered_before']),
        SaidLines(one['why'], title: t('why')),
        if (mapOrNull(one['confidence']) case final sure?) ConfidenceNote(sure),
        if (reader.mayPrepare)
          switch (mapOf(one['state'])['value']) {
            'proposed' => ActBar(first: take('take'), others: [drop]),
            'taken' => ActBar(
              first: _move(context, reader, 'done', 'doneAct', 'isDone'),
              others: [drop],
            ),
            'done' || 'dropped' => ActBar(firm: false, first: take('takeAgain')),
            _ => const SizedBox.shrink(),
          },
      ]),
    );
  }

  PageAct _move(BuildContext context, PresenceReader reader, String to, String label, String done) {
    final said = presenceSays(context, 'advice.$done');

    return PageAct(presenceSays(context, 'advice.$label'), (_) async {
      await reader.repository.moveAdvice(id, to);

      return said;
    });
  }

  Widget _steps(BuildContext context, PresenceReader reader, Json one, Object? called) {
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

    return SectionCard(
      title: t('steps'),
      child: PartsBelow(spacing: 8, [
        for (final (at, step) in sentencesOf(strings, one['steps']).indexed)
          ProseText('${isolated('${at + 1}.')} $step'),
        Facts([(t('effect'), sentenceOf(strings, one['supposed_effect']))]),
        ProseText(t('effectNote'), style: Theme.of(context).textTheme.bodySmall),
        Facts([
          (t('effortIs'), codedOf(strings, one['effort'])),
          (t('measure'), sentenceOf(strings, one['how_to_measure'])),
          (t('products'), namesOf(context, calledOf(strings, one['offers'], called))),
          if (open == null && place != null) (t('for'), host),
        ]),
        if (open != null) LinkLine('${t('for')}: $host', open),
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

    return SectionCard(
      title: t('draft'),
      subtitle: t('draftSubtitle'),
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
      if (findings.isNotEmpty)
        RowsCard(
          title: t('findings'),
          most: 5,
          rows: [for (final row in findings) findingTile(context, reader, row)],
        ),
      if (mention != null) LinkLine(t('toMention'), mention),
    ];
  }

  Widget _work(BuildContext context, PresenceReader reader, Json one) {
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'advice.$key', args);
    final isLive = const {'proposed', 'taken'}.contains(mapOf(one['state'])['value']);

    return RowsCard(
      title: t('work'),
      empty: t('noWork'),
      rows: [
        for (final task in rowsOf(one['tasks']))
          RowTile(
            title: isolated('${task['title']}'),
            lines: [
              task['assigned_to'] == null
                  ? t('unheld')
                  : t('holds', {'name': isolated('${task['assigned_to']}')}),
              if (dayOf(context, task['target_on']) case final day?) t('due', {'day': day}),
            ],
            onTap: reader.tap(context, '/legal/inbox?task=${task['id']}'),
          ),
      ],
      foot: [
        if (reader.mayPrepare && isLive)
          Padding(
            padding: const EdgeInsets.all(16),
            child: ActBar(
              firm: false,
              first: PageAct.asking(t('give'), (page) async {
                final people = await reader.repository.people(id);
                if (page.mounted) await _give(page, reader, people).form!(page);
              }),
            ),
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

/// The statements that were found and wait, those that contradict one another, and one of them opened.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/countries.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import 'know_parts.dart';
import 'know_words.dart';
import 'profile_parts.dart' show papersFor;
import 'statement_form.dart';

/// Where a statement comes from, by whom and when, on one line.
String _from(KnowDesk desk, Json fact, Object? day) => desk.words.together([
  desk.words.nameOf('origins', fact['origin']),
  if (mapOf(fact['stated_by'])['name'] case final String name) isolated(name),
  if (day is String) Formats(desk.strings.locale.languageCode).date(day),
]);

/// The statements, those that wait first.
class FactList extends StatelessWidget {
  const FactList({super.key, required this.desk, this.start = const {}});

  final KnowDesk desk;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    final words = desk.words;
    final formats = formatsOf(context);
    String t(String key) => strings('strategy.know.waiting.$key');

    return Chosen(
      desk: desk,
      register: 'facts',
      builder: (context, head, ticked) => CenterList(
        title: strings('strategy.know.phone.statements'),
        ask: (filters, page) =>
            desk.repository.list('facts', {...filters, 'state': filters['state'] ?? 'all'}, page),
        // What waits is what somebody comes for. All of them are there once that is taken away.
        start: {'state': 'proposed', ...start},
        opening: Opening(
          'state',
          value: 'proposed',
          said: words.nameOf('fact_states', 'proposed') ?? '',
        ),
        filters: [
          FormAsk.choice('state', t('state'), [
            ...words.optionsOf('fact_states'),
            ('conflicts', t('conflicts'), null),
          ]),
          FormAsk.choice('section', t('section'), [
            for (final one in words.optionsOf('sections'))
              if (writtenSections.contains(one.$1)) one,
          ]),
          FormAsk.choice('origin', t('origin'), words.optionsOf('origins')),
        ],
        none: (filters, {required isNarrowed}) => t(
          filters['state'] == 'conflicts'
              ? 'noConflicts'
              : filters['state'] == 'proposed' && filters.length == 1
              ? 'nothing'
              : 'noneSo',
        ),
        head: (rows, filters) =>
            filters['state'] == 'conflicts' ? const SizedBox.shrink() : head(rows),
        together: (rows, filters) =>
            filters['state'] == 'conflicts' ? ConflictPairs(rows, desk: desk) : null,
        row: (one) {
          final said = words.of(one);

          return ticked(
            one,
            RowTile(
              title: said.text ?? strings('strategy.parts.notKnown'),
              chips: [
                StandingChip(one['is_disputed'] == true ? 'conflicting' : '${one['standing']}'),
                if (one['state'] != 'proposed')
                  StateChip(
                    words.nameOf('fact_states', one['state']) ?? '',
                    signalOfRow(one['state']),
                  ),
              ],
              lines: [
                said.title,
                words.together([...said.notes, sentenceOf(strings, one['found_as'])]),
                if (one['last_found_on'] case final String day)
                  strings('strategy.know.says.foundOn', {'day': formats.date(day)}),
              ],
              onTap: () => desk.open(
                context,
                FactScreen(auth: desk.auth, filters: desk.filters, id: idOf(one['id'])),
              ),
            ),
          );
        },
      ),
    );
  }
}

/// Each matter on which sources disagree, with what each of them says.
class ConflictPairs extends StatelessWidget {
  const ConflictPairs(this.facts, {super.key, required this.desk});

  final List<Json> facts;
  final KnowDesk desk;

  /// What waits is confirmed; where what holds is right, the others are refused.
  static Future<void> _isRight(KnowDesk desk, List<Json> sides, Json side) =>
      side['state'] == 'proposed'
      ? desk.repository.decide('facts', [idOf(side['id'])], isSo: true)
      : desk.repository.decide('facts', [
          for (final one in sides)
            if (one['state'] == 'proposed') idOf(one['id']),
        ], isSo: false);

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    final words = desk.words;
    final theme = Theme.of(context);
    String t(String key) => strings('strategy.know.conflicts.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final sides in sidesOf(facts)) ...[
          const Divider(),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 4),
            child: Semantics(
              header: true,
              child: ProseText(words.of(sides.first).title, style: theme.textTheme.titleMedium),
            ),
          ),
          for (final side in sides)
            if (words.of(side) case final said)
              RowTile(
                title: said.text ?? strings('strategy.parts.notKnown'),
                chips: [
                  StandingChip('${side['standing']}'),
                  StateChip(
                    words.nameOf('fact_states', side['state']) ?? '',
                    signalOfRow(side['state']),
                  ),
                ],
                lines: [
                  ...said.notes,
                  _from(desk, side, side['last_found_on']),
                  sentenceOf(strings, side['found_as']),
                ],
                children: [
                  LinkLine(
                    strings('strategy.parts.evidence.open'),
                    () => showEvidence(
                      context,
                      what: said.text ?? said.title,
                      load: () async =>
                          mapOf((await desk.repository.one('facts', idOf(side['id'])))['evidence']),
                    ),
                  ),
                  LinkLine(
                    t('open'),
                    () => desk.open(
                      context,
                      FactScreen(auth: desk.auth, filters: desk.filters, id: idOf(side['id'])),
                    ),
                  ),
                  if (words.mayWrite)
                    ActBar(
                      firm: false,
                      first: PageAct(t('right'), (_) async {
                        await _isRight(desk, sides, side);

                        return t('decided');
                      }),
                    ),
                ],
              ),
        ],
      ],
    );
  }
}

/// One statement: what it rests on, what was said in its place before, and what can be done with it.
class FactScreen extends StatefulWidget {
  const FactScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  State<FactScreen> createState() => _FactScreenState();
}

class _FactScreenState extends State<FactScreen> {
  /// What took its place is the one to read once it was corrected.
  late int _id = widget.id;

  Future<void> _correct(BuildContext context, KnowDesk desk, Json one) async {
    final papers = await papersFor(desk);
    if (!context.mounted) return;
    final said = await askStatement(
      context,
      StatementForm.correcting(desk.words, one, papers: papers),
      send: desk.repository.say,
    );
    if (said == null || !context.mounted) return;
    final words = desk.strings('strategy.know.form.corrected');
    if (said['id'] case final int id when id != _id) {
      sayDone(context, words);
      setState(() => _id = id);
    } else {
      await settledOn(context, words);
    }
  }

  Future<void> _ask(BuildContext context, KnowDesk desk) async {
    String t(String key) => desk.strings('strategy.know.fact.$key');
    final asked = await showSheet<Json>(
      context,
      FormSheet(
        title: t('askTitle'),
        body: t('askBody'),
        action: t('askAct'),
        asks: (_) => [
          FormAsk.words('text', t('askText'), required: true, lines: 3),
          FormAsk.day('target_on', t('askUntil')),
        ],
        send: (answers) => desk.repository.askAbout(
          _id,
          text: '${answers['text']}'.trim(),
          until: answers['target_on'] as String?,
        ),
      ),
    );
    if (asked != null && context.mounted) await settledOn(context, t('asked'));
  }

  Widget _acts(KnowDesk desk, Json one) {
    final strings = desk.strings;
    String t(String key) => strings('strategy.know.fact.$key');
    final state = one['state'];
    final section = '${one['section']}';
    final done = strings('strategy.parts.decision.done');
    if (!desk.words.mayWrite) return const SizedBox.shrink();

    final others = [
      if (state == 'proposed')
        PageAct.asking(
          strings('strategy.know.decide.refuse'),
          (context) => askWhy(
            context,
            title: strings('strategy.know.decide.refuse'),
            body: t('refuseBody'),
            send: (because) =>
                desk.repository.decide('facts', [_id], isSo: false, because: because),
          ),
        ),
      if (state == 'confirmed' && section != 'offers' && !neverOutside.contains(section))
        PageAct(t(one['is_public'] == true ? 'closePublic' : 'openPublic'), (_) async {
          await desk.repository.setPublic(_id, isPublic: one['is_public'] != true);

          return done;
        }),
      if (state == 'confirmed' || state == 'proposed')
        PageAct.asking(t('ask'), (context) => _ask(context, desk)),
      if (state == 'confirmed')
        PageAct.asking(
          t('withdraw'),
          (context) => askWhy(
            context,
            title: t('withdraw'),
            body: t('withdrawBody'),
            send: (because) => desk.repository.withdraw(_id, because),
          ),
        ),
    ];
    final first = state == 'proposed'
        ? PageAct(strings('strategy.know.decide.confirm'), (_) async {
            await desk.repository.decide('facts', [_id], isSo: true);

            return done;
          })
        : state == 'confirmed' && writtenSections.contains(section)
        ? PageAct.asking(t('correct'), (context) => _correct(context, desk, one))
        : null;

    return first == null && others.isEmpty
        ? const SizedBox.shrink()
        : ActBar(first: first, others: others);
  }

  List<Widget> _record(BuildContext context, KnowDesk desk, Json one) {
    final strings = desk.strings;
    final words = desk.words;
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => strings('strategy.know.fact.$key', args);
    String? day(Object? on) => on is String ? formats.date(on) : null;
    final said = words.of(one);

    return [
      RecordHead(
        name: said.text ?? strings('strategy.parts.notKnown'),
        about: said.title,
        chips: [
          StateChip(words.nameOf('fact_states', one['state']) ?? '', signalOfRow(one['state'])),
          StandingChip(one['is_disputed'] == true ? 'conflicting' : '${one['standing']}'),
        ],
        why: one['found_as'],
        children: [
          if (one['is_disputed'] == true) NoteBox(tone: Urgency.warning, lines: [t('disputed')]),
          _acts(desk, one),
        ],
      ),
      FactsCard(
        title: t('about'),
        facts: [
          for (final note in said.notes) (t('also'), note),
          (t('origin'), words.nameOf('origins', one['origin'])),
          (t('statedBy'), mapOf(one['stated_by'])['name'] as String?),
          (t('saidOn'), day(one['said_on'])),
          if (one['last_found_on'] != one['said_on']) (t('foundAgain'), day(one['last_found_on'])),
          (t('decided'), words.byAndAt(one['decided_by'], one['decided_at'])),
          (t('because'), one['because'] as String?),
          (t('market'), countryName(strings, one['market'])),
          (t('language'), languageName(strings, one['language'])),
          (
            t('public'),
            t(
              one['is_public'] == true
                  ? 'isPublic'
                  : neverOutside.contains(one['section'])
                  ? 'neverPublic'
                  : 'isNotPublic',
            ),
          ),
        ],
      ),
      if (rowsOf(one['tasks']) case final tasks when tasks.isNotEmpty)
        RowsCard(
          title: t('tasks'),
          rows: [
            for (final task in tasks)
              RowTile(
                title: '${task['title'] ?? ''}',
                lines: [
                  task['assigned_to'] == null
                      ? t('taskOfNobody')
                      : t('taskOf', {'name': isolated('${task['assigned_to']}')}),
                  if (day(task['target_on']) case final until?) t('taskUntil', {'day': until}),
                ],
                onTap: desk.tap(context, '/legal/inbox?task=${task['id']}'),
              ),
          ],
        ),
      SectionCard(
        title: strings('strategy.parts.evidence.open'),
        child: EvidenceList(mapOrNull(one['evidence'])),
      ),
      if (rowsOf(one['history']) case final before when before.isNotEmpty)
        RowsCard(
          title: t('history'),
          note: t('historyNote'),
          most: 5,
          rows: [
            for (final fact in before)
              RowTile(
                title: words.of(fact).text ?? strings('strategy.parts.notKnown'),
                chips: [
                  StateChip(
                    words.nameOf('fact_states', fact['state']) ?? '',
                    signalOfRow(fact['state']),
                  ),
                ],
                lines: [_from(desk, fact, fact['said_on'])],
                children: [if (fact['because'] case final String why) QuoteText(why)],
                onTap: () => setState(() => _id = idOf(fact['id'])),
              ),
          ],
        ),
    ];
  }

  @override
  Widget build(BuildContext context) => KnowPage(
    page: 'strategy.knowledge',
    auth: widget.auth,
    filters: widget.filters,
    parts: (context, desk) => [
      RecordSection(
        key: ValueKey(_id),
        load: () => desk.repository.one('facts', _id),
        builder: (context, one) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: _record(context, desk, one),
        ),
      ),
    ],
  );
}

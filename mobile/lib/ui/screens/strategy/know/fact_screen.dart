/// The statements that were found and wait, those that contradict one another, and one of them opened.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/countries.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/charts.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../parts/words.dart';
import 'brands_drawn.dart' show FirstAsked, leading, phoneSays;
import 'know_parts.dart';
import 'know_words.dart';
import 'known_drawn.dart';
import 'profile_parts.dart' show papersFor;
import 'statement_form.dart';

/// Where a statement comes from, by whom and when, on one line.
String _from(KnowDesk desk, Json fact, Object? day) => desk.words.together([
  desk.words.nameOf('origins', fact['origin']),
  if (mapOf(fact['stated_by'])['name'] case final String name) isolated(name),
  if (day is String) Formats(desk.strings.locale.languageCode).date(day),
]);

/// A sentence taken into a line: it begins small there, and the line goes on without its full stop.
String _amid(String? sentence) => amidLine(sentence).replaceFirst(RegExp(r'\.$'), '');

/// The statements, those that wait first.
class FactList extends StatefulWidget {
  const FactList({super.key, required this.desk, this.start = const {}});

  final KnowDesk desk;
  final Map<String, String> start;

  @override
  State<FactList> createState() => _FactListState();
}

class _FactListState extends State<FactList> {
  /// Those of the first page that wait, for the one that is asked first is drawn of the same answer.
  List<Json> _waiting = const [];

  void _told(Json answer, Map<String, String> filters) {
    if (!mounted) return;
    setState(
      () => _waiting = [
        // Where sources disagree each matter asks for itself.
        if (filters['state'] != 'conflicts')
          for (final one in rowsOf(answer['data']))
            if (one['state'] == 'proposed') one,
      ],
    );
  }

  /// What tells it from its neighbours, and what is said under that: of a market the country, for each of
  /// them is sold in or is not; of everything else what it says.
  (String?, String?) _named(Json one) {
    final said = widget.desk.words.of(one);

    return one['section'] == 'markets' ? (said.title, said.text) : (said.text, said.title);
  }

  /// The same as a question asks it: a country alone is nothing to say yes to.
  String? _asked(Json one) => switch (_named(one)) {
    (final country?, final state?) when one['section'] == 'markets' =>
      '$country: ${amidLine(state)}',
    (final name, _) => name,
  };

  /// What it is about, by whose word, how it was found and when.
  String _about(Json one) => atStart(
    widget.desk.words.together([
      if (one['section'] != 'markets') _named(one).$2,
      ...widget.desk.words.of(one).notes,
      _restsOn(one),
    ]),
  );

  /// By whose word it stands, how it was found and when, as it goes on in a line.
  String _restsOn(Json one) {
    final (strings, words) = (widget.desk.strings, widget.desk.words);

    final how = _amid(sentenceOf(strings, one['found_as']));
    final day = switch (one['last_found_on']) {
      final String day => amidLine(
        strings('strategy.know.says.foundOn', {'day': formatsOf(context).dayInList(day)}),
      ),
      _ => null,
    };
    // A way of finding that takes sentences of its own comes last, or the day would read as a part of them.
    final isTold = how.contains('. ');

    return words.together([
      amidLine(
        words.nameOf('standings', one['is_disputed'] == true ? 'conflicting' : one['standing']),
      ),
      if (isTold) day,
      how,
      if (!isTold) day,
    ]);
  }

  /// The statements by the part of the profile they belong to. What most of a part rests on stands once under
  /// its name, and a row says it only where it rests on something else.
  Widget _byPart(List<Json> rows, Widget Function(Json row, Widget tile) ticked) {
    final words = widget.desk.words;
    final parts = <String, List<Json>>{};
    for (final one in rows) {
      parts.putIfAbsent('${one['section']}', () => []).add(one);
    }

    return PartsBelow(spacing: Space.two, [
      for (final MapEntry(key: part, value: all) in parts.entries)
        if (words.nameOf('sections', part) case final name)
          if (usualOf([for (final one in all) _restsOn(one)]) case final usual)
            RowPanel(
              title: name,
              about: usual == null ? null : atStart(usual),
              children: [for (final one in all) ticked(one, _row(one, under: name, usual: usual))],
            ),
    ]);
  }

  Widget _row(Json one, {String? under, String? usual}) {
    final desk = widget.desk;
    final words = desk.words;
    final (name, beside) = _named(one);
    final restsOn = _restsOn(one);
    final about = words.together([
      if (beside != under) beside,
      ...words.of(one).notes,
      if (restsOn != usual) restsOn,
    ]);

    return EntryRow(
      lead: Stone(
        one['is_disputed'] == true ? Word.open : wordOf(one['standing']),
        isSettled: one['state'] == 'confirmed',
      ),
      name: name ?? desk.strings('strategy.parts.notKnown'),
      state: one['state'] == 'proposed'
          ? null
          : NewsMark(
              words.nameOf('fact_states', one['state']) ?? '',
              news: one['state'] == 'confirmed' ? News.good : News.calm,
            ),
      about: about.isEmpty ? null : atStart(about),
      goesOn: true,
      onTap: () => desk.open(
        context,
        FactScreen(auth: desk.auth, filters: desk.filters, id: idOf(one['id'])),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => PartsBelow(spacing: Space.two, [
    if (_waiting.isNotEmpty && widget.desk.words.mayWrite)
      FirstAsked(
        desk: widget.desk,
        register: 'facts',
        asks: phoneSays(widget.desk.strings, 'waitsFacts'),
        name: _asked,
        about: _about,
        waiting: _waiting,
      ),
    _list(context),
  ]);

  Widget _list(BuildContext context) {
    final FactList(:desk, :start) = widget;
    final strings = desk.strings;
    final words = desk.words;
    String t(String key) => strings('strategy.know.waiting.$key');

    return Chosen(
      desk: desk,
      register: 'facts',
      builder: (context, head, ticked) => CenterList(
        title: strings('strategy.know.phone.statements'),
        ask: (filters, page) async {
          try {
            final answer = await desk.repository.list('facts', {
              ...filters,
              'state': filters['state'] ?? 'all',
            }, page);
            if (page == 1) _told(answer, filters);

            return answer;
          } on Exception {
            if (page == 1) _told(const {}, filters);
            rethrow;
          }
        },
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
        together: (rows, filters) => filters['state'] == 'conflicts'
            ? ConflictPairs(rows, desk: desk)
            : _byPart(rows, ticked),
        row: (one) => ticked(one, _row(one)),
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

    return PartsBelow(spacing: Space.two, [
      for (final (at, sides) in sidesOf(facts).indexed)
        Tile(
          // The first is asked; it leaves with its answer and the next stands here.
          rank: at == 0 && words.mayWrite ? Rank.signal : Rank.usual,
          title: words.of(sides.first).title,
          child: Builder(
            builder: (context) => PartsBelow(spacing: Space.three, [
              if (at == 0 && words.mayWrite)
                Text(phoneSays(strings, 'whichIsSo'), style: context.type.titleLarge),
              for (final side in sides) _side(context, sides, side),
            ]),
          ),
        ),
    ]);
  }

  /// What one source says of it, with the way to what it rests on and the word that settles the matter.
  Widget _side(BuildContext context, List<Json> sides, Json side) {
    final strings = desk.strings;
    final words = desk.words;
    final said = words.of(side);

    return PartsBelow(spacing: Space.one, [
      EntryRow(
        lead: Stone(wordOf(side['standing']), isSettled: side['state'] == 'confirmed'),
        name: said.text ?? strings('strategy.parts.notKnown'),
        state: NewsMark(
          words.nameOf('fact_states', side['state']) ?? '',
          news: side['state'] == 'confirmed' ? News.good : News.calm,
        ),
        about: words.together([
          words.nameOf('standings', side['standing']),
          ...said.notes,
          amidLine(_from(desk, side, side['last_found_on'])),
          _amid(sentenceOf(strings, side['found_as'])),
        ]),
      ),
      Wrap(
        spacing: Space.four,
        children: [
          WordLink.on(
            strings('strategy.parts.evidence.open'),
            onPressed: () => showEvidence(
              context,
              what: said.text ?? said.title,
              load: () async =>
                  mapOf((await desk.repository.one('facts', idOf(side['id'])))['evidence']),
            ),
          ),
          WordLink.on(
            strings('strategy.know.conflicts.open'),
            onPressed: () => desk.open(
              context,
              FactScreen(auth: desk.auth, filters: desk.filters, id: idOf(side['id'])),
            ),
          ),
        ],
      ),
      if (words.mayWrite)
        ActBar(
          first: PageAct(strings('strategy.know.conflicts.right'), (_) async {
            await _isRight(desk, sides, side);

            return strings('strategy.know.conflicts.decided');
          }),
        ),
    ]);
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
            about: desk.words.of(one).text,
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
            about: desk.words.of(one).text,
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

    final isAsked = one['state'] == 'proposed' && words.mayWrite;
    final facts = [
      for (final note in said.notes) (t('also'), note),
      (t('origin'), words.nameOf('origins', one['origin'])),
      (t('statedBy'), mapOf(one['stated_by'])['name'] as String?),
      (t('saidOn'), day(one['said_on'])),
      if (one['last_found_on'] != one['said_on']) (t('foundAgain'), day(one['last_found_on'])),
      (t('decided'), words.byAndAt(one['decided_by'], one['decided_at'])),
      (t('because'), one['because'] as String?),
      (t('market'), countryName(strings, one['market'])),
      (t('language'), languageName(strings, one['language'])),
    ];
    final known = [
      for (final (label, value) in facts)
        if (value != null && value.isNotEmpty) (label, value as Object),
    ];
    final before = rowsOf(one['history']);
    // Of one that holds no more, what stands in its place is the matter, and is read without a press.
    final isHeld = one['state'] == 'confirmed' || one['state'] == 'proposed';
    Widget others({required bool isUnderHead}) => FewRows(most: 5, isUnderHead: isUnderHead, [
      for (final fact in before)
        PartsBelow([
          EntryRow(
            lead: Stone(wordOf(fact['standing']), isSettled: fact['state'] == 'confirmed'),
            name: words.of(fact).text ?? strings('strategy.parts.notKnown'),
            state: NewsMark(words.nameOf('fact_states', fact['state']) ?? '', news: News.calm),
            about: _from(desk, fact, fact['said_on']),
            goesOn: true,
            onTap: () => setState(() => _id = idOf(fact['id'])),
          ),
          if (fact['because'] case final String why) QuoteText(why),
        ]),
    ]);
    Widget rests(Cuts? grip) => Tile(
      grip: grip,
      child: PartsBelow([
        BesideGrip(grip, child: Headline(strings('strategy.parts.evidence.open'))),
        EvidenceList(mapOrNull(one['evidence'])),
      ]),
    );

    return [
      leading(
        context,
        (grip) => Tile(
          rank: Rank.lead,
          grip: grip,
          title: said.title,
          child: Builder(
            builder: (context) => PartsBelow(spacing: Space.three, [
              MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.25,
                child: ProseText(
                  isolated(said.text ?? strings('strategy.parts.notKnown')),
                  style: context.type.headlineMedium,
                ),
              ),
              // Its state goes under whose word it is where both have no room beside each other.
              Wrap(
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                spacing: Space.four,
                runSpacing: Space.one,
                children: [
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: Space.two,
                    children: [
                      Stone(
                        one['is_disputed'] == true ? Word.open : wordOf(one['standing']),
                        size: const Size(22, 22),
                        isSettled: one['state'] == 'confirmed',
                      ),
                      Flexible(
                        child: Text(
                          words.nameOf(
                                'standings',
                                one['is_disputed'] == true ? 'conflicting' : one['standing'],
                              ) ??
                              '',
                          style: context.type.titleSmall,
                        ),
                      ),
                    ],
                  ),
                  NewsMark(
                    words.nameOf('fact_states', one['state']) ?? '',
                    news: switch (one['state']) {
                      'proposed' => News.watch,
                      'confirmed' => News.good,
                      _ => News.calm,
                    },
                  ),
                ],
              ),
              if (one['is_disputed'] == true) ProseText(t('disputed')),
              SaidLines(one['found_as'], title: strings('strategy.know.record.why')),
              if (!isAsked) _acts(desk, one),
              AboveGrip(
                grip,
                child: ProseText(_from(desk, one, one['said_on']), style: context.type.bodySmall),
              ),
            ]),
          ),
        ),
        !isAsked
            ? rests
            : (grip) => Tile(
                rank: Rank.signal,
                grip: grip,
                child: Builder(
                  builder: (context) => PartsBelow([
                    BesideGrip(
                      grip,
                      child: Text(phoneSays(strings, 'waitsFacts'), style: context.type.titleLarge),
                    ),
                    _acts(desk, one),
                  ]),
                ),
              ),
      ),
      if (isAsked) rests(null),
      if (before.isNotEmpty && !isHeld)
        RowPanel(
          title: t('history'),
          about: t('historyNote'),
          children: [others(isUnderHead: true)],
        ),
      if (rowsOf(one['tasks']) case final tasks when tasks.isNotEmpty)
        RowPanel(
          title: t('tasks'),
          children: [
            for (final task in tasks)
              EntryRow(
                name: '${task['title'] ?? ''}',
                about: words.together([
                  task['assigned_to'] == null
                      ? t('taskOfNobody')
                      : t('taskOf', {'name': isolated('${task['assigned_to']}')}),
                  if (day(task['target_on']) case final until?) t('taskUntil', {'day': until}),
                ]),
                goesOn: true,
                onTap: desk.tap(context, '/legal/inbox?task=${task['id']}'),
              ),
          ],
        ),
      RowPanel(
        children: [
          // Whether it leaves the house is seen without opening anything.
          EntryRow(
            name: t('public'),
            about: t(
              one['is_public'] == true
                  ? 'isPublic'
                  : neverOutside.contains(one['section'])
                  ? 'neverPublic'
                  : 'isNotPublic',
            ),
          ),
          if (before.isNotEmpty && isHeld)
            FoldRow(
              name: t('history'),
              about: t('historyNote'),
              figureText: formats.count(before.length),
              within: (_) => others(isUnderHead: false),
            ),
          FoldRow(
            name: t('about'),
            figureText: formats.count(known.length),
            within: (_) => Pairs(known),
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
        builder: (context, one) => Sides.led(_record(context, desk, one)),
      ),
    ],
  );
}

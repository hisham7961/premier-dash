/// The legal officer for one entity: whether it works by itself and on whose authority, what it put
/// forward, what each run did, and the one list of what it may do alone. Where it was never let work
/// there is nothing it did, so its state and that list are the page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/officer_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/dates.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/executive_reviews.dart' show countedOf;
import '../../../models/json.dart';
import '../../../models/officer.dart';
import '../../../models/papers.dart';
import '../../../models/work.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../workforce/parts/behind_it.dart' show BehindIt;
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords, gripped;
import 'choosing.dart';
import 'compliance_pieces.dart' show newsOfSignal;
import 'duty_pieces.dart' show linkerOf;
import 'company_law_search_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show openAndReturn;
import 'officer_pieces.dart';
import 'officer_suggestions.dart';
import 'outside_screen.dart';
import 'paper_pieces.dart';
import 'review_pieces.dart' show ConclusionWord;
import 'searched_list.dart' show PagedRows;

class OfficerScreen extends StatelessWidget {
  const OfficerScreen({super.key, required this.auth, required this.filters, this.suggestion});

  final AuthController auth;
  final FiltersController filters;

  /// The suggestion a link was about.
  final int? suggestion;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.officer,
    title: Strings.of(context)('legal.officer.title'),
    auth: auth,
    filters: filters,
    entity: true,
    hasSides: true,
    regions: (context, subject) {
      final desk = Desk(auth: auth, filters: filters, entity: subject.entity);
      final api = OfficerRepository(auth.api, subject.entityId);

      return [
        AsyncSection<Json>(
          rows: 6,
          panel: true,
          load: api.standing,
          builder: (context, answer) {
            final strings = Strings.of(context);
            final (standing, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
            final leave = mapOrNull(standing['leave']);

            final told = Suggested(desk: desk, api: api);
            final waiting = idOf(standing['suggestions_waiting'] ?? 0);
            final mayGive = meta['may_give_leave'] == true;

            return Sides([
              BehindIt.of(
                'officer',
                'legal',
                company: idOf(subject.entity['id']),
                auth: auth,
                filters: filters,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: gripped(
                    context,
                    above: (grip) =>
                        _Leave(api: api, leave: leave, standing: standing, meta: meta, grip: grip),
                    below: leave != null && (waiting > 0 || suggestion != null)
                        ? (grip) => SuggestionsInTurn(
                            told,
                            waiting: waiting,
                            followed: suggestion,
                            grip: grip,
                          )
                        : leave == null && mayGive
                        ? (grip) => _LetIt(api: api, meta: meta, grip: grip)
                        : null,
                  ),
                ),
              ),
              if (leave != null) SuggestionLists(told),
              Aside(
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    if (standing['last_run'] != null) _Runs(desk: desk, api: api),
                    _MayDo(
                      operations: rowsOf(meta['operations']),
                      leave: leave,
                      note: saidOf(strings, meta['note']),
                    ),
                    RowPanel(
                      children: [
                        if (!desk.fromOutside)
                          EntryRow(
                            name: strings('legal.lawSearch.company.heading'),
                            goesOn: true,
                            onTap: () => openAndReturn(
                              context,
                              CompanyLawSearchScreen(auth: auth, filters: filters),
                            ),
                          ),
                        EntryRow(
                          name: strings('legal.officer.may.see'),
                          goesOn: true,
                          onTap: () =>
                              openAndReturn(context, OutsideScreen(auth: auth, filters: filters)),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ]);
          },
        ),
      ];
    },
  );
}

/// When it works for this company and whose authority it has, with what may be changed about it.
class _Leave extends StatelessWidget {
  const _Leave({
    required this.api,
    required this.leave,
    required this.standing,
    required this.meta,
    this.grip,
  });

  final OfficerRepository api;

  /// Null where nobody has ever let it.
  final Json? leave;
  final Json standing;
  final Json meta;
  final Cuts? grip;

  bool get _stands => leave?['stands'] == true;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key, [Json? values]) => strings('legal.officer.leave.$key', values);
    String day(Object? at) => isolated(formats.date(at as String?));

    final by = mapOf(leave?['given_by'])['name'];
    final ended = mapOf(leave?['ended_by'])['name'];
    final mayGive = meta['may_give_leave'] == true;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(said('label')),
            ConclusionWord(
              _stands ? turnOf(strings, leave!) : said(leave == null ? 'none' : 'over'),
              about: leave == null
                  ? (mayGive ? null : said('noneBody'))
                  : _stands
                  ? null
                  : ended == null
                  ? said('overBodyPlain', {'date': day(leave!['ended_at'])})
                  : said('overBody', {'name': named(ended), 'date': day(leave!['ended_at'])}),
            ),
            if (_stands)
              OfficerHours(hour: idOf(leave!['hour'] ?? 0), weekday: leave!['weekday'] as int?),
            if (mayGive && leave != null)
              ActRow([
                if (_stands) ...[
                  RecordAct.asking(said('now'), () => _sheet(strings, 'now', api.workNow, 'begun')),
                  RecordAct.asking(
                    said('change'),
                    () => _leaveForm(strings, api, meta, leave),
                    quiet: true,
                  ),
                  RecordAct.asking(
                    said('end'),
                    () => _sheet(strings, 'end', api.stop, 'ended', danger: true),
                    quiet: true,
                  ),
                ] else
                  RecordAct.asking(
                    said('give'),
                    () => _leaveForm(strings, api, meta, leave),
                    primary: true,
                  ),
              ], done: (words) => settled(context, words)),
            if (_stands)
              SmallWords([
                by == null
                    ? said('whosePlain', {'date': day(leave!['given_at'])})
                    : said('whose', {'name': named(by), 'date': day(leave!['given_at'])}),
              ]),
            AboveGrip(
              grip,
              child: SmallWords([
                if (_stands)
                  if (leave!['next_at'] case final String next)
                    said('next', {'when': isolated(formats.dateTimeThere(next))}),
                if (leave != null && standing['last_run'] == null)
                  strings('legal.officer.last.none'),
                if (leave != null && idOf(standing['suggestions_waiting'] ?? 0) == 0)
                  strings('legal.officer.suggestions.none'),
              ]),
            ),
          ],
        ),
      ),
    );
  }

  /// A question with nothing to fill in.
  Widget _sheet(
    Strings strings,
    String what,
    Future<void> Function() act,
    String then, {
    bool danger = false,
  }) {
    String said(String key) => strings('legal.officer.leave.$key');

    return AskSheet(
      title: said('${what}Title'),
      body: said('${what}Body'),
      action: said(what),
      danger: danger,
      send: (_) => act().then((_) => said(then)),
    );
  }
}

/// Nobody has let it yet: what that means, and the one press that does.
class _LetIt extends StatelessWidget {
  const _LetIt({required this.api, required this.meta, this.grip});

  final OfficerRepository api;
  final Json meta;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.officer.leave.giveTitle'))),
            ProseText(strings('legal.officer.leave.noneBody'), style: context.type.bodyMedium),
            ActRow(
              [
                RecordAct.asking(
                  strings('legal.officer.leave.give'),
                  () => _leaveForm(strings, api, meta, null),
                  primary: true,
                ),
              ],
              fill: true,
              done: (words) => settled(context, words),
            ),
          ],
        ),
      ),
    );
  }
}

/// What it is let do, how often and when. Where it has no leave everything it could do is ticked.
Widget _leaveForm(Strings strings, OfficerRepository api, Json meta, Json? leave) {
  final stands = leave?['stands'] == true;
  String said(String key) => strings('legal.officer.leave.$key');
  final locale = strings.locale.languageCode;
  final operations = [
    for (final one in rowsOf(meta['operations']).where(isAlone))
      ('${one['key']}', inLanguage(strings, one['label'], one['label_ar']) ?? '', null),
  ];
  final cadences = [
    for (final one in rowsOf(meta['cadences']))
      ('${one['code']}', saidOf(strings, one) ?? '', null),
  ];
  final days = [
    for (var day = 0; day < 7; day++) ('$day', weekdayName(day == 0 ? 7 : day, locale), null),
  ];
  final hours = [for (var hour = 0; hour < 24; hour++) ('$hour', clockTime(hour), null)];
  Choice? among(List<Choice> choices, Object? key) =>
      choices.where((one) => one.$1 == '$key').firstOrNull;
  final may = stands ? listOf(leave!['operations']) : null;

  return AskSheet(
    title: said(stands ? 'changeTitle' : 'giveTitle'),
    body: said(stands ? 'changeBody' : 'giveBody'),
    action: stands ? strings('app.save') : said('give'),
    held: {
      'operations': [
        for (final one in operations)
          if (may == null || may.contains(one.$1)) one,
      ],
      'cadence': stands ? among(cadences, mapOf(leave!['cadence'])['code']) : cadences.firstOrNull,
      'weekday': stands ? among(days, leave!['weekday']) : null,
      'hour': among(hours, stands ? leave!['hour'] : 6),
    },
    asks: (answers) => [
      severalAsk('operations', said('operations'), operations, required: true),
      pickAsk('cadence', said('cadence'), choices: cadences, required: true),
      if ((answers['cadence'] as Choice?)?.$1 == 'weekly')
        pickAsk('weekday', said('weekday'), choices: days, required: true),
      pickAsk('hour', said('hour'), choices: hours, hint: said('hourHint'), required: true),
    ],
    send: (body) => api.allow(body).then((_) => said('given')),
  );
}

// ─── What each run did ───

/// Shown once it has worked here.
class _Runs extends StatelessWidget {
  const _Runs({required this.desk, required this.api});

  final Desk desk;
  final OfficerRepository api;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AsyncSection<Json>(
      rows: 4,
      load: api.runs,
      builder: (context, first) => RowPanel(
        title: strings('legal.officer.runs.title'),
        children: [
          PagedRows(
            first: first,
            page: (page) => api.runs(page: page),
            row: (row) => _run(context, row),
          ),
        ],
      ),
    );
  }

  /// When, what set it off and what it came to; how it ended only where that was not as it should.
  Widget _run(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final state = mapOf(row['state']);
    final formats = formatsOf(context);

    return EntryRow(
      name: isolated(formats.dateTime(row['started_at'] as String?)),
      about: [
        together(strings, [
          for (final part in const ['read', 'made', 'moved'])
            countedOf(
              strings,
              strings('legal.officer.runs.$part'),
              formats.count(idOf(row[part] ?? 0)),
            ),
        ]),
        ?saidOf(strings, row['cause']),
        ?saidOf(strings, row['why']),
        if (row['late_since'] case final String due)
          strings('legal.officer.runs.late', {'date': isolated(formats.date(due))}),
      ].join('\n'),
      state: state['code'] == 'finished'
          ? null
          : NewsMark(saidOf(strings, state) ?? '', news: newsOfSignal(runSignal(state['code']))),
      goesOn: true,
      onTap: linkerOf(context, desk)('${row['to']}'),
    );
  }
}

// ─── What it may do ───

/// The one list of what it may do by itself and what always takes a person, as the server holds it:
/// the same list that refuses whatever is not on it.
class _MayDo extends StatelessWidget {
  const _MayDo({required this.operations, required this.leave, this.note});

  final List<Json> operations;

  final Json? leave;
  final String? note;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.officer.may.$key');
    final allowed = leave?['stands'] == true ? listOf(leave!['operations']) : null;
    final alone = operations.where(isAlone).toList();
    final formats = formatsOf(context);

    return RowPanel(
      foot: note == null
          ? null
          : Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: FootNote(note),
            ),
      children: [
        FoldRow(
          name: said('alone'),
          about: [
            said('aloneBody'),
            if (allowed != null)
              allowed.length >= alone.length
                  ? strings('legal.officer.leave.all')
                  : strings('legal.officer.leave.some', {
                      'n': formats.count(allowed.length),
                      'all': formats.count(alone.length),
                    }),
          ].join(' '),
          within: (_) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final one in alone)
                OperationLine(
                  one,
                  state: allowed != null && !allowed.contains(one['key']) ? said('notHere') : null,
                ),
            ],
          ),
        ),
        FoldRow(
          name: said('person'),
          about: said('personBody'),
          within: (_) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final one in operations)
                if (!isAlone(one))
                  OperationLine(one, state: one['never_done_here'] == true ? said('never') : null),
            ],
          ),
        ),
      ],
    );
  }
}

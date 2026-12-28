/// The legal officer for one entity: whether it works by itself and on whose authority, what it put
/// forward, what each run did, and the one list of what it may do alone. Where it was never let work
/// there is nothing it did, so its state and that list are the page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/officer_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/dates.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/officer.dart';
import '../../../models/papers.dart';
import '../../../models/work.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../workforce/parts/behind_it.dart' show BehindIt;
import 'act_sheet.dart';
import 'choosing.dart';
import 'compliance_pieces.dart' show StateChip;
import 'duty_pieces.dart' show linkerOf;
import 'form_asks.dart' show partOfOne;
import 'legal_links.dart';
import 'company_law_search_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show StandingLead, WaysOn;
import 'officer_pieces.dart';
import 'outside_screen.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show FoundList, PagedRows;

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

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                BehindIt.of(
                  'officer',
                  'legal',
                  company: idOf(subject.entity['id']),
                  auth: auth,
                  filters: filters,
                  child: _Leave(desk: desk, api: api, leave: leave, standing: standing, meta: meta),
                ),
                if (leave != null) _Suggestions(desk: desk, api: api, followed: suggestion),
                if (standing['last_run'] != null) _Runs(desk: desk, api: api),
                _MayDo(
                  operations: rowsOf(meta['operations']),
                  allowed: leave?['stands'] == true ? listOf(leave!['operations']) : null,
                ),
                WaysOn([
                  if (!desk.fromOutside)
                    (
                      title: strings('legal.lawSearch.company.heading'),
                      figure: null,
                      signal: Signal.none,
                      page: () => CompanyLawSearchScreen(auth: auth, filters: filters),
                    ),
                  (
                    title: strings('legal.officer.may.see'),
                    figure: null,
                    signal: Signal.none,
                    page: () => OutsideScreen(auth: auth, filters: filters),
                  ),
                ]),
                FootNote(saidOf(strings, meta['note'])),
              ],
            );
          },
        ),
      ];
    },
  );
}

/// Says what was done, and asks the page again.
Future<void> _settled(BuildContext context, Object said) async {
  if (said case final String words) sayDone(context, words);
  await SectionedPage.refresh(context);
}

/// Whether it works for this entity, on whose authority and when next, what its last run came to, and
/// the way to let it, change that, have it work now, or stop it.
class _Leave extends StatelessWidget {
  const _Leave({
    required this.desk,
    required this.api,
    required this.leave,
    required this.standing,
    required this.meta,
  });

  final Desk desk;
  final OfficerRepository api;

  /// Null where nobody has ever let it.
  final Json? leave;
  final Json standing;
  final Json meta;

  bool get _stands => leave?['stands'] == true;
  List<Json> get _alone => rowsOf(meta['operations']).where(isAlone).toList();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key, [Json? values]) => strings('legal.officer.leave.$key', values);
    String day(Object? at) => isolated(formats.date(at as String?));

    final by = mapOf(leave?['given_by'])['name'];
    final ended = mapOf(leave?['ended_by'])['name'];
    final may = listOf(leave?['operations']).length;
    final last = mapOrNull(standing['last_run']);

    return StandingLead(
      label: said('label'),
      standing: _stands ? turnOf(strings, leave!) : said(leave == null ? 'none' : 'over'),
      signal: leave != null && !_stands ? Signal.warning : Signal.none,
      why: leave == null
          ? said('noneBody')
          : _stands
          ? null
          : ended == null
          ? said('overBodyPlain', {'date': day(leave!['ended_at'])})
          : said('overBody', {'name': named(ended), 'date': day(leave!['ended_at'])}),
      answer: [
        if (meta['may_give_leave'] == true)
          ActRow([
            if (_stands) ...[
              RecordAct.asking(said('now'), () => _sheet(strings, 'now', api.workNow, 'begun')),
              RecordAct.asking(said('change'), () => _form(strings), quiet: true),
              RecordAct.asking(
                said('end'),
                () => _sheet(strings, 'end', api.stop, 'ended', danger: true),
                quiet: true,
              ),
            ] else
              RecordAct.asking(said('give'), () => _form(strings), primary: true),
          ], done: (words) => _settled(context, words)),
      ],
      notes: [
        if (_stands) ...[
          if (leave!['next_at'] case final String next)
            said('next', {'when': isolated(formats.dateTimeThere(next))}),
          by == null
              ? said('whosePlain', {'date': day(leave!['given_at'])})
              : said('whose', {'name': named(by), 'date': day(leave!['given_at'])}),
          may >= _alone.length
              ? said('all')
              : said('some', {'n': formats.count(may), 'all': formats.count(_alone.length)}),
        ],
      ],
      facts: [if (leave != null) _LastRun(desk: desk, run: last)],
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

  /// What it is let do, how often and when. Where it has no leave everything it could do is ticked.
  Widget _form(Strings strings) {
    String said(String key) => strings('legal.officer.leave.$key');
    final locale = strings.locale.languageCode;
    final operations = [
      for (final one in _alone)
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
    final may = _stands ? listOf(leave!['operations']) : null;

    return AskSheet(
      title: said(_stands ? 'changeTitle' : 'giveTitle'),
      body: said(_stands ? 'changeBody' : 'giveBody'),
      action: _stands ? strings('app.save') : said('give'),
      held: {
        'operations': [
          for (final one in operations)
            if (may == null || may.contains(one.$1)) one,
        ],
        'cadence': _stands
            ? among(cadences, mapOf(leave!['cadence'])['code'])
            : cadences.firstOrNull,
        'weekday': _stands ? among(days, leave!['weekday']) : null,
        'hour': among(hours, _stands ? leave!['hour'] : 6),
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
}

class _LastRun extends StatelessWidget {
  const _LastRun({required this.desk, required this.run});

  final Desk desk;
  final Json? run;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final last = run;
    if (last == null) {
      return Fact(
        strings('legal.officer.last.label'),
        strings('legal.officer.last.none'),
        quiet: true,
      );
    }

    final open = linkerOf(context, desk)('${last['to']}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 4,
      children: [
        Fact(
          strings('legal.officer.last.label'),
          isolated(formatsOf(context).dateTime(last['started_at'] as String?)),
        ),
        if (last['late_since'] case final String due)
          ProseText(
            strings('legal.officer.runs.late', {'date': isolated(formatsOf(context).date(due))}),
            style: Theme.of(context).textTheme.bodyMedium,
          ),
        StateChip(saidOf(strings, last['state']) ?? '', runSignal(mapOf(last['state'])['code'])),
        if (saidOf(strings, last['why']) case final why?)
          ProseText(why, style: Theme.of(context).textTheme.bodyMedium),
        if (open != null) LinkText(strings('legal.officer.last.open'), onTap: open),
      ],
    );
  }
}

// ─── What it put forward ───

/// What a person decides on. Taking one up puts work on the task list or a risk on the register, as
/// the person who takes it up says, and declining it says why.
class _Suggestions extends StatefulWidget {
  const _Suggestions({required this.desk, required this.api, this.followed});

  final Desk desk;
  final OfficerRepository api;
  final int? followed;

  @override
  State<_Suggestions> createState() => _SuggestionsState();
}

class _SuggestionsState extends State<_Suggestions> {
  static const _views = ['proposed', 'accepted', 'declined', 'lapsed'];

  String _view = _views.first;

  String _said(String key, [Json? values]) =>
      Strings.of(context)('legal.officer.suggestions.$key', values);

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      ChoiceMenu<String>(
        value: _view,
        label: _said('title'),
        choices: [for (final view in _views) (view, _said('view.$view'))],
        onChanged: (view) {
          if (view != null) setState(() => _view = view);
        },
      ),
      AsyncSection<Json>(
        key: ValueKey(_view),
        rows: 3,
        load: () => widget.api.suggestions(_view),
        builder: _list,
      ),
    ],
  );

  Widget _list(BuildContext context, Json answer) {
    final rows = rowsOf(answer['data']);
    final isGone =
        _view == _views.first &&
        widget.followed != null &&
        !rows.any((row) => row['id'] == widget.followed);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Followed to nowhere, it must not be looked for in silence.
        if (isGone) NoteBox(lines: [_said('gone')]),
        if (rows.isEmpty)
          ProseText(
            _said(_view == _views.first ? 'none' : 'noneOfThese'),
            style: Theme.of(context).textTheme.bodySmall,
          )
        else
          LedList(
            title: _said('view.$_view'),
            rows: rows,
            followed: widget.followed,
            row: (row) => _suggestion(context, row, mapOf(answer['meta'])),
          ),
      ],
    );
  }

  Widget _suggestion(BuildContext context, Json row, Json meta) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    final decided = mapOf(row['decided_by'])['name'];
    final isRisk = mapOf(row['kind'])['code'] == 'risk';

    // What is done there may have changed what stands here, so the page is asked again after it.
    RecordAct? opens(String label, Object? to) {
      final desk = widget.desk;
      final open = legalLink(context, to as String?, auth: desk.auth, filters: desk.filters);

      return open == null ? null : RecordAct(label, () => open().then((_) => true), quiet: true);
    }

    return PanelRow(
      children: [
        ProseText(
          inLanguage(strings, row['title'], row['title_ar']) ?? '',
          style: text.titleMedium,
        ),
        if (inLanguage(strings, row['act'], row['act_ar']) case final act?)
          ProseText(act, style: text.bodyMedium),
        ProseText(
          _said('kindAndDay', {
            'kind': saidOf(strings, row['kind']) ?? '',
            'date': isolated(formats.date(row['found_at'] as String?)),
          }),
          style: text.bodySmall,
        ),
        if (_view != _views.first)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateChip(
              saidOf(strings, row['state']) ?? '',
              suggestionSignal(mapOf(row['state'])['code']),
            ),
          ),
        if (decided != null)
          ProseText(
            _said('decided', {
              'state': saidOf(strings, row['state']) ?? '',
              'name': named(decided),
              'date': isolated(formats.date(row['decided_at'] as String?)),
            }),
            style: text.bodySmall,
          ),
        if (row['decision_note'] case final String note) QuoteText(note),
        if (_view == _views.first && row['may_decide'] != true)
          ProseText(_said('notYours'), style: text.bodySmall),
        ActRow([
          if (row['may_decide'] == true) ...[
            RecordAct.asking(_said('accept'), () => _accepting(row, meta, isRisk: isRisk)),
            RecordAct.asking(_said('decline'), () => _declining(row), quiet: true),
          ],
          opens(_said('about'), row['about']),
          opens(_said(isRisk ? 'openRisk' : 'openTask'), mapOf(row['became'])['to']),
          opens(strings('legal.officer.last.open'), mapOf(row['run'])['to']),
        ], done: (words) => _settled(context, words)),
      ],
    );
  }

  /// For a risk what any risk on record says of itself, for work who and by when.
  Widget _accepting(Json row, Json meta, {required bool isRisk}) {
    final strings = Strings.of(context);
    final api = widget.api;
    String ofRisk(String key) => strings('legal.risk.form.$key');
    List<Choice> from(Object? codes, String family) => [
      for (final code in listOf(codes)) ('$code', strings('legal.risk.$family.$code'), null),
    ];

    return ReadySheet<List<Json>>(
      // Whoever is put in charge of a risk has to be able to open it.
      load: () => widget.desk.holders(isRisk ? 'risk_corrective_action' : 'general'),
      builder: (context, people) => AskSheet(
        title: _said(isRisk ? 'riskTitle' : 'taskTitle'),
        body: _said(isRisk ? 'riskBody' : 'taskBody'),
        action: _said('accept'),
        asks: (_) => isRisk
            ? [
                pickAsk(
                  'severity',
                  _said('severity'),
                  choices: from(meta['severities'], 'severity'),
                  required: true,
                ),
                pickAsk(
                  'likelihood',
                  _said('likelihood'),
                  choices: from(meta['likelihoods'], 'likelihood'),
                  required: true,
                ),
                FormAsk.words(
                  'confidence',
                  strings('legal.risk.confidenceLabel'),
                  hint: ofRisk('confidenceHint'),
                  number: true,
                ),
                pickAsk('assigned_to', ofRisk('responsible'), choices: peopleChoices(people)),
                FormAsk.day(
                  'statutory_deadline',
                  strings('legal.risk.deadline'),
                  hint: ofRisk('deadlineHint'),
                ),
                FormAsk.words('remediation_plan', ofRisk('plan'), lines: 3),
                severalAsk(
                  'required_closure_documents',
                  ofRisk('neededToClose'),
                  from(meta['evidence_kinds'], 'evidenceKind'),
                ),
              ]
            : [
                pickAsk('assigned_to', _said('who'), choices: peopleChoices(people)),
                FormAsk.day('target_on', _said('by')),
              ],
        send: (body) => api
            .accept(idOf(row['id']), {
              ...body,
              if (body['confidence'] case final sure?) 'confidence': partOfOne(sure),
            })
            .then((_) => _said('taken')),
      ),
    );
  }

  Widget _declining(Json row) => FormSheet(
    title: _said('declineTitle'),
    body: _said('declineBody'),
    action: _said('decline'),
    asks: (_) => [FormAsk.words('note', _said('note'), lines: 3)],
    send: (answers) => widget.api
        .decline(idOf(row['id']), '${answers['note'] ?? ''}'.trim())
        .then((_) => _said('declined')),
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
    final text = Theme.of(context).textTheme;

    return AsyncSection<Json>(
      rows: 4,
      load: api.runs,
      builder: (context, first) => FoundList(
        title: strings('legal.officer.runs.title'),
        all: '',
        onAll: null,
        child: PagedRows(
          first: first,
          page: (page) => api.runs(page: page),
          row: (row) => PanelRow(
            onTap: linkerOf(context, desk)('${row['to']}'),
            children: [
              FigureRow(
                start: Text(
                  isolated(formatsOf(context).dateTime(row['started_at'] as String?)),
                  style: text.titleMedium,
                ),
                end: StateChip(
                  saidOf(strings, row['state']) ?? '',
                  runSignal(mapOf(row['state'])['code']),
                ),
              ),
              if (saidOf(strings, row['cause']) case final cause?)
                ProseText(cause, style: text.bodySmall),
              if (row['late_since'] case final String due)
                ProseText(
                  strings('legal.officer.runs.late', {
                    'date': isolated(formatsOf(context).date(due)),
                  }),
                  style: text.bodySmall,
                ),
              Wrap(
                spacing: 16,
                runSpacing: 2,
                children: [
                  for (final part in const ['read', 'made', 'moved'])
                    Counted(
                      strings('legal.officer.runs.$part'),
                      formatsOf(context).count(idOf(row[part] ?? 0)),
                    ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

// ─── What it may do ───

/// The one list of what it may do by itself and what always takes a person, as the server holds it:
/// the same list that refuses whatever is not on it.
class _MayDo extends StatelessWidget {
  const _MayDo({required this.operations, required this.allowed});

  final List<Json> operations;

  /// What it has leave for here, or null where it has none at all.
  final List<Object?>? allowed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.officer.may.$key');
    Widget line(Json one, String? state) => OperationLine(one, state: state);

    return FoldedParts([
      (
        title: said('alone'),
        said: said('aloneBody'),
        children: [
          for (final one in operations)
            if (isAlone(one))
              line(one, allowed != null && !allowed!.contains(one['key']) ? said('notHere') : null),
        ],
      ),
      (
        title: said('person'),
        said: said('personBody'),
        children: [
          for (final one in operations)
            if (!isAlone(one)) line(one, one['never_done_here'] == true ? said('never') : null),
        ],
      ),
    ]);
  }
}

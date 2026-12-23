/// Every date the center has on record: what passed with nothing done, what comes next, and what
/// should have a date and has none.
///
/// An agenda and never a month grid: a month squeezed into a phone's width would mark days nobody
/// could read or press.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/dates_repository.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/dates.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';

class CalendarScreen extends StatelessWidget {
  const CalendarScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.calendar,
    title: Strings.of(context)('legal.calendar.title'),
    auth: auth,
    filters: filters,
    follows: const {ViewPart.place},
    regions: (context, subject) => [
      AsyncSection<(Json, Json)>(
        rows: 6,
        panel: true,
        load: () => bothOf(
          DatesRepository(auth.api).dates(view: subject.view),
          LegalRepository(auth.api).entities(),
        ),
        builder: (context, answers) => _Calendar(
          auth: auth,
          filters: filters,
          view: subject.view,
          first: answers.$1,
          entities: rowsOf(answers.$2['data']),
        ),
      ),
    ],
  );
}

class _Calendar extends StatefulWidget {
  const _Calendar({
    required this.auth,
    required this.filters,
    required this.view,
    required this.first,
    required this.entities,
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> view;

  /// The dates the server answers with when nobody narrows anything here.
  final Json first;
  final List<Json> entities;

  @override
  State<_Calendar> createState() => _CalendarState();
}

class _CalendarState extends State<_Calendar> {
  static const _own = 'own';

  Map<String, String> _filters = const {};

  /// The answer the filter sheet already had, so that it is not asked for a second time.
  Json? _answer;

  Json get _firstMeta => mapOf(widget.first['meta']);

  Future<Json> _ask(Map<String, String> filters) {
    final span = filters['span'];

    return DatesRepository(widget.auth.api).dates(
      from: span == _own ? filters['from'] : null,
      // A span is counted from today, which is the server's to say.
      to: switch (span) {
        null => null,
        _own => filters['to'],
        final days => daysFrom('${_firstMeta['today']}', int.parse(days)),
      },
      entity: filters['entity'],
      kind: filters['kind'],
      settledToo: filters['settled'] != null,
      view: widget.view,
    );
  }

  void _narrow(Map<String, String> filters, [Json? answer]) => setState(() {
    _filters = {
      for (final MapEntry(:key, :value) in filters.entries)
        if (value.isNotEmpty) key: value,
    };
    _answer = answer;
  });

  /// The sheet asks the server itself, so that days it cannot answer for are refused beside the
  /// days, and the calendar behind the sheet stays as it was.
  Future<void> _more(Strings strings) async {
    Map<String, String> chosen(Json answers) => {
      for (final MapEntry(:key, :value) in answers.entries)
        if (value != null && value != false && '$value'.isNotEmpty)
          key: value == true ? '1' : '$value',
    };

    final sent = await showSheet<(Map<String, String>, Json)>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: {..._filters, 'settled': _filters['settled'] != null},
        // One's own days open on the days already on screen.
        settle: (name, answers) {
          if (name != 'span' || answers['span'] != _own) return;
          answers['from'] ??= _firstMeta['from'];
          answers['to'] ??= _firstMeta['to'];
        },
        send: (answers) async => (chosen(answers), await _ask(chosen(answers))),
        asks: (answers) => [
          if (widget.entities.length > 1)
            FormAsk.choice('entity', strings('legal.frame.entity'), [
              for (final entity in widget.entities)
                ('${entity['id']}', isolated(legalEntityName(strings, entity)), null),
            ]),
          FormAsk.choice('kind', strings('legal.calendar.kind'), [
            for (final kind in rowsOf(_firstMeta['kinds']))
              ('${kind['code']}', saidOf(strings, kind) ?? '', null),
          ]),
          FormAsk.choice('span', strings('legal.calendar.spanLabel'), [
            for (final span in const ['30', '365', _own])
              (span, strings('legal.calendar.span.$span'), null),
          ], hint: strings('legal.calendar.span.90')),
          if (answers['span'] == _own) ...[
            FormAsk.day('from', strings('legal.calendar.from'), required: true),
            FormAsk.day('to', strings('legal.calendar.to'), required: true),
          ],
          FormAsk.yes('settled', strings('legal.calendar.withSettled')),
        ],
      ),
    );
    if (sent != null && mounted) _narrow(sent.$1, sent.$2);
  }

  Map<String, String> _said(BuildContext context, Strings strings) => {
    if (_filters['entity'] case final id?)
      'entity': isolated(
        legalEntityName(strings, widget.entities.firstWhere((one) => '${one['id']}' == id)),
      ),
    if (_filters['kind'] case final code?)
      'kind': [
        for (final kind in rowsOf(_firstMeta['kinds']))
          if (kind['code'] == code) saidOf(strings, kind) ?? '',
      ].first,
    if (_filters['span'] case final span?)
      'span': span == _own
          ? formatsOf(context).range(_filters['from'], _filters['to']) ?? ''
          : strings('legal.calendar.span.$span'),
    if (_filters['settled'] != null) 'settled': strings('legal.calendar.withSettled'),
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        NarrowedBy(
          said: _said(context, strings),
          onMore: () => _more(strings),
          onDrop: (name) => _narrow({
            ..._filters,
            name: '',
            // One's own days go with the span they are.
            if (name == 'span') ...{'from': '', 'to': ''},
          }),
        ),
        AsyncSection<Json>(
          key: ValueKey('$_filters'),
          rows: 6,
          panel: true,
          initial: _filters.isEmpty ? widget.first : _answer,
          load: () => _ask(_filters),
          builder: (context, answer) => _Dates(
            answer: answer,
            viewed: widget.view.isNotEmpty,
            link: (address) =>
                legalLink(context, address, auth: widget.auth, filters: widget.filters),
          ),
        ),
      ],
    );
  }
}

class _Dates extends StatelessWidget {
  const _Dates({required this.answer, required this.viewed, required this.link});

  final Json answer;

  /// Only one place's dates are here, so none is not the whole calendar being empty.
  final bool viewed;
  final VoidCallback? Function(String address) link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final counts = mapOf(meta['counts']);
    final missed = rowsOf(data['missed']);
    final entries = rowsOf(data['entries']);
    final undated = rowsOf(data['undated']);
    final small = Theme.of(context).textTheme.bodySmall;

    int count(String name) => (counts[name] as num?)?.toInt() ?? 0;
    // One entity needs no name beside every date of it.
    final whose =
        {
          for (final one in [...missed, ...entries, ...undated]) mapOf(one['entity'])['id'],
        }.length >
        1;

    _Entry entry(Json one) => _Entry(one, whose: whose, link: link);
    List<String> reasons(List<Json> shown) => [
      for (final (:words, :count) in whyNotCertain(shown))
        strings.plural('legal.calendar.because', count, {'why': saidOf(strings, words)}),
      if (leftThere(shown) case final left when left > 0)
        strings.plural('legal.calendar.leftThere', left),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        LeadFigure(
          label: strings('legal.calendar.missed'),
          metric: counted(counts['missed']),
          kind: MetricKind.count,
          scope: [
            for (final line in [
              strings.plural('legal.calendar.ahead', count('entries'), {
                'from': isolated(formatsOf(context).date('${meta['from']}')),
                'to': isolated(formatsOf(context).date('${meta['to']}')),
              }),
              if (count('uncertain') > 0)
                strings.plural('legal.calendar.notCertain', count('uncertain')),
              if (count('undated') > 0)
                strings.plural('legal.calendar.withoutADate', count('undated')),
            ])
              ProseText(line, style: small),
          ],
        ),
        if (missed.isNotEmpty)
          Panel(
            title: strings('legal.calendar.passed'),
            note: strings('legal.calendar.passedIntro'),
            rows: [
              for (final month in byMonth(missed)) _Month(month, entry: entry),
              ..._notes(reasons(missed), small),
            ],
          ),
        Panel(
          title: strings('legal.calendar.dated'),
          rows: [
            if (entries.isEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 20, 16, 28),
                child: StateBlock(
                  state: LoadState.empty,
                  title: strings('legal.calendar.none'),
                  body: strings(viewed ? 'legal.view.nothing' : 'legal.calendar.noneBody'),
                ),
              )
            else ...[
              for (final month in byMonth(entries, rowsOf(data['holidays'])))
                _Month(month, entry: entry, today: '${meta['today']}'),
              ..._notes([
                if (count('entries') > entries.length)
                  strings('legal.calendar.firstOnly', {
                    'shown': entries.length,
                    'total': count('entries'),
                  }),
                ...reasons(entries),
              ], small),
            ],
          ],
        ),
        if (undated.isNotEmpty)
          Panel(
            title: strings('legal.calendar.noDate'),
            note: strings('legal.calendar.noDateIntro'),
            rows: [for (final one in undated) entry(one)],
          ),
        if (rowsOf(meta['working_days']) case final known when known.isNotEmpty)
          _workingDays(context, strings, known),
        ExplainNotes([
          strings('legal.calendar.howRead'),
          strings('legal.calendar.howCertain'),
          strings('legal.calendar.howPassed'),
        ], title: strings('legal.calendar.howItWorks')),
      ],
    );
  }

  /// Why dates are not certain, each reason once under the list and not on every date it is true of.
  List<Widget> _notes(List<String> notes, TextStyle? style) => [
    if (notes.isNotEmpty)
      Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 4,
          children: [for (final note in notes) ProseText(note, style: style)],
        ),
      ),
  ];

  /// What is on record about the days nobody works. A year nobody recorded is not a year without
  /// holidays, and which of the two it is has to be said.
  Widget _workingDays(BuildContext context, Strings strings, List<Json> known) {
    final theme = Theme.of(context);

    return FoldedParts([
      (
        title: strings('legal.calendar.workingDays'),
        said: strings('legal.calendar.workingDaysIntro'),
        children: [
          for (final (index, (:place, :weekend, :years)) in byPlace(known).indexed) ...[
            if (index > 0) const SizedBox(height: 12),
            Text(isolated(nameOf(strings, place) ?? ''), style: theme.textTheme.labelLarge),
            for (final line in [
              weekend == null
                  ? strings('legal.calendar.weekendUnknown')
                  : strings('legal.calendar.weekendIs', {
                      'days': formatsOf(context).list([
                        for (final day in weekend) weekdayName(day, strings.locale.languageCode),
                      ]),
                    }),
              for (final (:year, :whole) in years)
                strings(
                  switch (whole) {
                    null => 'legal.calendar.year.none',
                    true => 'legal.calendar.year.whole',
                    false => 'legal.calendar.year.part',
                  },
                  {'year': isolated('$year')},
                ),
            ])
              ProseText(line, style: theme.textTheme.bodyMedium),
          ],
        ],
      ),
    ]);
  }
}

/// A month's name, and under it its days with what falls on each. A day is named once.
class _Month extends StatelessWidget {
  const _Month(this.held, {required this.entry, this.today});

  final ({String month, List<DayHeld> days}) held;
  final Widget Function(Json entry) entry;
  final String? today;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 2),
          child: Semantics(
            header: true,
            child: Text(
              formatsOf(context).bucket(held.month, 'month'),
              style: theme.textTheme.labelLarge?.copyWith(color: colors.muted),
            ),
          ),
        ),
        for (final (index, day) in held.days.indexed) ...[
          if (index > 0) const Divider(indent: 16),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _Day(day.on, isToday: day.on == today),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final holiday in day.holidays)
                      PanelRow(
                        children: [
                          ProseText(
                            strings('legal.calendar.holidayIn', {
                              'name': named(nameOf(strings, holiday)),
                              'place': named(nameOf(strings, holiday['jurisdiction'])),
                            }),
                            style: theme.textTheme.bodyMedium,
                          ),
                        ],
                      ),
                    for (final one in day.entries) entry(one),
                  ],
                ),
              ),
            ],
          ),
        ],
      ],
    );
  }
}

/// The number of a day over its weekday, beside all that falls on it.
class _Day extends StatelessWidget {
  const _Day(this.on, {required this.isToday});

  final String on;
  final bool isToday;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final small = theme.textTheme.bodySmall;

    return Semantics(
      // Read as the date it is: a number and a weekday say nothing by themselves.
      label: formatsOf(context).date(on),
      excludeSemantics: true,
      child: Padding(
        padding: const EdgeInsetsDirectional.only(start: 16, top: 10),
        child: SizedBox(
          width: MediaQuery.textScalerOf(context).scale(50),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                '${int.parse(on.substring(8))}',
                style: theme.textTheme.titleLarge?.copyWith(
                  color: isToday ? colors.brand : null,
                  fontFeatures: const [FontFeature.tabularFigures()],
                ),
              ),
              Text(
                isToday
                    ? strings('legal.when.today')
                    : weekdayOf(on, strings.locale.languageCode, short: true),
                style: isToday
                    ? small?.copyWith(color: colors.brand, fontWeight: FontWeight.w600)
                    : small,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// One record with a day on it: what it is and whose, how far off the day is, and how far the day
/// can be relied on.
class _Entry extends StatelessWidget {
  const _Entry(this.entry, {required this.whose, required this.link});

  final Json entry;

  /// More than one legal entity is on the page, so each entry says whose it is.
  final bool whose;
  final VoidCallback? Function(String address) link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final withheld = entry['is_title_withheld'] == true;
    final address = entry['link'];
    final day = mapOf(entry['day'])['code'];

    return PanelRow(
      onTap: address is String ? link(address) : null,
      children: [
        Text(
          withheld
              ? strings('legal.calendar.withheld')
              : isolated(saidOf(strings, entry['title']) ?? saidOf(strings, entry['kind']) ?? ''),
          style: withheld ? theme.textTheme.bodyMedium : theme.textTheme.titleMedium,
        ),
        ProseText(
          together(strings, [
            saidOf(strings, entry['kind']),
            if (whose && entry['entity'] != null) named(nameOf(strings, entry['entity'])),
            if (entry['jurisdiction'] != null) named(nameOf(strings, entry['jurisdiction'])),
          ]),
          style: small,
        ),
        // Which tax a registration is for takes a permission, and the line names it.
        if (saidOf(strings, entry['withheld_because']) case final why?)
          ProseText(why, style: small),
        Wrap(
          spacing: 10,
          runSpacing: 2,
          children: [
            Text(saidOf(strings, entry['moment']) ?? '', style: theme.textTheme.bodyMedium),
            if (_distance(strings) case final far?)
              SaidText((text: far, tone: entry['is_missed'] == true ? Urgency.danger : null)),
            if (entry['on'] != null) Text(saidOf(strings, entry['standing']) ?? '', style: small),
          ],
        ),
        // Why a dated one is not certain is said once under its list.
        if (entry['on'] == null)
          if (saidOf(strings, entry['because']) case final why?) ProseText(why, style: small),
        if (entry['holder'] != null)
          ProseText(
            strings('legal.calendar.heldBy', {'name': named(mapOf(entry['holder'])['name'])}),
            style: small,
          ),
        if (entry['moved_from'] case final String from)
          ProseText(
            strings('legal.calendar.movedFrom', {'date': isolated(formatsOf(context).date(from))}),
            style: small,
          )
        else if (day == 'weekend' || day == 'holiday')
          Wrap(
            spacing: 10,
            children: [
              Text(
                strings(day == 'weekend' ? 'legal.calendar.onWeekend' : 'legal.calendar.onHoliday'),
                style: small,
              ),
              // Its rule does not say whether the date moves, which is why somebody has to.
              if (mapOf(entry['day_off'])['needs_a_look'] == true)
                Text(
                  strings('legal.calendar.needsALook'),
                  style: small?.copyWith(
                    color: toneColor(context, Urgency.warning),
                    fontWeight: FontWeight.w600,
                  ),
                ),
            ],
          ),
      ],
    );
  }

  /// What became of it, or how long there is.
  String? _distance(Strings strings) => switch (entry) {
    {'is_settled': true} => strings('legal.calendar.settled'),
    {'is_handed_in': true} => strings('legal.calendar.handedIn'),
    {'days_left': final num days} => howFar(strings, days.toInt()),
    _ => null,
  };
}

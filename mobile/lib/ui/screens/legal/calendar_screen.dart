/// Every date the center has on record: what binds next, what passed with nothing done, and what
/// should have a date and has none.
///
/// Four weeks stand on the piece that leads, seven days across, so that each is as wide as a finger. A day is the darker
/// the more falls on it, and the one that is chosen lies open under them.
library;

import 'dart:math' as math;

import 'package:intl/intl.dart' show DateFormat;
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
import '../../kit/kit.dart' hide Figure;
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'law_pieces.dart' show IfAny;
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show bothOf;
import 'working_days.dart';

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
    hasSides: true,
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
      spacing: Space.two,
      children: [
        // The choices stand on the piece that leads. What is chosen of them, and all of them where nothing leads, has a line.
        if (_filters.isNotEmpty || rowsOf(mapOf(widget.first['data'])['entries']).isEmpty)
          ScopeLine([
            if (_filters.isEmpty)
              ScopePick(
                label: strings('filters.title'),
                value: strings('filters.title'),
                sign: Signs.tune,
                onTap: () => _more(strings),
              ),
            for (final MapEntry(key: name, value: words) in _said(context, strings).entries)
              ScopePick(
                label: strings('filters.title'),
                value: words,
                onTap: () => _more(strings),
                onClear: () => _narrow({
                  ..._filters,
                  name: '',
                  // One's own days go with the span they are.
                  if (name == 'span') ...{'from': '', 'to': ''},
                }),
              ),
          ]),
        AsyncSection<Json>(
          key: ValueKey('$_filters'),
          rows: 6,
          panel: true,
          initial: _filters.isEmpty ? widget.first : _answer,
          load: () => _ask(_filters),
          builder: (context, answer) => _Dates(
            desk: Desk.ofEvery(auth: widget.auth, filters: widget.filters),
            answer: answer,
            viewed: widget.view.isNotEmpty,
            onMore: () => _more(strings),
            link: (address) =>
                legalLink(context, address, auth: widget.auth, filters: widget.filters),
          ),
        ),
      ],
    );
  }
}

class _Dates extends StatefulWidget {
  const _Dates({
    required this.desk,
    required this.answer,
    required this.viewed,
    required this.onMore,
    required this.link,
  });

  final Desk desk;
  final Json answer;

  /// Only one place's dates are here, so none is not the whole calendar being empty.
  final bool viewed;
  final VoidCallback onMore;
  final VoidCallback? Function(String address) link;

  @override
  State<_Dates> createState() => _DatesState();
}

class _DatesState extends State<_Dates> {
  /// The day a finger chose. The next one that holds something until then.
  String? _chosen;
  bool _showsPassed = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(widget.answer['data']);
    final meta = mapOf(widget.answer['meta']);
    final counts = mapOf(meta['counts']);
    final missed = rowsOf(data['missed']);
    final entries = rowsOf(data['entries']);
    final undated = rowsOf(data['undated']);
    final today = '${meta['today']}';

    int count(String name) => (counts[name] as num?)?.toInt() ?? 0;
    // One entity needs no name beside every date of it.
    final whose =
        {
          for (final one in [...missed, ...entries, ...undated]) mapOf(one['entity'])['id'],
        }.length >
        1;

    _Entry entry(Json one, {bool far = true}) =>
        _Entry(one, whose: whose, far: far, link: widget.link);
    List<String> reasons(List<Json> shown) => [
      for (final (:words, :count) in whyNotCertain(shown))
        strings.plural('legal.calendar.because', count, {'why': saidOf(strings, words)}),
      if (leftThere(shown) case final left when left > 0)
        strings.plural('legal.calendar.leftThere', left),
    ];

    final months = byMonth(entries, rowsOf(data['holidays']));
    final days = {
      for (final month in months)
        for (final day in month.days) day.on: day,
    };
    final next = days.values
        .where((day) => day.entries.isNotEmpty && day.on.compareTo(today) >= 0)
        .firstOrNull;
    final chosen = next ?? days.values.where((day) => day.entries.isNotEmpty).firstOrNull;

    Widget weeks([Cuts? grip]) => _Weeks(
      days: days,
      chosen: _chosen ?? chosen!.on,
      from: '${meta['from']}',
      to: '${meta['to']}',
      today: today,
      onChoose: (day) => setState(() => _chosen = day),
      onMore: widget.onMore,
      grip: grip,
      foot: [
        strings.plural('legal.calendar.ahead', count('entries'), {
          'from': isolated(formatsOf(context).date('${meta['from']}')),
          'to': isolated(formatsOf(context).date('${meta['to']}')),
        }),
        if (count('uncertain') > 0) strings.plural('legal.calendar.notCertain', count('uncertain')),
      ],
    );
    Widget passed([Cuts? grip]) => _Passed(
      count: count('missed'),
      oldest: missed.first,
      isOpen: _showsPassed,
      onOpen: () => setState(() => _showsPassed = !_showsPassed),
      grip: grip,
    );

    return Sides([
      if (entries.isEmpty) ...[
        if (missed.isNotEmpty) passed(),
        Blank(
          title: strings('legal.calendar.none'),
          body: strings(widget.viewed ? 'legal.view.nothing' : 'legal.calendar.noneBody'),
          room: Room.page,
        ),
      ] else
        ...gripped(context, above: weeks, below: missed.isEmpty ? null : passed),
      if (_showsPassed && missed.isNotEmpty)
        RowPanel(
          title: strings('legal.calendar.passed'),
          about: strings('legal.calendar.passedIntro'),
          foot: _notes(reasons(missed)),
          children: [for (final month in byMonth(missed)) _month(context, month, entry, today)],
        ),
      if (entries.isNotEmpty) ...[
        Aside(_open(context, _chosen ?? chosen!.on, days[_chosen ?? chosen!.on], entry)),
        Aside(
          RowPanel(
            title: strings('legal.calendar.dated'),
            foot: _notes([
              if (count('entries') > entries.length)
                strings('legal.calendar.firstOnly', {
                  'shown': entries.length,
                  'total': count('entries'),
                }),
              ...reasons(entries),
            ]),
            children: [for (final month in months) _month(context, month, entry, today)],
          ),
        ),
      ],
      if (undated.isNotEmpty)
        RowPanel(
          children: [
            FoldRow(
              name: strings('legal.calendar.noDate'),
              about: strings('legal.calendar.noDateIntro'),
              figureText: formatsOf(context).count(count('undated')),
              within: (_) => ShortList([for (final one in undated) entry(one)], first: 6),
            ),
          ],
        ),
      if (rowsOf(meta['working_days']) case final known when known.isNotEmpty)
        WorkingDays(desk: widget.desk, known: known),
      ExplainNotes([
        strings('legal.calendar.howRead'),
        strings('legal.calendar.howCertain'),
        strings('legal.calendar.howPassed'),
      ], title: strings('legal.calendar.howItWorks')),
    ]);
  }

  /// The chosen day with all that falls on it. How far off it is stands on the piece that leads.
  Widget _open(
    BuildContext context,
    String on,
    DayHeld? held,
    Widget Function(Json one, {bool far}) entry,
  ) {
    final strings = Strings.of(context);

    return RowPanel(
      title:
          '${weekdayOf(on, strings.locale.languageCode)} ${isolated(formatsOf(context).date(on))}',
      children: [
        for (final holiday in held?.holidays ?? const <Json>[]) _Holiday(holiday),
        if (held == null || held.entries.isEmpty)
          ProseText(strings('legal.calendar.none'), style: context.type.bodyMedium)
        else
          ShortList([for (final one in held.entries) entry(one, far: false)]),
      ],
    );
  }

  /// A month closed on how many dates it holds, and open on its days. A day is named once.
  Widget _month(
    BuildContext context,
    HeldMonth held,
    Widget Function(Json one, {bool far}) entry,
    String today,
  ) {
    final dates = datesIn(held);

    return FoldRow(
      name: formatsOf(context).bucket(held.month, 'month'),
      figureText: dates == 0 ? null : formatsOf(context).count(dates),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final day in held.days)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _Day(day, isToday: day.on == today),
                for (final holiday in day.holidays) _Holiday(holiday),
                for (final one in day.entries) entry(one, far: false),
              ],
            ),
        ],
      ),
    );
  }

  /// Why dates are not certain, each reason once under the list and not on every date it is true of.
  Widget? _notes(List<String> notes) => notes.isEmpty ? null : SmallWords(notes);
}

typedef HeldMonth = ({String month, List<DayHeld> days});

int datesIn(HeldMonth held) => held.days.fold(0, (sum, day) => sum + day.entries.length);

/// Four weeks of days, and over them the chosen one: how far off it is, its date and how much falls on it. The first
/// weeks stand there; the ones after them come with a swipe or the button beside it. Days run from left to right in both
/// languages.
class _Weeks extends StatefulWidget {
  const _Weeks({
    required this.days,
    required this.chosen,
    required this.from,
    required this.to,
    required this.today,
    required this.onChoose,
    required this.onMore,
    required this.foot,
    this.grip,
  });

  final Map<String, DayHeld> days;
  final String chosen;
  final String from;
  final String to;
  final String today;
  final ValueChanged<String> onChoose;
  final VoidCallback onMore;
  final List<String> foot;
  final Cuts? grip;

  @override
  State<_Weeks> createState() => _WeeksState();
}

class _WeeksState extends State<_Weeks> {
  static const _shown = 28;

  int? _page;

  /// The first day of the week the dates begin in, as the reader's language counts its weeks.
  String _start(BuildContext context) {
    final first = MaterialLocalizations.of(context).firstDayOfWeekIndex;

    return daysFrom(
      widget.from,
      -((DateTime.parse('${widget.from}T00:00:00Z').weekday - first) % 7),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String weeksOf(int page) {
      final first = daysFrom(_start(context), page * _shown);

      return formats.range(first, daysFrom(first, _shown - 1)) ?? '';
    }

    final way = Directionality.of(context);
    final start = _start(context);
    final last = daysBetween(start, widget.to) ~/ _shown;
    // It opens on the weeks of the day that is named over them.
    final page = (_page ?? daysBetween(start, widget.chosen) ~/ _shown).clamp(0, last);
    final begins = daysFrom(start, page * _shown);
    final most = widget.days.values.fold(
      1,
      (most, day) => day.entries.length > most ? day.entries.length : most,
    );
    final held = widget.days[widget.chosen]?.entries.length ?? 0;
    void turn(int by) => setState(() => _page = (page + by).clamp(0, last));

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Headline(
              howFar(strings, daysBetween(widget.today, widget.chosen)),
              style: FigureSize.lead.words(context),
              beside: RoundAct(
                Signs.tune,
                says: strings('filters.title'),
                onPressed: widget.onMore,
              ),
            ),
            Semantics(
              liveRegion: _page != null,
              child: ProseText(
                together(strings, [
                  '${weekdayOf(widget.chosen, strings.locale.languageCode)} ${isolated(formats.date(widget.chosen))}',
                  strings.plural('legal.calendar.dates', held),
                ]),
                style: context.type.bodyMedium,
              ),
            ),
            GestureDetector(
              onHorizontalDragEnd: (drag) => turn((drag.primaryVelocity ?? 0) < 0 ? 1 : -1),
              child: Directionality(
                textDirection: TextDirection.ltr,
                child: Column(
                  children: [
                    Row(
                      children: [
                        for (var at = 0; at < 7; at++)
                          Expanded(
                            child: ExcludeSemantics(
                              child: MediaQuery.withClampedTextScaling(
                                maxScaleFactor: 1,
                                child: Text(
                                  // The first letter alone in Arabic, whose short names are the whole ones.
                                  DateFormat(
                                    strings.isArabic ? 'EEEEE' : 'EEE',
                                    strings.locale.languageCode,
                                  ).format(DateTime.parse('${daysFrom(begins, at)}T00:00:00Z')),
                                  textAlign: TextAlign.center,
                                  maxLines: 1,
                                  textDirection: way,
                                  style: context.type.labelSmall?.copyWith(
                                    color: context.shades.text2,
                                  ),
                                ),
                              ),
                            ),
                          ),
                      ],
                    ),
                    for (var week = 0; week < 4; week++)
                      Row(
                        children: [
                          for (var at = 0; at < 7; at++)
                            Expanded(child: _cell(context, daysFrom(begins, week * 7 + at), most)),
                        ],
                      ),
                    if (last > 0)
                      Row(
                        children: [
                          _Turn(Signs.back, weeksOf(page - 1), page == 0 ? null : () => turn(-1)),
                          Expanded(
                            child: Text(
                              weeksOf(page),
                              textDirection: way,
                              textAlign: TextAlign.center,
                              style: context.type.bodySmall,
                            ),
                          ),
                          _Turn(
                            Signs.onward,
                            weeksOf(page + 1),
                            page == last ? null : () => turn(1),
                          ),
                        ],
                      ),
                  ],
                ),
              ),
            ),
            AboveGrip(widget.grip, child: SmallWords(widget.foot)),
          ],
        ),
      ),
    );
  }

  /// One day: its number on a ground that is the stronger the more falls on it, today with a ring, the chosen one on the
  /// signal, and a stroke under a holiday.
  Widget _cell(BuildContext context, String on, int most) {
    final strings = Strings.of(context);
    final held = widget.days[on];
    final many = held?.entries.length ?? 0;
    final isOutside = on.compareTo(widget.from) < 0 || on.compareTo(widget.to) > 0;
    final isChosen = on == widget.chosen;
    final hue = isChosen ? context.hues.lime : context.hues.sky;
    final ink = isChosen
        ? hue.on
        : isOutside
        ? context.shades.text3
        : many * 3 > most
        ? hue.on
        : context.shades.text;

    return Semantics(
      button: !isOutside,
      selected: isChosen,
      excludeSemantics: true,
      label: together(strings, [
        formatsOf(context).date(on),
        if (many > 0) strings.plural('legal.calendar.dates', many),
        for (final holiday in held?.holidays ?? const <Json>[]) nameOf(strings, holiday),
      ]),
      onTap: isOutside ? null : () => widget.onChoose(on),
      child: InkResponse(
        onTap: isOutside ? null : () => widget.onChoose(on),
        child: SizedBox(
          height: 44,
          child: Center(
            child: Container(
              width: 38,
              height: 38,
              alignment: Alignment.center,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: isChosen
                    ? hue.hue
                    : many == 0
                    ? null
                    : hue.hue.withValues(alpha: 0.2 + 0.7 * math.sqrt(many / most)),
                border: on == widget.today
                    ? Border.all(color: context.shades.text, width: 1.5)
                    : null,
              ),
              child: MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.2,
                child: Text(
                  '${int.parse(on.substring(8))}',
                  style: context.type.titleSmall?.copyWith(
                    color: ink,
                    decoration: (held?.holidays.isNotEmpty ?? false)
                        ? TextDecoration.underline
                        : null,
                    decorationColor: ink,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// To the weeks before or after.
class _Turn extends StatelessWidget {
  const _Turn(this.sign, this.says, this.onPressed);

  final IconData sign;
  final String says;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) => IconButton(
    icon: Icon(sign, size: 20),
    tooltip: says,
    onPressed: onPressed,
    color: context.shades.text,
    disabledColor: context.shades.text3,
    constraints: const BoxConstraints(minWidth: 48, minHeight: 44),
  );
}

/// How many dates passed with nothing done, and how long ago the oldest was. It opens on them.
class _Passed extends StatelessWidget {
  const _Passed({
    required this.count,
    required this.oldest,
    required this.isOpen,
    required this.onOpen,
    this.grip,
  });

  final int count;
  final Json oldest;
  final bool isOpen;
  final VoidCallback onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      block: (hues) => hues.coral,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.calendar.missed'))),
            Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              spacing: Space.three,
              children: [
                Text(formatsOf(context).count(count), style: FigureSize.lead.style(context)),
                Expanded(
                  child: ProseText(
                    together(strings, [
                      isolated(
                        saidOf(strings, oldest['title']) ?? saidOf(strings, oldest['kind']) ?? '',
                      ),
                      if (oldest['days_left'] case final num days)
                        amidLine(howFar(strings, days.toInt())),
                    ]),
                    style: context.type.bodySmall,
                  ),
                ),
              ],
            ),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.folds(
                strings('legal.calendar.passed'),
                isOpen: isOpen,
                onPressed: onOpen,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// A day off, by its name and where it is one.
class _Holiday extends StatelessWidget {
  const _Holiday(this.holiday);

  final Json holiday;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.two),
      child: ProseText(
        strings('legal.calendar.holidayIn', {
          'name': named(nameOf(strings, holiday)),
          'place': named(nameOf(strings, holiday['jurisdiction'])),
        }),
        style: context.type.bodyMedium,
      ),
    );
  }
}

/// The head of a day in its month: its number, its weekday and, at the end, how far off it is, once for all that falls on
/// it.
class _Day extends StatelessWidget {
  const _Day(this.day, {required this.isToday});

  final DayHeld day;
  final bool isToday;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final left = day.entries.map((one) => one['days_left']).whereType<num>().firstOrNull;
    final distance = isToday
        ? strings('legal.when.today')
        : left == null
        ? null
        : howFar(strings, left.toInt());

    return Semantics(
      // Read as the date it is: a number and a weekday say nothing by themselves.
      label: [formatsOf(context).date(day.on), ?distance].join(', '),
      excludeSemantics: true,
      child: Padding(
        padding: const EdgeInsets.only(top: Space.three),
        child: Wrap(
          alignment: WrapAlignment.spaceBetween,
          crossAxisAlignment: WrapCrossAlignment.end,
          spacing: Space.three,
          children: [
            Text.rich(
              TextSpan(
                text: '${int.parse(day.on.substring(8))}',
                style: context.type.titleLarge,
                children: [
                  TextSpan(
                    text: '  ${weekdayOf(day.on, strings.locale.languageCode)}',
                    style: context.type.bodySmall,
                  ),
                ],
              ),
            ),
            if (distance != null) Text(distance, style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }
}

/// One record with a day on it: what it is and whose, how far off the day is where that is not said over it, and what
/// makes the day less than certain.
class _Entry extends StatelessWidget {
  const _Entry(this.entry, {required this.whose, required this.link, this.far = true});

  final Json entry;

  /// More than one legal entity is on the page, so each entry says whose it is.
  final bool whose;

  /// Said on the row, and not once over all that falls on the day.
  final bool far;
  final VoidCallback? Function(String address) link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final withheld = entry['is_title_withheld'] == true;
    final address = entry['link'];
    final open = address is String ? link(address) : null;
    final day = mapOf(entry['day'])['code'];
    final standing = mapOf(entry['standing']);
    final moment = saidOf(strings, entry['moment']);
    final asksForALook = mapOf(entry['day_off'])['needs_a_look'] == true;
    final figure = _distance(strings) ?? (far ? moment : null);
    // Whose date it is, and whether anybody checked it, where that is not as it should be.
    final rests =
        entry['on'] != null &&
            standing['code'] != 'confirmed' &&
            (asksForALook || standing['code'] != 'uncertain')
        ? saidOf(strings, standing)
        : null;
    final said = [
      // Which tax a registration is for takes a permission, and the line names it.
      ?saidOf(strings, entry['withheld_because']),
      // Why a dated one is not certain is said once under its list.
      if (entry['on'] == null) ?saidOf(strings, entry['because']),
      if (entry['holder'] != null)
        strings('legal.calendar.heldBy', {'name': named(mapOf(entry['holder'])['name'])}),
      if (entry['moved_from'] case final String from)
        strings('legal.calendar.movedFrom', {'date': isolated(formatsOf(context).date(from))})
      else if (day == 'weekend' || day == 'holiday')
        strings(day == 'weekend' ? 'legal.calendar.onWeekend' : 'legal.calendar.onHoliday'),
    ];

    return EntryRow(
      name: withheld
          ? strings('legal.calendar.withheld')
          : isolated(saidOf(strings, entry['title']) ?? saidOf(strings, entry['kind']) ?? ''),
      about: together(strings, [
        saidOf(strings, entry['kind']),
        if (whose && entry['entity'] != null) named(nameOf(strings, entry['entity'])),
        if (entry['jurisdiction'] != null) named(nameOf(strings, entry['jurisdiction'])),
        // What the day is for it, and what the date rests on, stand together at the end.
        if (!far && moment != null) amidLine(moment),
        if (figure == null && rests != null) amidLine(rests),
      ]),
      // A day somebody checked is as it should be, and has no word.
      state: switch (standing['code']) {
        // Its rule does not say whether the date moves, which is why somebody has to.
        _ when asksForALook => NewsMark(strings('legal.calendar.needsALook'), news: News.watch),
        'uncertain' => NewsMark(saidOf(strings, standing) ?? '', news: News.watch),
        _ => null,
      },
      figureText: figure,
      // Without a figure over it all of this is in the line under the name already.
      under: figure == null
          ? null
          : together(strings, [if (far && _distance(strings) != null) moment, rests]).ifAny,
      beneath: said.isEmpty ? null : SmallWords(said),
      goesOn: open != null,
      onTap: open,
    );
  }

  /// What became of it, or how long there is.
  String? _distance(Strings strings) => switch (entry) {
    {'is_settled': true} => strings('legal.calendar.settled'),
    {'is_handed_in': true} => strings('legal.calendar.handedIn'),
    {'days_left': final num days} when far => howFar(strings, days.toInt()),
    _ => null,
  };
}

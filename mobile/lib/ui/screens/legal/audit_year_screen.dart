/// The same checks over every year back to the beginning, and what became of each.
///
/// The years nothing is held for are named in one sentence beside the count. A row of noughts for
/// each would read as years with nothing wrong, and leaving them out would let the first year held
/// pass for the first year there was.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'account_roles_screen.dart';
import 'area_pieces.dart' show gripped;
import 'audit_check_screen.dart';
import 'audit_pieces.dart';

/// The last time anybody looked back over one company's books, year by year.
class AuditYears extends StatefulWidget {
  const AuditYears({super.key, required this.books, required this.history, required this.mayRun});

  final AuditBooks books;

  /// `{run, formed_on, may}`, with no run where nobody has.
  final Map<String, dynamic> history;
  final bool mayRun;

  @override
  State<AuditYears> createState() => _AuditYearsState();
}

class _AuditYearsState extends State<AuditYears> with Acts {
  Future<void> _lookBack() async {
    final begun = await showAct(
      context,
      _LookBackSheet(books: widget.books, formedOn: widget.history['formed_on'] as String?),
    );
    if (begun && mounted) await SectionedPage.refresh(context);
  }

  Future<void> _stop(AuditRow run) async {
    if (!await act(() => widget.books.calls.stopRun(countOf(run['id']))) || !mounted) return;

    sayDone(context, Strings.of(context)('legal.audit.stopped'));
    await SectionedPage.refresh(context);
  }

  /// From the first of the years nothing is held for to the last, or null where every one is held.
  static String? _unheld(Strings strings, Formats formats, List<AuditRow> stretches) {
    final days = [
      for (final stretch in stretches)
        if (holdsNothing(stretch)) ('${stretch['from']}', '${stretch['to']}'),
    ]..sort((a, b) => a.$1.compareTo(b.$1));
    if (days.isEmpty) return null;

    return strings('legal.audit.years.unheld', {
      'days': formats.range(days.first.$1, days.last.$2),
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final run = mapOrNull(widget.history['run']);
    final going = run?['state'] == 'open';
    final stretches = rowsOf(run?['stretches']);
    final years = _held(run);
    final above = [
      if (going)
        RunProgress.of(
          context,
          run!,
          action: widget.mayRun ? strings('legal.audit.stop') : null,
          onStop: busy ? null : () => _stop(run),
        ),
      if (refusals.isNotEmpty) RefusalNote(refusals),
    ];

    if (run == null) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ...above,
          Tile(
            rank: Rank.lead,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.four,
                children: [
                  Blank(
                    title: strings('legal.audit.years.never'),
                    body: strings('legal.audit.years.neverBody'),
                    sign: Signs.paper,
                    act: widget.mayRun
                        ? Act(
                            strings('legal.audit.years.lookBack'),
                            kind: ActKind.main,
                            onPressed: _lookBack,
                          )
                        : null,
                  ),
                  const AuditStanding(),
                ],
              ),
            ),
          ),
        ],
      );
    }

    return Following(
      going: going,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ...above,
          ...gripped(
            context,
            above: (grip) => _YearsLead(
              run: run,
              stretches: stretches,
              unheld: _unheld(strings, formats, stretches),
              grip: grip,
            ),
            below: years.isEmpty
                ? null
                : (grip) => _YearRows(
                    years,
                    grip: grip,
                    onOpen: (year) => openPage<void>(
                      context,
                      AuditYearScreen(
                        books: widget.books,
                        year: _yearOf(year),
                        history: widget.history,
                      ),
                    ),
                  ),
            beneath: [
              HowLookedAt(
                days: formats.range('${run['from']}', '${run['to']}'),
                lines: [
                  strings('legal.audit.years.begins.${run['starts_at']}'),
                  run['earliest_record'] == null
                      ? strings('legal.audit.years.noRecord')
                      : strings('legal.audit.years.earliest', {
                          'date': formats.date('${run['earliest_record']}'),
                        }),
                  lookedBackOn(strings, formats, run),
                ],
                acts: [
                  if (widget.mayRun && !going)
                    Act(strings('legal.audit.years.lookBack'), onPressed: _lookBack),
                ],
              ),
            ],
          ),
        ],
      ),
    );
  }
}

String _yearOf(AuditRow stretch) => '${stretch['from']}'.split('-').first;

/// The years something is held for, the latest first as the server sends them.
List<AuditRow> _held(AuditRow? run) => [
  for (final stretch in rowsOf(run?['stretches']))
    if (!holdsNothing(stretch)) stretch,
];

/// When a look back was made, or that it still goes on.
String lookedBackOn(Strings strings, Formats formats, AuditRow run) => run['state'] == 'open'
    ? strings('legal.audit.years.goingOn')
    : strings('legal.audit.years.${run['state'] == 'complete' ? 'lookedAt' : 'stoppedAt'}', {
        'when': formats.dateTime('${run['finished_at']}'),
      });

/// How many years were looked at, and every year as one column of what the checks said about it.
class _YearsLead extends StatelessWidget {
  const _YearsLead({required this.run, required this.stretches, required this.unheld, this.grip});

  final AuditRow run;
  final List<AuditRow> stretches;
  final String? unheld;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final names = checkNames(strings);
    final looked = _held(run).where((year) => Outcomes(rowsOf(year['checks'])).made > 0).length;
    final inOrder = [...stretches]..sort((a, b) => '${a['from']}'.compareTo('${b['from']}'));

    CheckYear column(AuditRow stretch) {
      final counts = <CheckIs, int>{};
      for (final one in columnsOf(
        strings,
        formats,
        rowsOf(stretch['checks']),
        (check) => AuditOutcomes.countIn(check, standing: false),
      )) {
        counts[one.how] = (counts[one.how] ?? 0) + 1;
      }

      return CheckYear(stretchLabel(formats, stretch), counts, isUnheld: holdsNothing(stretch));
    }

    return Tile(
      title: strings('legal.audit.years.lead'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(formats.count(looked), style: FigureSize.lead.style(context)),
            if (looked > 0)
              CheckYears(
                [for (final stretch in inOrder) column(stretch)],
                says: strings('legal.audit.years.table'),
                names: names,
                reads: (year) => [
                  for (final MapEntry(:key, :value) in year.counts.entries)
                    '${names[key]} ${isolated(formats.count(value))}',
                ].join(strings.isArabic ? '، ' : ', '),
                ends: (formats.date('${run['from']}'), formats.date('${run['to']}')),
                atRest: ProseText(
                  unheld ?? lookedBackOn(strings, formats, run),
                  style: context.type.bodyMedium,
                ),
              ),
            if (grip != null || looked == 0 && unheld != null)
              AboveGrip(
                grip,
                child: looked > 0 || unheld == null
                    ? null
                    : ProseText(unheld!, style: context.type.bodyMedium),
              ),
          ],
        ),
      ),
    );
  }
}

/// Every year with something in it: how many checks found something, and what the others said. What they say alike of every
/// year is said once under them.
class _YearRows extends StatelessWidget {
  const _YearRows(this.years, {required this.onOpen, this.grip});

  final List<AuditRow> years;
  final void Function(AuditRow year) onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final said = {
      for (final year in years)
        year: switch (Outcomes(rowsOf(year['checks']))) {
          final outcomes => {
            'clean': outcomes.clean.length,
            'nothingOfTheKind': outcomes.nothingOfTheKind.length,
            'notMade': outcomes.notMade.length,
            'notReached': outcomes.notReached.length,
          },
        },
    };
    final alike = [
      if (years.length > 1)
        for (final MapEntry(:key, :value) in said[years.first]!.entries)
          if (value > 0 && said.values.every((one) => one[key] == value)) key,
    ];
    String counted(String key, int n) =>
        byItsNumber('${strings('legal.audit.col.$key')} ${isolated(formats.count(n))}');

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          BesideGrip(
            grip,
            child: Headline(
              strings('legal.audit.years.table'),
              about: strings('legal.audit.years.foundOf', {
                'total': formats.count(listOf(years.first['checks']).length),
              }),
            ),
          ),
          for (final year in years)
            EntryRow(
              name: stretchLabel(formats, year),
              about: switch ([
                for (final MapEntry(:key, :value) in said[year]!.entries)
                  if (value > 0 && !alike.contains(key)) counted(key, value),
              ]) {
                [] => null,
                final others => others.join(strings.isArabic ? '، ' : ', '),
              },
              figure: Semantics(
                label:
                    '${strings('legal.audit.col.found')}: '
                    '${formats.count(Outcomes(rowsOf(year['checks'])).found.length)}',
                excludeSemantics: true,
                child: Text(
                  formats.count(Outcomes(rowsOf(year['checks'])).found.length),
                  style: FigureSize.row.style(context),
                ),
              ),
              goesOn: true,
              onTap: () => onOpen(year),
            ),
          for (final key in alike)
            ProseText(
              strings('legal.audit.years.inEach', {'what': counted(key, said[years.first]![key]!)}),
              style: context.type.bodySmall,
            ),
        ],
      ),
    );
  }
}

/// What every check said about one past year of a company's books, and the years beside it under the thumb.
class AuditYearScreen extends StatefulWidget {
  const AuditYearScreen({super.key, required this.books, required this.year, this.history});

  final AuditBooks books;

  /// The year it opens on.
  final String year;

  /// The answer the year was chosen from, where there is one.
  final Map<String, dynamic>? history;

  @override
  State<AuditYearScreen> createState() => _AuditYearScreenState();
}

class _AuditYearScreenState extends State<AuditYearScreen> {
  late String _year = widget.year;

  @override
  Widget build(BuildContext context) => AuditPage(
    title: Strings.of(context)('legal.audit.years.one', {'year': _year}),
    about: Strings.of(context)('legal.audit.title'),
    hasSides: true,
    child: AsyncSection<Map<String, dynamic>>(
      rows: 6,
      panel: true,
      initial: widget.history,
      load: () => widget.books.calls.lookedBack(companyId: widget.books.companyId!),
      builder: _said,
    ),
  );

  Widget _said(BuildContext context, Map<String, dynamic> history) {
    final strings = Strings.of(context);
    final run = mapOrNull(history['run']);
    final stretches = rowsOf(run?['stretches']);
    AuditRow? of(String year) =>
        stretches.where((stretch) => '${stretch['from']}'.startsWith(year)).firstOrNull;
    final stretch = of(_year);

    if (run == null || stretch == null) return const AuditNotHere('years');

    final years = {for (final held in _held(run)) _yearOf(held), _year}.toList()..sort();

    return Following(
      going: run['state'] == 'open',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (years.length > 1)
            Semantics(
              container: true,
              label: strings('legal.audit.years.table'),
              // The years run as everywhere else, from left to right.
              child: Directionality(
                textDirection: TextDirection.ltr,
                child: Segments<String>(
                  isWide: true,
                  choices: [for (final year in years) (year, year)],
                  chosen: _year,
                  onChoose: (year) => setState(() => _year = year),
                ),
              ),
            ),
          if (run['state'] == 'open') RunProgress.of(context, run),
          _OneYear(
            key: ValueKey(_year),
            books: widget.books,
            history: history,
            run: run,
            year: _year,
            stretch: stretch,
            before: of('${(int.tryParse(_year) ?? 0) - 1}'),
          ),
        ],
      ),
    );
  }
}

class _OneYear extends StatelessWidget {
  const _OneYear({
    super.key,
    required this.books,
    required this.history,
    required this.run,
    required this.year,
    required this.stretch,
    required this.before,
  });

  final AuditBooks books;
  final Map<String, dynamic> history;
  final AuditRow run;
  final String year;
  final AuditRow stretch;

  /// The year before it, where it was looked at.
  final AuditRow? before;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final checks = rowsOf(stretch['checks']);
    final made = strings('legal.audit.years.madeIn', {
      'done': formats.count(Outcomes(checks).made),
      'total': formats.count(checks.length),
      'company': isolated('${mapOf(run['company'])['name'] ?? ''}'),
    });
    final days = stretchLabel(formats, stretch);
    final how = HowLookedAt(
      days: formats.range('${stretch['from']}', '${stretch['to']}'),
      lines: [lookedBackOn(strings, formats, run)],
    );

    if (holdsNothing(stretch)) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          LeadWords(
            wordsOf(strings, checks.first, 'reason') ?? '',
            name: strings('legal.audit.col.notMade'),
            about: made,
          ),
          RowPanel(
            children: [
              FoldRow(
                name: strings('legal.audit.notMade'),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final check in checks)
                      EntryRow(name: wordsOf(strings, check, 'title') ?? ''),
                  ],
                ),
              ),
              // What the reader's role does not open is not among them, and is said as on every other year.
              if (rowsOf(run['withheld']) case final withheld when withheld.isNotEmpty)
                FoldRow(
                  name: strings.plural('legal.audit.withheld', withheld.length),
                  within: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (final check in withheld)
                        EntryRow(name: wordsOf(strings, check, 'title') ?? ''),
                    ],
                  ),
                ),
            ],
          ),
          how,
        ],
      );
    }

    void open(AuditRow check) => openPage<void>(
      context,
      AuditCheckScreen(books: books, check: '${check['check']}', year: year),
    );
    final found = Outcomes(checks).found.length;
    final gravest = AuditOutcomes.gravest(checks, standing: false);
    final earlier = {
      for (final check in rowsOf(before?['checks']))
        if (AuditOutcomes.countIn(check, standing: false) > 0) '${check['check']}': check,
    };
    String? besides(AuditRow check) => switch (earlier['${check['check']}']) {
      final one? => strings('legal.audit.years.before', {
        'n': one['capped'] == true
            ? strings('legal.audit.atLeast', {'n': formats.count(countOf(one['affected']))})
            : formats.count(countOf(one['affected'])),
      }),
      null => null,
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ...gripped(
          context,
          above: (grip) => Tile(
            title: strings('legal.audit.col.found'),
            about: days == year ? null : isolated(days),
            rank: Rank.lead,
            grip: grip,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  Text(formats.count(found), style: FigureSize.lead.style(context)),
                  CheckSkyline(
                    columnsOf(
                      strings,
                      formats,
                      checks,
                      (check) => AuditOutcomes.countIn(check, standing: false),
                    ),
                    says: made,
                    names: checkNames(strings),
                    atRest: ProseText(made, style: context.type.labelLarge),
                  ),
                  if (grip != null) AboveGrip(grip),
                ],
              ),
            ),
          ),
          below: gravest == null
              ? null
              : (grip) => FoundChecks(
                  AuditOutcomes.ofGravity(checks, gravest, standing: false),
                  title: strings('legal.audit.severity.$gravest'),
                  hue: AuditOutcomes.hueOf(gravest),
                  isBlock: gravest == 'urgent',
                  standing: false,
                  most: AuditOutcomes.mostOf(checks, standing: false),
                  besides: besides,
                  grip: grip,
                  onOpen: open,
                ),
          beneath: [how],
        ),
        AuditOutcomes(
          checks: checks,
          withheld: rowsOf(run['withheld']),
          leads: gravest,
          besides: besides,
          onClassify: mapOf(history['may'])['classify'] == true
              ? () => nameAccounts(context, books.auth, books.filters, books.companyId)
              : null,
          onOpen: open,
        ),
      ],
    );
  }
}

/// From which day to look back over a company's books.
class _LookBackSheet extends StatefulWidget {
  const _LookBackSheet({required this.books, required this.formedOn});

  final AuditBooks books;

  /// The entity's own formation date, where one is recorded.
  final String? formedOn;

  @override
  State<_LookBackSheet> createState() => _LookBackSheetState();
}

class _LookBackSheetState extends State<_LookBackSheet> with Acts {
  String? _from;

  /// From a day that is asked for, and not from the beginning.
  bool _isFromDay = false;

  Future<void> _begin() async {
    final begun = await act(
      () => widget.books.calls.startRun(
        companyId: widget.books.companyId!,
        span: 'history',
        from: _isFromDay ? _from : null,
      ),
    );
    if (begun && mounted) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    final formed = widget.formedOn;

    return ActSheet(
      title: strings('legal.audit.years.lookBackTitle'),
      follows: strings('legal.audit.years.lookBackBody'),
      action: strings('legal.audit.years.lookBack'),
      busy: busy,
      refusals: refusals,
      onDone: _isFromDay && _from == null ? null : _begin,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            ChoiceRow(
              formed == null
                  ? strings('legal.audit.years.fromEarliest')
                  : strings('legal.audit.years.fromFormation', {
                      'date': formatsOf(context).date(formed),
                    }),
              about: formed == null ? strings('legal.audit.years.noFormation') : null,
              isChosen: !_isFromDay,
              onTap: () => setState(() => _isFromDay = false),
            ),
            ChoiceRow(
              strings('legal.audit.years.fromDay'),
              isChosen: _isFromDay,
              onTap: () => setState(() => _isFromDay = true),
            ),
            if (_isFromDay)
              DayField(
                label: strings('legal.audit.years.from'),
                value: _from,
                required: true,
                to: todayHere(),
                onChanged: (day) => setState(() => _from = day),
              ),
          ],
        ),
      ],
    );
  }
}

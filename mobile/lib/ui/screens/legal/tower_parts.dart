/// The parts of the control tower on a handset, in the order they are read: what wants somebody,
/// the shares, what each company owes, the amounts, the work, and what the rules reach.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tower.dart';
import '../../kit/kit.dart' hide Figure, MetricKind;
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf, toneColor;
import 'area_pieces.dart' show LeadsOn;
import 'law_pieces.dart' show IfAny;
import 'scenario_words.dart' show liesIn;
import 'tower_pieces.dart';

int _whole(Object? value) => (value as num?)?.toInt() ?? 0;

String _tower(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('legal.tower.$key', args);

// ─── What wants somebody ───

/// The reader's own work, the first of it in full with the way to it, the next ones under it. What the page already leads
/// with is not said again.
class NeedsYou extends StatelessWidget {
  const NeedsYou(this.work, {super.key, required this.link, this.covered = const {}, this.grip});

  /// The `today` block of the answer.
  final Json work;
  final TowerLink link;

  /// The addresses of what stands above it.
  final Set<String> covered;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final every = rowsOf(work['items']);
    final items = [
      for (final item in every)
        if (!covered.contains(item['link'])) item,
    ];
    final all = _whole(mapOf(work['counts'])['total']);
    final open = link(work['link']);

    if (every.isEmpty) {
      return Tile(
        grip: grip,
        child: BesideGrip(
          grip,
          child: Headline(_tower(strings, 'needsYou'), about: _tower(strings, 'yoursNone')),
        ),
      );
    }

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                _tower(strings, 'yours'),
                beside: all == 0
                    ? null
                    : Text(formatsOf(context).count(all), style: FigureSize.head.style(context)),
              ),
            ),
            if (items.firstOrNull case final first?) _first(context, strings, first),
            if (items.length > 1)
              ShortList([
                for (final item in items.skip(1))
                  EntryRow(
                    name: _name(strings, item),
                    about: together(strings, [_far(strings, item), _about(strings, item)]),
                    goesOn: _opens(item) != null,
                    onTap: _opens(item),
                  ),
              ], first: 2),
            if (open != null) LeadsOn(_tower(strings, 'yoursAll'), open),
          ],
        ),
      ),
    );
  }

  Widget _first(BuildContext context, Strings strings, Json item) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      Text(_far(strings, item), style: context.type.titleMedium),
      MediaQuery.withClampedTextScaling(
        maxScaleFactor: 1.25,
        child: NameText(_name(strings, item), style: context.type.titleLarge),
      ),
      ProseText(_about(strings, item), style: context.type.bodySmall),
      if (_opens(item) case final open?)
        Padding(
          padding: const EdgeInsets.only(top: Space.two),
          child: Act(
            strings('legal.approval.look'),
            kind: ActKind.bone,
            isWide: true,
            onPressed: open,
          ),
        ),
    ],
  );

  // Work that is about no record is read where it is listed.
  VoidCallback? _opens(Json item) => link(item['link'] ?? '${work['link']}?task=${item['id']}');

  String _name(Strings strings, Json item) => isolated(
    item['is_title_withheld'] == true
        ? strings('legal.calendar.withheld')
        : saidOf(strings, item['title']) ?? '',
  );

  String _far(Strings strings, Json item) => item['on'] == null
      ? strings('legal.calendar.noDate')
      : howFar(strings, _whole(item['days_left']));

  String _about(Strings strings, Json item) => together(strings, [
    saidOf(strings, item['what'] ?? item['kind']),
    if (saidOf(strings, item['about']) case final String duty)
      strings('legal.inbox.forDuty', {'duty': named(duty)}),
    if (item['period_key'] != null) periodName(strings, item['period_key']),
    named(nameOf(strings, item['entity'])),
  ]);
}

/// What is late, has run out or waits for a decision anywhere among the companies: a line each with how much of it there is,
/// what is late before what is only near. Where all of it is of one company, that is said once.
class AcrossCompanies extends StatelessWidget {
  const AcrossCompanies(this.attention, {super.key, required this.title, required this.link});

  /// The `attention` block of the answer.
  final Json attention;
  final String title;
  final TowerLink link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(attention['rows']);
    final none = saidOf(strings, attention['none']);
    final whose = {
      for (final row in rows)
        for (final company in rowsOf(row['companies'])) nameOf(strings, company),
    };
    final only = whose.length == 1 && rows.length > 1 ? whose.single : null;

    return RowPanel(
      title: title,
      about: only == null ? null : isolated(only),
      foot: none == null ? null : ProseText(none, style: context.type.bodySmall),
      children: [
        ShortList([for (final row in rows) _row(context, strings, row, only)], first: 5),
      ],
    );
  }

  Widget _row(BuildContext context, Strings strings, Json row, String? only) {
    final companies = rowsOf(row['companies']);
    // One company's own list is where its row leads. Several are named under it, a line each.
    final open = link(row['link'] ?? (companies.length == 1 ? companies.single['link'] : null));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          lead: _Many(_whole(row['count']), isLate: row['pressing'] == 'late'),
          name: saidOf(strings, row['said']) ?? '',
          about: together(strings, [
            saidOf(strings, row['about']),
            if (companies.length == 1 && nameOf(strings, companies.single) != only)
              isolated(nameOf(strings, companies.single) ?? ''),
          ]).ifAny,
          goesOn: open != null,
          onTap: open,
        ),
        if (companies.length > 1)
          for (final company in companies)
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 50),
              child: EntryRow(
                name: isolated(nameOf(strings, company) ?? ''),
                figureText: formatsOf(context).count(_whole(company['count'])),
                goesOn: link(company['link']) != null,
                onTap: link(company['link']),
              ),
            ),
      ],
    );
  }
}

/// How many of one matter there are: whole on coral where it is late, a ring in amber where it is only near. The sentence
/// beside it says which.
class _Many extends StatelessWidget {
  const _Many(this.count, {required this.isLate});

  final int count;
  final bool isLate;

  @override
  Widget build(BuildContext context) {
    final hue = isLate ? context.hues.coral : context.hues.amber;

    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.25,
      child: Container(
        width: 42,
        height: 42,
        alignment: Alignment.center,
        decoration: bead(context, isLate ? hue.hue : null, edge: isLate ? null : hue.hue, width: 2),
        // The sentence beside it says the number too, and is heard once.
        child: ExcludeSemantics(
          child: Text(
            formatsOf(context).count(count),
            style: context.type.titleSmall?.copyWith(color: isLate ? hue.on : null),
          ),
        ),
      ),
    );
  }
}

// ─── Shares ───

/// A share, open on each input with its weight, what holds it back, what nobody can tell and the
/// same share for each company.
///
/// What nobody can tell is in neither half of the share. It is listed, so that it is not read as met.
class ShareFold extends StatelessWidget {
  const ShareFold(
    this.share, {
    super.key,
    required this.metric,
    required this.companies,
    required this.link,
  });

  final TowerFigure share;
  final Metric metric;
  final List<Json> companies;
  final TowerLink link;

  Json get _meta => metric.meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final pages = mapOf(_meta['pages']);
    final running = [
      for (final company in companies)
        if (company['is_running'] != false) company,
    ];

    return FoldedFigure(
      title: _tower(strings, share.label),
      said: _about(strings, formats),
      figure: FoldEnd(metric, kind: MetricKind.percent),
      beneath: _far(metric),
      children: [
        if (metric.isEstimate)
          if (metric.basisText(strings.isArabic, strings.or, strings('metric.estimateNote'))
              case final String basis)
            FoldSays([basis]),
        for (final input in rowsOf(_meta['inputs']))
          NamedFigure(
            inLanguage(strings, input['name'], input['name_ar']) ?? '',
            end: Text(
              _whole(input['of']) > 0
                  ? _tower(strings, 'ofCount', {
                      'met': isolated(formats.count(_whole(input['met']))),
                      'of': isolated(formats.count(_whole(input['of']))),
                    })
                  : _tower(strings, 'nothingToCount'),
              style: context.type.titleSmall,
            ),
            why: [
              inLanguage(strings, input['counts'], input['counts_ar']),
              together(strings, [
                '${_tower(strings, 'weight')}: ${formats.count(_whole(input['weight']))}',
                '${_tower(strings, 'notKnown')}: ${formats.count(_whole(input['unknown']))}',
              ]),
            ].nonNulls.join('\n'),
            onTap: link(pages[input['id']]),
            beneath: _whole(input['of']) == 0
                ? null
                : InHue(
                    (hues) => hues.teal,
                    child: Bullet(
                      value: _whole(input['met']).toDouble(),
                      of: _whole(input['of']).toDouble(),
                      high: 6,
                    ),
                  ),
          ),
        for (final (list, count, title) in const [
          ('blocking', 'blocking_count', 'holdsBack'),
          ('unknown', 'unknown_count', 'cannotTell'),
        ])
          if (rowsOf(_meta[list]) case final reasons when reasons.isNotEmpty)
            CountedRows(
              title: _tower(strings, title),
              rows: [for (final reason in reasons) _reason(strings, reason)],
              total: _whole(_meta[count]),
              link: link,
            ),
        for (final company in rowsOf(_meta['missing_fields']))
          NamedFigure(
            nameOf(strings, company) ?? '',
            end: null,
            why: _lacks(strings, formats, rowsOf(company['missing_fields'])),
            onTap: link(company['link']),
          ),
        if (running.length > 1) ...[
          for (final company in running)
            NamedFigure(
              nameOf(strings, company) ?? '',
              end: switch (partOf(company, share)) {
                final Metric own => MetricText(own, kind: MetricKind.percent, strong: true),
                null => null,
              },
              why: partOf(company, share) == null ? _tower(strings, 'notTurnedOn') : null,
              onTap: link(company['link']),
            ),
        ],
        if (inLanguage(strings, _meta['how_this_was_measured'], _meta['how_this_was_measured_ar'])
            case final String how)
          FoldSays([how]),
      ],
    );
  }

  /// How far of the whole it is, hatched where it is an estimate.
  static Widget? _far(Metric metric) => switch (metric.decimal) {
    final share? when metric.isAvailable => InHue(
      (hues) => hues.teal,
      child: Bullet(value: double.parse('$share'), of: 100, high: 10, isNotYet: metric.isEstimate),
    ),
    _ => null,
  };

  /// What there is to know of it before it is opened.
  String? _about(Strings strings, Formats formats) {
    if (_meta['blocking_count'] case final num held) {
      return together(strings, [
        if (held > 0) strings.plural('legal.tower.holding', held.toInt()),
        if (_whole(_meta['unknown_count']) case final untold when untold > 0)
          strings.plural('legal.tower.untold', untold),
      ]);
    }
    if (_meta['denominator'] case final num of) {
      return _tower(strings, 'detailsRecorded', {
        'met': formats.count(_whole(_meta['numerator'])),
        'of': formats.count(of),
      });
    }

    final short = [
      for (final input in rowsOf(_meta['inputs']))
        if (_whole(input['of']) > _whole(input['met']))
          ?inLanguage(strings, input['name'], input['name_ar']),
    ];

    return short.isEmpty ? null : _tower(strings, 'shortOf', {'names': formats.list(short)});
  }

  /// Two companies can keep the books of one entity, and then the book says which of them it is.
  TowerRow _reason(Strings strings, Json reason) => (
    title: inLanguage(strings, reason['about'], reason['about_ar']) ?? '',
    lines: [
      (
        text: together(strings, [named(nameOf(strings, reason['company'])), named(reason['book'])]),
        tone: null,
      ),
    ],
    link: reason['link'] as String?,
    quote: null,
    state: null,
    amounts: const [],
    opens: const [],
  );

  String _lacks(Strings strings, Formats formats, List<Json> fields) => fields.isEmpty
      ? _tower(strings, 'nothingMissing')
      : _tower(strings, 'stillMissing', {
          'names': formats.list([
            for (final field in fields) ?inLanguage(strings, field['name'], field['name_ar']),
          ]),
        });
}

// ─── What each company owes ───

/// How each count of a company's duties is named, and drawn when it is not nought.
const _counts = <(String key, String label, Urgency? tone)>[
  ('in_breach', 'inBreach', Urgency.danger),
  ('overdue', 'overdue', Urgency.danger),
  ('due_soon', 'dueSoon', null),
  ('at_risk', 'atRisk', Urgency.warning),
  ('unknown', 'complianceUnknown', null),
];

/// Every company with what it owes: its name, what is late or in breach in a word and a shape, the share shown to be met,
/// and a dot for each duty by how it stands. Opened, each count leads to the duties it counted. Those that owe nothing yet
/// are one line of names.
class CompaniesOwing extends StatelessWidget {
  const CompaniesOwing(this.companies, {super.key, required this.link});

  final List<Json> companies;
  final TowerLink link;

  static int _of(Json company, String key) => _whole(mapOf(company['duties'])[key]);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    bool owes(Json company) => _of(company, 'on_record') > 0;
    final idle = [
      for (final company in companies)
        if (!owes(company)) company,
    ];

    return RowPanel(
      title: _tower(strings, 'byCompany'),
      children: [
        for (final company in companies)
          if (owes(company)) _company(context, strings, company),
        if (idle.isNotEmpty)
          FoldRow(
            name: strings('legal.frame.withNothing'),
            about: liesIn(strings, [for (final company in idle) nameOf(strings, company)]),
            figureText: formatsOf(context).count(idle.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final company in idle)
                  EntryRow(
                    name: isolated(nameOf(strings, company) ?? ''),
                    about: _where(strings, company).ifAny,
                    goesOn: link(company['link']) != null,
                    onTap: link(company['link']),
                  ),
              ],
            ),
          ),
      ],
    );
  }

  String _where(Strings strings, Json company) => together(strings, [
    named(nameOf(strings, company['place'])),
    if (company['is_running'] == false)
      _tower(strings, 'notActive')
    else if (company['is_present'] == false)
      _tower(strings, 'elsewhere'),
    if (mapOf(company['places'])['covered'] == 0) _tower(strings, 'noRulesThere'),
  ]);

  Widget _company(BuildContext context, Strings strings, Json company) {
    final formats = formatsOf(context);
    final duties = mapOf(company['duties']);
    String counted(String key, String label) =>
        '${_tower(strings, label)}: ${formats.count(_whole(duties[key]))}';

    return FoldedFigure(
      title: isolated(nameOf(strings, company) ?? ''),
      state: switch (company) {
        _ when _of(company, 'in_breach') > 0 => NewsMark(
          counted('in_breach', 'inBreach'),
          news: News.critical,
        ),
        _ when _of(company, 'overdue') > 0 => NewsMark(
          counted('overdue', 'overdue'),
          news: News.critical,
        ),
        _ => null,
      },
      said: _where(strings, company),
      figure: FoldEnd(Metric.from(company['met']), kind: MetricKind.percent),
      beneath: DutiesByStanding(
        onRecord: _of(company, 'on_record'),
        met: _whole(mapOf(mapOf(company['met'])['meta'])['numerator']),
        breached: _of(company, 'in_breach'),
        atRisk: _of(company, 'at_risk'),
        unknown: _of(company, 'unknown'),
      ),
      children: [
        for (final (key, label, tone) in _counts)
          if (_whole(duties[key]) case final count)
            NamedFigure(
              _tower(strings, label),
              end: Text(
                formats.count(count),
                style: context.type.titleSmall?.copyWith(
                  color: count == 0 ? context.shades.text3 : toneColor(context, tone),
                ),
              ),
              onTap: count == 0 ? null : link(mapOf(duties['links'])[key]),
            ),
        if (link(company['link']) case final open?) LeadsOn(_tower(strings, 'openCompany'), open),
      ],
    );
  }
}

/// A dot for each duty by how it stands: shown to be met, in breach, at risk, a ring where nobody can tell, and quiet where
/// nothing is to be said of it yet. A duty that is late is one of them, so lateness is not drawn a second time.
class DutiesByStanding extends StatelessWidget {
  const DutiesByStanding({
    super.key,
    required this.onRecord,
    required this.met,
    required this.breached,
    required this.atRisk,
    required this.unknown,
  });

  final int onRecord;
  final int met;
  final int breached;
  final int atRisk;
  final int unknown;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rest = onRecord - met - breached - atRisk - unknown;
    final kinds = <(String, int, HueStep Function(Spectrum hues))>[
      (_tower(strings, 'inBreach'), breached, (hues) => hues.coral),
      (_tower(strings, 'atRisk'), atRisk, (hues) => hues.amber),
      (_tower(strings, 'compliant'), met, (hues) => hues.teal),
      (_tower(strings, 'complianceUnknown'), unknown, (hues) => hues.mute),
      (_tower(strings, 'onRecord'), rest < 0 ? 0 : rest, (hues) => hues.mute),
    ];

    return CountDots(
      kinds,
      unsure: const {3},
      says: [
        for (final (words, count, _) in kinds.take(4))
          if (count > 0) '$words: $count',
      ].join(strings.isArabic ? '، ' : ', '),
    );
  }
}

// ─── Amounts ───

/// An amount of one kind: what it is, in which currency and as at which day. Opened, it says what it
/// rests on, how the companies were brought into one currency, and each company's own amount or why
/// it has none. Each of those leads on to what it is made of.
///
/// No two of them are ever added. A tax the books recorded and a tax a rule works out are two answers
/// to two questions, and so are a penalty somebody imposed and one that is only possible.
class AmountFold extends StatelessWidget {
  const AmountFold(
    this.amount, {
    super.key,
    required this.metric,
    required this.companies,
    required this.link,
    required this.onParts,
  });

  final TowerFigure amount;
  final Metric metric;
  final List<Json> companies;
  final TowerLink link;

  /// Opens what this amount is made of for one company.
  final void Function(Json company, TowerFigure amount) onParts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final meta = metric.meta;
    final conversion = mapOf(meta['conversion']);
    final says = [
      if (!isShown(metric)) whyMissing(strings, metric),
      if (metric.isEstimate)
        ?metric.basisText(strings.isArabic, strings.or, strings('metric.estimateNote')),
      if (metric.isRange) strings('metric.rangeNote'),
      if (conversion['state'] != 'nothing_to_convert')
        [
          ?inLanguage(strings, conversion['said'], conversion['said_ar']),
          // A rate that is days old moved nothing on its own, and a reader should know its day.
          if (_whole(conversion['oldest_rate_age_days']) case final age when age > 0)
            strings.plural('legal.tower.ratesAged', age),
        ].join(' '),
    ];

    final own = [
      for (final company in companies)
        if (partOf(company, amount) case final has? when isShown(has)) (company, has),
    ];

    return FoldedFigure(
      title: _tower(strings, amount.label),
      said: together(strings, [
        inLanguage(strings, meta['amount_is_said'], meta['amount_is_said_ar']),
        if (mapOf(meta['period'])['key'] case final String period) periodName(strings, period),
        if (meta['as_of'] case final String day)
          _tower(strings, 'asOfLine', {'date': named(formats.date(day))}),
      ]),
      figure: FoldEnd(metric, otherwise: strings('legal.tower.notAdded')),
      // No sum of them is made, so each company's own stands in its place.
      beneath: isShown(metric) || own.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                for (final (company, has) in own)
                  NameAndFigure(
                    least: 0,
                    way: Directionality.of(context),
                    children: [
                      Text(isolated(nameOf(strings, company) ?? ''), style: context.type.bodySmall),
                      MetricText(has, style: context.type.titleSmall),
                    ],
                  ),
              ],
            ),
      children: [
        if (says.any((words) => words.isNotEmpty))
          FoldSays([
            for (final words in says)
              if (words.isNotEmpty) words,
          ]),
        for (final company in companies)
          if (partOf(company, amount) != null || opensOn(company, amount))
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                NamedFigure(
                  nameOf(strings, company) ?? '',
                  end: switch (partOf(company, amount)) {
                    final own? when isShown(own) => MetricText(own, strong: true),
                    _ => null,
                  },
                  why: switch (partOf(company, amount)) {
                    final own? when !isShown(own) => whyMissing(strings, own),
                    _ => null,
                  },
                  onTap: link(company['link']),
                ),
                if (opensOn(company, amount))
                  LeadsOn(openingWords(strings, amount), () => onParts(company, amount)),
              ],
            ),
      ],
    );
  }
}

// ─── Work ───

/// What is being worked on, a register a fold: how many, what to know before opening it, and each
/// one it counted. A register with nothing in it is named in the sentence beneath.
class WorkInHand extends StatelessWidget {
  const WorkInHand(this.figures, {super.key, required this.link});

  final Json figures;
  final TowerLink link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    Metric figure(String key) => Metric.from(figures[key]);
    final (tasks, stopped) = (figure('tasks_open'), figure('tasks_blocked'));
    final (cases, papers) = (figure('cases_open'), figure('licences_to_renew'));
    final changes = figure('regulatory_changes');
    String? some(String key, Object? count) =>
        _whole(count) > 0 ? strings.plural('legal.tower.$key', _whole(count)) : null;

    final registers = [
      (
        label: 'tasksOpen',
        metric: tasks,
        rows: workRows(strings, rowsOf(tasks.meta['rows'])),
        total: tasks.count,
        about: [
          if ((stopped.count ?? 0) > 0)
            '${_tower(strings, 'tasksBlocked')}: ${formats.count(stopped.count)}',
          some('withNobody', tasks.meta['without_anybody']),
        ],
      ),
      (
        label: 'casesOpen',
        metric: cases,
        rows: caseRows(strings, rowsOf(cases.meta['cases'])),
        total: cases.count,
        about: [some('casesLate', cases.meta['late'])],
      ),
      (
        label: 'licencesToRenew',
        metric: papers,
        rows: paperRows(strings, rowsOf(papers.meta['rows'])),
        total: _whole(papers.meta['on_record']),
        about: [
          if (papers.meta['window_days'] case final num days)
            _tower(strings, 'renewWindow', {'days': formats.count(days)}),
          some('withoutEnd', papers.meta['not_recorded']),
        ],
      ),
      (
        label: 'changesInLaw',
        metric: changes,
        rows: changeRows(strings, rowsOf(changes.meta['changes'])),
        total: _whole(changes.meta['waiting']),
        about: [some('changesSettled', changes.meta['settled'])],
      ),
    ].where((register) => isShown(register.metric)).toList();

    // One with nothing in it can still hold something nobody could tell, and that is not nothing.
    bool holds(({List<TowerRow> rows, Metric metric}) register) =>
        (register.metric.count ?? 0) > 0 || register.rows.isNotEmpty;
    final none = [
      for (final one in registers)
        if (!holds((rows: one.rows, metric: one.metric))) _tower(strings, one.label),
    ];

    return RowPanel(
      title: _tower(strings, 'workInHand'),
      children: [
        for (final one in registers)
          if (holds((rows: one.rows, metric: one.metric)))
            FoldedFigure(
              title: _tower(strings, one.label),
              said: together(strings, one.about),
              figure: FoldEnd(one.metric, kind: MetricKind.count),
              children: [
                if (one.rows.isNotEmpty)
                  CountedRows(rows: one.rows, total: one.total ?? one.rows.length, link: link),
              ],
            ),
        if (none.isNotEmpty)
          FoldSays([
            _tower(strings, 'noneNow', {'names': formats.list(none)}),
          ]),
      ],
    );
  }
}

// ─── Places ───

/// Where the companies answer to the law, whether approved rules are in force there, and what those
/// rules reach. A place opens the same page for it alone.
///
/// A place without rules has no share: what somebody recorded there by hand is no measure of it.
class PlacesInScope extends StatelessWidget {
  const PlacesInScope({
    super.key,
    required this.places,
    required this.uncovered,
    required this.coverage,
    required this.onPlace,
  });

  final List<Json> places;

  /// The places without approved rules, where the answer names no more than those.
  final List<Json> uncovered;
  final Json coverage;

  /// Opens the page for one place, or null where that is the one it is about already.
  final VoidCallback? Function(int id) onPlace;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final reached = [
      for (final reach in reaches)
        if (coverage[reach] is Map) (reach, mapOf(coverage[reach])),
    ];

    return RowPanel(
      title: _tower(strings, 'scope'),
      about: _tower(strings, uncovered.isEmpty ? 'noUncovered' : 'uncoveredBody'),
      children: [
        for (final place in places) _place(context, strings, place),
        if (places.isEmpty)
          for (final place in uncovered)
            EntryRow(
              name: nameOf(strings, place) ?? '${place['code']}',
              state: NewsMark(
                '${_tower(strings, 'rules')}: ${_tower(strings, 'hasNoRules')}',
                news: News.watch,
              ),
            ),
        if (reached.isNotEmpty)
          FoldRow(
            name: _tower(strings, 'reach'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (reach, block) in reached) _reach(context, strings, reach, block),
              ],
            ),
          ),
      ],
    );
  }

  /// A place with approved rules is as it should be and has no word for it. One without says so.
  Widget _place(BuildContext context, Strings strings, Json place) {
    final formats = formatsOf(context);
    final duties = mapOf(place['duties']);
    final covered = place['has_rules'] == true;
    final companies = rowsOf(place['companies']);
    final open = onPlace(idOf(place['id']));
    String counted(String key, String label) =>
        '${_tower(strings, label)}: ${formats.count(_whole(duties[key]))}';

    return EntryRow(
      name: isolated(nameOf(strings, place) ?? ''),
      figure: covered ? FoldEnd(Metric.from(place['met']), kind: MetricKind.percent) : null,
      goesOn: open != null,
      onTap: open,
      state: covered
          ? switch (duties) {
              _ when _whole(duties['in_breach']) > 0 => NewsMark(
                counted('in_breach', 'inBreach'),
                news: News.critical,
              ),
              _ when _whole(duties['overdue']) > 0 => NewsMark(
                counted('overdue', 'overdue'),
                news: News.critical,
              ),
              _ => null,
            }
          : NewsMark(
              '${_tower(strings, 'rules')}: ${_tower(strings, 'hasNoRules')}',
              news: News.watch,
            ),
      about: [
        together(strings, [
          counted('on_record', 'onRecord'),
          if (_whole(duties['in_breach']) > 0 && _whole(duties['overdue']) > 0)
            counted('overdue', 'overdue'),
        ]),
        companies.isEmpty
            ? _tower(strings, 'noCompanyThere')
            : formats.list([for (final company in companies) named(nameOf(strings, company))]),
      ].join('\n'),
    );
  }

  Widget _reach(BuildContext context, Strings strings, String reach, Json block) {
    final formats = formatsOf(context);
    final (covered, uncovered, unknown) = (
      _whole(block['covered']),
      _whole(block['uncovered']),
      _whole(block['unknown']),
    );
    final all = covered + uncovered + unknown;
    final unlisted = uncovered + unknown - rowsOf(block['missing']).length;

    return NamedFigure(
      _tower(strings, 'reachOf.$reach'),
      end: Text(
        all == 0
            ? _tower(strings, 'nothingToCount')
            : _tower(strings, 'ofCount', {
                'met': isolated(formats.count(covered)),
                'of': isolated(formats.count(all)),
              }),
        style: context.type.titleSmall,
      ),
      why: [
        ...whatIsLeftOut(strings, reach, block),
        if (unlisted > 0) strings.plural('legal.tower.more', unlisted),
      ].join('\n'),
      beneath: all == 0
          ? null
          : InHue(
              (hues) => hues.sky,
              child: Bullet(value: covered.toDouble(), of: all.toDouble(), high: 6),
            ),
    );
  }
}

// ─── What nobody has a figure for ───

/// The figures there are none of: one line that names them, and opened, the reason each shares.
class NotMeasured extends StatelessWidget {
  const NotMeasured(this.missing, {super.key});

  final List<({String why, List<String> labels})> missing;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final labels = [for (final one in missing) ...one.labels];

    return Tile(
      padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.one),
      child: FoldRow(
        name: _tower(strings, 'notMeasured'),
        about: strings.isArabic ? labels.join('، ') : labels.join(', '),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            for (final (:why, :labels) in missing)
              FoldSays([why], title: formatsOf(context).list(labels)),
          ],
        ),
      ),
    );
  }
}

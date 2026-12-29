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
import '../../../theme/app_theme.dart';
import '../../kit/kit.dart' show Bento, CountDots, Headline, Signs, Span, Tile, Wide;
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FirstFew, FootButton, LinkLine, RowTile;
import 'paper_pieces.dart';
import 'tower_pieces.dart';

int _whole(Object? value) => (value as num?)?.toInt() ?? 0;

String _tower(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('legal.tower.$key', args);

// ─── What wants somebody ───

/// The reader's own work first, then what is late, has run out or waits for a decision anywhere
/// among the companies.
class NeedsYou extends StatelessWidget {
  const NeedsYou({super.key, required this.today, required this.attention, required this.link});

  /// The `today` block of the answer.
  final Json? today;

  /// The `attention` block.
  final Json? attention;
  final TowerLink link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final items = rowsOf(today?['items']);

    final wanted = rowsOf(attention?['rows']);
    final none = saidOf(strings, attention?['none']);

    // The reader's own work is a list; what waits anywhere among the companies stands beside each other in fields, as
    // many dots in each as there are of it.
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (today case final Json work)
          Panel(
            title: _tower(strings, 'needsYou'),
            note: items.isEmpty ? _tower(strings, 'yoursNone') : _tower(strings, 'yours'),
            most: 3,
            rows: [for (final item in items) _yours(context, strings, item, work)],
            foot: switch (link(work['link'])) {
              final open? when items.isNotEmpty => FootButton(
                _tower(strings, 'yoursAll'),
                open,
                after: Signs.onward,
              ),
              _ => null,
            },
          ),
        if (attention != null) ...[
          Padding(
            padding: const EdgeInsets.fromLTRB(6, Space.four, 6, Space.one),
            child: Headline(_tower(strings, today == null ? 'needsYou' : 'across')),
          ),
          FirstFew(
            count: wanted.length,
            most: wanted.length <= 6 ? 6 : 4,
            builder: (context, shown, more) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Bento([
                  for (final row in wanted.take(shown))
                    // Several companies are named in it, each the way to its own.
                    Span(
                      rowsOf(row['companies']).length > 1 ? Wide.half : Wide.pair,
                      child: _wanted(context, strings, row),
                    ),
                ]),
                ...more,
              ],
            ),
          ),
          if (none != null)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 6),
              child: ProseText(none, style: context.type.bodySmall),
            ),
        ],
      ],
    );
  }

  Widget _yours(BuildContext context, Strings strings, Json item, Json work) {
    final late = mapOf(item['due'])['code'] == 'overdue';

    return RowTile(
      title: isolated(
        item['is_title_withheld'] == true
            ? strings('legal.calendar.withheld')
            : saidOf(strings, item['title']) ?? '',
      ),
      // Work that is about no record is read where it is listed.
      onTap: link(item['link'] ?? '${work['link']}?task=${item['id']}'),
      lines: [
        together(strings, [
          saidOf(strings, item['what'] ?? item['kind']),
          if (saidOf(strings, item['about']) case final String duty)
            strings('legal.inbox.forDuty', {'duty': named(duty)}),
          if (item['period_key'] != null) periodName(strings, item['period_key']),
          named(nameOf(strings, item['entity'])),
        ]),
      ],
      children: [
        SaidText((
          text: item['on'] == null
              ? strings('legal.calendar.noDate')
              : howFar(strings, _whole(item['days_left'])),
          tone: late ? Urgency.danger : null,
        )),
      ],
    );
  }

  Widget _wanted(BuildContext context, Strings strings, Json row) {
    final formats = formatsOf(context);
    final companies = rowsOf(row['companies']);
    final small = context.type.bodySmall;
    // One company's own list is where its row leads. Several are named under it, a line each.
    final open = link(row['link'] ?? (companies.length == 1 ? companies.single['link'] : null));
    final isLate = row['pressing'] == 'late';
    final said = saidOf(strings, row['said']) ?? '';

    return Tile(
      padding: EdgeInsets.zero,
      child: InkWell(
        onTap: open,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 12, 14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: CountDots([
                      (
                        said,
                        _whole(row['count']),
                        isLate ? (hues) => hues.coral : (hues) => hues.amber,
                      ),
                    ], says: said),
                  ),
                  if (open != null)
                    Icon(Signs.onward, size: 16, color: context.shades.text3)
                  else
                    const SizedBox(width: 16),
                ],
              ),
              const SizedBox(height: Space.three),
              // Late is a word in the sentence as well, so its hue is never the only sign of it.
              ProseText(said, style: context.type.titleSmall),
              if (saidOf(strings, row['about']) case final String about)
                ProseText(about, style: small),
              if (companies.length == 1)
                Padding(
                  padding: const EdgeInsets.only(top: Space.one),
                  child: Text(isolated(nameOf(strings, companies.single) ?? ''), style: small),
                )
              else
                for (final company in companies)
                  if (together(strings, [
                        named(nameOf(strings, company)),
                        formats.count(_whole(company['count'])),
                      ])
                      case final words)
                    if (link(company['link']) case final open?)
                      LinkLine(words, open)
                    else
                      ProseText(words, style: small),
            ],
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
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
            ),
            why: [
              inLanguage(strings, input['counts'], input['counts_ar']),
              together(strings, [
                '${_tower(strings, 'weight')}: ${formats.count(_whole(input['weight']))}',
                '${_tower(strings, 'notKnown')}: ${formats.count(_whole(input['unknown']))}',
              ]),
            ].nonNulls.join('\n'),
            onTap: link(pages[input['id']]),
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

/// Every company one under the other: how much of what it owes is shown to be met, and each count of
/// its duties, which opens the ones it counted.
class CompaniesOwing extends StatelessWidget {
  const CompaniesOwing(this.companies, {super.key, required this.link});

  final List<Json> companies;
  final TowerLink link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return Panel(
      title: _tower(strings, 'byCompany'),
      rows: [
        for (final company in companies)
          if (mapOf(company['duties']) case final duties)
            FoldedFigure(
              title: isolated(nameOf(strings, company) ?? ''),
              said: together(strings, [
                named(nameOf(strings, company['place'])),
                if (company['is_running'] == false)
                  _tower(strings, 'notActive')
                else if (company['is_present'] == false)
                  _tower(strings, 'elsewhere'),
                if (mapOf(company['places'])['covered'] == 0) _tower(strings, 'noRulesThere'),
                for (final (key, label, tone) in _counts)
                  if (tone == Urgency.danger && _whole(duties[key]) > 0)
                    '${_tower(strings, label)}: ${formats.count(_whole(duties[key]))}',
              ]),
              figure: FoldEnd(Metric.from(company['met']), kind: MetricKind.percent),
              children: [
                for (final (key, label, tone) in _counts)
                  if (_whole(duties[key]) case final count)
                    NamedFigure(
                      _tower(strings, label),
                      end: Text(
                        formats.count(count),
                        style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                          fontWeight: count == 0 ? FontWeight.w500 : FontWeight.w500,
                          fontFeatures: const [FontFeature.tabularFigures()],
                          color: count == 0
                              ? PremierColors.of(context).muted
                              : toneColor(context, tone),
                        ),
                      ),
                      onTap: count == 0 ? null : link(mapOf(duties['links'])[key]),
                    ),
                if (link(company['link']) case final open?)
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    child: LinkLine(_tower(strings, 'openCompany'), open),
                  ),
              ],
            ),
      ],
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

    return FoldedFigure(
      title: _tower(strings, amount.label),
      said: together(strings, [
        inLanguage(strings, meta['amount_is_said'], meta['amount_is_said_ar']),
        if (mapOf(meta['period'])['key'] case final String period) periodName(strings, period),
        if (meta['as_of'] case final String day)
          _tower(strings, 'asOfLine', {'date': named(formats.date(day))}),
      ]),
      figure: FoldEnd(metric, otherwise: _tower(strings, 'notAdded')),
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
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    child: LinkLine(openingWords(strings, amount), () => onParts(company, amount)),
                  ),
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

    return Panel(
      title: _tower(strings, 'workInHand'),
      rows: [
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
    final theme = Theme.of(context);
    final reached = [
      for (final reach in reaches)
        if (coverage[reach] is Map) (reach, mapOf(coverage[reach])),
    ];

    return Panel(
      title: _tower(strings, 'scope'),
      note: _tower(strings, uncovered.isEmpty ? 'noUncovered' : 'uncoveredBody'),
      rows: [
        for (final place in places) _place(context, strings, place),
        if (places.isEmpty)
          for (final place in uncovered)
            PanelRow(
              children: [
                Text(
                  nameOf(strings, place) ?? '${place['code']}',
                  style: theme.textTheme.bodyMedium,
                ),
              ],
            ),
        if (reached.isNotEmpty)
          FoldedPart(
            title: _tower(strings, 'reach'),
            children: [
              for (final (index, (reach, block)) in reached.indexed) ...[
                if (index > 0) const SizedBox(height: 14),
                ..._reach(context, strings, reach, block),
              ],
            ],
          ),
      ],
    );
  }

  Widget _place(BuildContext context, Strings strings, Json place) {
    final formats = formatsOf(context);
    final duties = mapOf(place['duties']);
    final covered = place['has_rules'] == true;
    final companies = rowsOf(place['companies']);

    return RowTile(
      title: isolated(nameOf(strings, place) ?? ''),
      figure: FoldEnd(Metric.from(place['met']), kind: MetricKind.percent),
      onTap: onPlace(idOf(place['id'])),
      chips: [
        StatusChip(
          '${_tower(strings, 'rules')}: ${_tower(strings, covered ? 'hasRules' : 'hasNoRules')}',
          tone: covered ? PremierColors.of(context).positive : PremierColors.of(context).warning,
        ),
      ],
      lines: [
        companies.isEmpty
            ? _tower(strings, 'noCompanyThere')
            : formats.list([for (final company in companies) named(nameOf(strings, company))]),
      ],
      children: [
        Wrap(
          spacing: Space.two,
          runSpacing: 2,
          children: [
            for (final (key, label, tone) in const [
              ('on_record', 'onRecord', null),
              ('in_breach', 'inBreach', Urgency.danger),
              ('overdue', 'overdue', Urgency.danger),
            ])
              if (key == 'on_record' || _whole(duties[key]) > 0)
                Counted(_tower(strings, label), formats.count(_whole(duties[key])), tone: tone),
          ],
        ),
      ],
    );
  }

  List<Widget> _reach(BuildContext context, Strings strings, String reach, Json block) {
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final (covered, uncovered, unknown) = (
      _whole(block['covered']),
      _whole(block['uncovered']),
      _whole(block['unknown']),
    );
    final all = covered + uncovered + unknown;
    final unlisted = uncovered + unknown - rowsOf(block['missing']).length;

    return [
      Fact(
        _tower(strings, 'reachOf.$reach'),
        all == 0
            ? _tower(strings, 'nothingToCount')
            : _tower(strings, 'ofCount', {
                'met': isolated(formats.count(covered)),
                'of': isolated(formats.count(all)),
              }),
      ),
      for (final line in [
        ...whatIsLeftOut(strings, reach, block),
        if (unlisted > 0) strings.plural('legal.tower.more', unlisted),
      ])
        ProseText(line, style: theme.textTheme.bodySmall),
    ];
  }
}

// ─── What nobody has a figure for ───

/// The figures there are none of, each named, under the reason they share.
class NotMeasured extends StatelessWidget {
  const NotMeasured(this.missing, {super.key});

  final List<({String why, List<String> labels})> missing;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Panel(
      title: _tower(Strings.of(context), 'notMeasured'),
      rows: [
        for (final (:why, :labels) in missing)
          PanelRow(
            children: [
              for (final label in labels)
                Text(
                  label,
                  style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
                ),
              ProseText(why, style: theme.textTheme.bodySmall),
            ],
          ),
      ],
    );
  }
}

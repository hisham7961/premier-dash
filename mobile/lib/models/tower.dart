/// What the control tower says in words, from what the server sends: what each figure is called and
/// where a company's own part of it is, the figures nobody has, and the registers it counted.
///
/// The rules are the web's (`controlTower.js`, `towerRegisters.js` and `rulesReach.js` in
/// `resources/js/lib`), so that both clients name the same figures under the same reasons.
library;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'duties.dart';
import 'json.dart';
import 'metric.dart';
import 'papers.dart';
import 'sources.dart' show howItDiffers;

/// A figure of the group, what it is called, and which part of a company's row is its own.
typedef TowerFigure = ({String key, String label, String? part});

/// Shares, each worked out from what it names. None of them is made of another.
const towerShares = <TowerFigure>[
  (key: 'audit_readiness', label: 'auditReadiness', part: 'ready'),
  (key: 'legal_health', label: 'legalHealth', part: 'affairs'),
  (key: 'data_completeness', label: 'dataCompleteness', part: 'complete'),
];

/// Amounts, each of one kind: what the books hold, what rules estimate, what an authority asked for.
const towerAmounts = <TowerFigure>[
  (key: 'tax_recorded', label: 'taxRecorded', part: 'tax_recorded'),
  (key: 'estimated_tax_liability', label: 'taxLiability', part: 'tax_estimated'),
  (key: 'penalties_imposed', label: 'penaltiesImposed', part: 'penalties_imposed'),
  (key: 'potential_penalty_exposure', label: 'penaltyExposure', part: 'penalties_possible'),
  (key: 'legal_cost_incurred', label: 'costIncurred', part: 'cost_incurred'),
  (key: 'legal_cost_committed', label: 'costCommitted', part: 'cost_committed'),
  (key: 'legal_cost_forecast', label: 'costForecast', part: null),
];

const _registers = <TowerFigure>[
  (key: 'licences_to_renew', label: 'licencesToRenew', part: null),
  (key: 'cases_open', label: 'casesOpen', part: null),
  (key: 'critical_legal_risks', label: 'criticalRisks', part: null),
  (key: 'regulatory_changes', label: 'changesInLaw', part: null),
  (key: 'source_changes_to_review', label: 'sourceChanges', part: null),
  (key: 'cross_border_to_review', label: 'crossBorderToReview', part: null),
];

/// There is something to draw: a figure, or the two bounds of one.
bool isShown(Metric? metric) => metric != null && (metric.isAvailable || metric.isRange);

/// What a company has of a figure. Null where that part of the center is off for it.
Metric? partOf(Json company, TowerFigure figure) =>
    company[figure.part] is Map ? Metric.from(company[figure.part]) : null;

/// A projection is not made of anything of its own, and opens on what it was worked out from.
const _workedOutFrom = {'legal_cost_forecast': 'cost_incurred'};

bool isWorkedOut(TowerFigure amount) => _workedOutFrom.containsKey(amount.key);

/// Whether [company] has something that this amount opens on.
bool opensOn(Json company, TowerFigure amount) =>
    switch (company[_workedOutFrom[amount.key] ?? amount.part]) {
      final Map<dynamic, dynamic> own => isShown(Metric.from(own)),
      _ => false,
    };

/// What the way to the parts of an amount is called.
String openingWords(Strings strings, TowerFigure amount) =>
    strings(isWorkedOut(amount) ? 'legal.tower.madeOf.openForecast' : 'legal.tower.madeOf.open');

/// The shares somebody could work out.
List<TowerFigure> sharesShown(Json figures) => [
  for (final share in towerShares)
    if (isShown(Metric.from(figures[share.key]))) share,
];

/// An amount is shown where the group has one, and where only its companies do.
List<TowerFigure> amountsShown(Json figures, List<Json> companies) => [
  for (final amount in towerAmounts)
    if (figures[amount.key] != null)
      if (isShown(Metric.from(figures[amount.key])) ||
          companies.any((company) => isShown(partOf(company, amount))))
        amount,
];

/// The figures nobody has, under the reason they share.
///
/// A part of the center that is turned off, an amount this reader may not see and a register nobody
/// wrote in all end here by name. Left out, each of them would read as nought.
List<({String why, List<String> labels})> figuresMissing(
  Strings strings,
  Json figures,
  List<Json> companies,
) {
  final shown = {for (final amount in amountsShown(figures, companies)) amount.key};
  final said = <String, List<String>>{};

  for (final figure in [...towerShares, ...towerAmounts, ..._registers]) {
    if (figures[figure.key] == null || shown.contains(figure.key)) continue;
    final metric = Metric.from(figures[figure.key]);
    if (isShown(metric)) continue;

    said
        .putIfAbsent(whyMissing(strings, metric), () => [])
        .add(strings('legal.tower.${figure.label}'));
  }

  return [for (final MapEntry(:key, :value) in said.entries) (why: key, labels: value)];
}

String whyMissing(Strings strings, Metric metric) =>
    metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
    strings('metric.unavailable');

// ─── What it counted ───

/// A line of a register: what it is, what to know of it, and what it opens.
typedef TowerRow = ({
  String title,
  List<Said> lines,
  String? link,

  /// What somebody wrote about it, in their own words.
  String? quote,
  Said? state,
  List<Metric> amounts,

  /// What else it leads to, by name.
  List<(String words, String link)> opens,
});

TowerRow _row({
  required String? title,
  required Object? link,
  List<Said> lines = const [],
  String? quote,
  Said? state,
  List<Metric> amounts = const [],
  List<(String, String)> opens = const [],
}) => (
  title: title ?? '',
  lines: [
    for (final line in lines)
      if (line.text.isNotEmpty) line,
  ],
  link: link as String?,
  quote: quote,
  state: state,
  amounts: amounts,
  opens: opens,
);

Said _plain(String? text) => (text: text ?? '', tone: null);

String _name(Strings strings, Object? thing) => named(nameOf(strings, thing));

int? _whole(Object? value) => (value as num?)?.toInt();

List<TowerRow> workRows(Strings strings, List<Json> tasks) {
  final formats = Formats(strings.locale.languageCode);

  return [
    for (final task in tasks)
      _row(
        title: task['is_title_withheld'] == true
            ? strings('legal.calendar.withheld')
            : saidOf(strings, task['title']),
        link: task['link'],
        lines: [
          _plain(
            together(strings, [saidOf(strings, task['what']), _name(strings, task['company'])]),
          ),
          _plain(
            together(strings, [
              task['holder'] == null ? strings('legal.tower.nobodyDoesIt') : named(task['holder']),
              if (task['on'] case final String day)
                strings('legal.tower.wantedBy', {'date': named(formats.date(day))}),
            ]),
          ),
        ],
        quote: task['because'] as String?,
        state: (
          text: saidOf(strings, task['state']) ?? '',
          tone: mapOf(task['state'])['code'] == 'blocked' ? Urgency.warning : null,
        ),
      ),
  ];
}

List<TowerRow> caseRows(Strings strings, List<Json> cases) {
  final formats = Formats(strings.locale.languageCode);

  return [
    for (final one in cases)
      _row(
        title:
            '${strings('legal.risk.caseType.${one['type']}')}: '
            '${strings('legal.risk.caseStage.${one['stage']}')}',
        link: one['link'],
        lines: [
          _plain(together(strings, [_name(strings, one['company']), _name(strings, one['place'])])),
          if (one['next_on'] case final String day)
            (
              text: strings(
                one['next_is'] == 'hearing' ? 'legal.tower.nextHearing' : 'legal.tower.nextAnswer',
                {'date': named(formats.date(day))},
              ),
              tone: one['is_late'] == true ? Urgency.danger : null,
            )
          else
            _plain(strings('legal.tower.noNextDate')),
        ],
        amounts: [for (final amount in rowsOf(one['exposure'])) Metric.from(amount)],
      ),
  ];
}

List<TowerRow> paperRows(Strings strings, List<Json> papers) {
  final formats = Formats(strings.locale.languageCode);

  Said ends(Json paper) {
    final day = paper['expires_on'];
    if (day is! String) return _plain(strings('legal.tower.noEndDate'));
    final gone = paper['state'] == 'expired';

    return (
      text: together(strings, [
        strings(gone ? 'legal.tower.ranOutOn' : 'legal.tower.runsOutOn', {
          'date': named(formats.date(day)),
        }),
        howFar(strings, _whole(paper['days_left']) ?? 0),
      ]),
      tone: gone ? Urgency.danger : null,
    );
  }

  return [
    for (final paper in papers)
      if (mapOf(paper['evidence']) case final evidence)
        _row(
          title:
              inLanguage(strings, paper['label'], paper['label_ar']) ??
              strings('legal.tower.paperKind.${paper['kind']}'),
          link: paper['link'],
          lines: [
            _plain(
              together(strings, [
                _name(strings, paper['company']),
                _name(strings, paper['authority']),
                _name(strings, paper['place']),
                named(paper['number']),
              ]),
            ),
            ends(paper),
            _plain(saidOf(strings, paper['withheld_because'])),
            // Whether a paper backs it is itself withheld from whoever may not read papers.
            if (evidence['state'] == 'none') _plain(strings('legal.tower.noPaper')),
            if (evidence['state'] == 'withheld')
              _plain(inLanguage(strings, evidence['note'], evidence['note_ar'])),
          ],
          opens: [
            if (evidence['link'] case final String link) (strings('legal.tower.paper'), link),
          ],
        ),
  ];
}

List<TowerRow> changeRows(Strings strings, List<Json> changes) {
  final formats = Formats(strings.locale.languageCode);

  return [
    for (final change in changes)
      _row(
        title: nameOf(strings, change['source']),
        link: change['link'],
        lines: [
          _plain(
            together(strings, [
              strings('legal.tower.changeFound', {
                'date': named(formats.date(change['found_on'] as String?)),
              }),
              if (change['difference'] != null) howItDiffers(strings, change['difference']),
              if (change['takes_effect_on'] case final String day)
                strings('legal.tower.changeTakesEffect', {'date': named(formats.date(day))}),
            ]),
          ),
          _plain(saidOf(strings, change['kind'])),
          _plain(saidOf(strings, change['impact'])),
          if (rowsOf(change['companies']) case final companies when companies.isNotEmpty)
            _plain(
              strings('legal.tower.changeConcerns', {
                'names': formats.list([for (final company in companies) _name(strings, company)]),
              }),
            ),
        ],
        opens: [
          if (change['source_link'] case final String link)
            (strings('legal.tower.officialText'), link),
        ],
      ),
  ];
}

// ─── How far the rules reach ───

/// What approved rules are asked to cover, in the order it is read.
const reaches = ['places', 'company_kinds', 'activities', 'subjects'];

/// Which of one of [reaches] no approved rule says anything about, and which of them nobody could
/// tell, from its block of the answer.
List<String> whatIsLeftOut(Strings strings, String reach, Json block) {
  final formats = Formats(strings.locale.languageCode);
  final missing = rowsOf(block['missing']);
  List<Json> ofState(String state) => [
    for (final one in missing)
      if (one['state'] == state) one,
  ];

  // The place itself, or a kind of company or an activity in it.
  String called(Json one) {
    final what = one['form'] ?? one['label'];
    if (what == null) return _name(strings, one['place'] ?? one['company']);

    return one['place'] == null
        ? named(what)
        : strings('legal.tower.inPlace', {
            'what': named(what),
            'place': _name(strings, one['place']),
          });
  }

  final (without, untold) = (ofState('uncovered'), ofState('unknown'));

  // Subjects are missing by the dozen in one place, so they are listed under its name.
  final subjects = <int, (String place, List<String> subjects)>{};
  if (reach == 'subjects') {
    for (final one in without) {
      subjects
          .putIfAbsent(idOf(mapOf(one['place'])['id']), () => (_name(strings, one['place']), []))
          .$2
          .add(strings('legal.topic.${one['subject']}'));
    }
  }

  return [
    for (final (place, missing) in subjects.values)
      strings('legal.tower.notCoveredThere', {'place': place, 'names': formats.list(missing)}),
    if (reach != 'subjects' && without.isNotEmpty)
      strings('legal.tower.notCovered', {
        'names': formats.list([for (final one in without) called(one)]),
      }),
    if (untold.isNotEmpty)
      strings('legal.tower.coverageUnknown', {
        'names': formats.list([for (final one in untold) called(one)]),
      }),
  ];
}

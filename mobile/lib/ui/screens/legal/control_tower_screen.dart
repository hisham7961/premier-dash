/// How the group stands with the law today: the share of duties shown to be met with what is known to be wrong
/// gripping into it, what wants somebody, and beneath them what each company owes and what the rules reach.
///
/// Every figure is read from the server as at now and none is worked out here. One nobody can give
/// arrives with its reason and is named at the foot under it: left out, it would be read as nought.
/// Where no approved rules reach, the share is a word, because a share of nothing would read as a
/// clean one.
library;

import 'package:intl/intl.dart' show DateFormat;
import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tower.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Figure, MetricKind;
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'amount_parts_screen.dart';
import 'area_pieces.dart' show LeadsOn, SmallWords, gripped;
import 'duty_pieces.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'tower_parts.dart';
import 'tower_pieces.dart';

class ControlTowerScreen extends StatelessWidget {
  const ControlTowerScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.overview,
    title: Strings.of(context)('legal.title'),
    auth: auth,
    filters: filters,
    follows: const {ViewPart.place},
    hasSides: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        rows: 5,
        panel: true,
        load: () =>
            LegalRepository(auth.api)
                .controlTower(companies: filters.companyIds.toList(), view: subject.view),
        builder: (context, answer) => _Tower(
          data: mapOf(answer['data']),
          meta: mapOf(answer['meta']),
          viewed: subject.viewed,
          link: (address) => legalLink(context, address as String?, auth: auth, filters: filters),
          onParts: (company, amount) => openPage<void>(
            context,
            AmountPartsScreen(
              auth: auth,
              filters: filters,
              company: company,
              amount: amount,
              view: subject.view,
            ),
          ),
          onPlace: (id) => filters.legal.place == id ? null : () => filters.legal.choosePlace(id),
        ),
      ),
    ],
  );
}

class _Tower extends StatelessWidget {
  const _Tower({
    required this.data,
    required this.meta,
    required this.viewed,
    required this.link,
    required this.onParts,
    required this.onPlace,
  });

  final Json data;
  final Json meta;

  /// One place is being read, so a page with nothing on it is not an empty center.
  final bool viewed;
  final TowerLink link;
  final void Function(Json company, TowerFigure amount) onParts;
  final VoidCallback? Function(int id) onPlace;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('legal.tower.$key', args);

    final figures = mapOf(data['figures']);
    final scope = mapOf(data['scope']);
    final companies = rowsOf(data['companies']);
    final score = Metric.from(figures['compliance_score']);
    final shares = sharesShown(figures);
    final amounts = amountsShown(figures, companies);
    final missing = figuresMissing(strings, figures, companies);
    final nobody = Metric.from(figures['legal_entities_live']).count == 0 && companies.isEmpty;

    final found = mapOf(data['confirmed_critical']);
    final isWrong = (found['count'] ?? 0) != 0;
    final today = mapOrNull(data['today']);
    final attention = mapOrNull(data['attention']);
    // What the reader is asked to do about what is wrong stands with it, and is not said a second time among their work.
    final asked = isWrong ? _asked(strings, today, found) : const <String, List<String>>{};
    Widget wrong([Cuts? grip]) => ConfirmedFindings(
      found,
      link: link,
      named: true,
      grip: grip,
      asked: asked,
      today: switch (data['as_of']) {
        final String at => DateFormat(
          'yyyy-MM-dd',
          'en',
        ).format(Formats.toBusiness(DateTime.parse(at))),
        _ => null,
      },
    );
    Widget lead([Cuts? grip]) => _Standing(
      figures,
      leavesOut: score.isEstimate && _basisOf(strings, score) != null
          ? [_basisOf(strings, score)]
          : _excluded(context, strings, score),
      asOf: data['as_of'] as String?,
      soon: meta['due_soon_days'] as num? ?? 30,
      onDuties: link(LegalModule.status.address),
      grip: grip,
    );
    Widget yours([Cuts? grip]) =>
        NeedsYou(today!, link: link, covered: asked.keys.toSet(), grip: grip);

    if (nobody) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (isWrong) wrong(),
          StateBlock(
            state: LoadState.empty,
            title: t('emptyTitle'),
            body: viewed ? strings('legal.view.nothing') : t('emptyBody'),
          ),
        ],
      );
    }

    return Sides([
      // A share of ninety-eight says nothing about the breach it left out, so what is known to be wrong stands above it, and
      // holds on to it. Where nothing is, the reader's own work does.
      ...gripped(
        context,
        above: isWrong ? wrong : lead,
        below: isWrong
            ? lead
            : today != null
            ? yours
            : null,
        deep: 66,
      ),
      if (isWrong && today != null) yours(),
      if (attention != null)
        AcrossCompanies(attention, title: t(today == null ? 'needsYou' : 'across'), link: link),
      if (companies.isNotEmpty) Aside(CompaniesOwing(companies, link: link)),
      Aside(WorkInHand(figures, link: link)),
      if (shares.isNotEmpty)
        Aside(
          RowPanel(
            title: t('readiness'),
            children: [
              for (final share in shares)
                ShareFold(
                  share,
                  metric: Metric.from(figures[share.key]),
                  companies: companies,
                  link: link,
                ),
            ],
          ),
        ),
      if (amounts.isNotEmpty)
        RowPanel(
          title: t('amounts'),
          // A year of every company's books is behind these, so they are kept between readings.
          about: switch (mapOf(mapOf(figures['tax_recorded'])['meta'])['worked_out_at']) {
            final String at => t('workedOutAt', {
              'when': isolated(formatsOf(context).dateTime(at)),
            }),
            _ => null,
          },
          children: [
            for (final amount in amounts)
              AmountFold(
                amount,
                metric: Metric.from(figures[amount.key]),
                companies: companies,
                link: link,
                onParts: onParts,
              ),
          ],
        ),
      Aside(
        PlacesInScope(
          places: rowsOf(data['places']),
          uncovered: rowsOf(scope['jurisdictions_without_a_pack']),
          coverage: mapOf(data['coverage_by_kind']),
          onPlace: onPlace,
        ),
      ),
      if (missing.isNotEmpty) NotMeasured(missing),
      ExplainNotes([
        inLanguage(strings, scope['of_the_whole_company'], scope['of_the_whole_company_ar']),
        ..._leftOut(context, strings, scope),
        meta['coverage_note'],
        meta['score_note'],
        saidOf(strings, mapOf(score.meta['method'])['how_this_was_measured']),
        meta['legal_cost_note'],
      ]),
    ]);
  }

  /// What waits for this reader about what is confirmed wrong, by the address of its record.
  static Map<String, List<String>> _asked(Strings strings, Json? today, Json found) {
    final wrong = {for (final item in rowsOf(found['items'])) ConfirmedFindings.addressOf(item)};
    final said = <String, List<String>>{};
    for (final item in rowsOf(today?['items'])) {
      if (!wrong.contains(item['link'])) continue;
      said
          .putIfAbsent(item['link'] as String, () => [])
          .add(saidOf(strings, item['what'] ?? item['kind']) ?? '');
    }

    return said;
  }

  static int _count(Metric score, String key) => (score.meta[key] as num?)?.toInt() ?? 0;

  static String? _basisOf(Strings strings, Metric score) =>
      score.basisText(strings.isArabic, strings.or, strings('metric.estimateNote'));

  /// The duties the share leaves out, each kind with how many of them there are.
  static List<String> _excluded(BuildContext context, Strings strings, Metric score) {
    final formats = formatsOf(context);

    return [
      if (_count(score, 'excluded_applicability_unknown') case final n when n > 0)
        strings('legal.tower.excludedUnknown', {'n': formats.count(n)}),
      if (_count(score, 'excluded_not_applicable') case final n when n > 0)
        strings('legal.tower.excludedNotApplicable', {'n': formats.count(n)}),
      if (_count(score, 'uncovered') case final n when n > 0)
        strings.plural('legal.tower.onNoRule', n),
    ];
  }

  /// What the share leaves out where the line beside it says it in other words, and how many places have rules.
  List<String> _leftOut(BuildContext context, Strings strings, Json scope) {
    final formats = formatsOf(context);
    final score = Metric.from(mapOf(data['figures'])['compliance_score']);

    return [
      if (score.isEstimate) ..._excluded(context, strings, score),
      if ((scope['jurisdictions'] as num? ?? 0) > 0)
        strings('legal.tower.placesWithRules', {
          'covered': formats.count(scope['jurisdictions_covered'] as num?),
          'total': formats.count(scope['jurisdictions'] as num?),
        }),
    ];
  }
}

/// How the duties stand: the share shown to be met, a dot for each duty by its standing with the key to them, and beneath
/// what is late and what is near.
class _Standing extends StatelessWidget {
  const _Standing(
    this.figures, {
    required this.leavesOut,
    required this.asOf,
    required this.soon,
    required this.onDuties,
    this.grip,
  });

  final Json figures;

  /// Which duties are in neither half of the share, or what an estimate of it rests on.
  final List<String?> leavesOut;
  final String? asOf;

  /// Within how many days a duty is near.
  final num soon;
  final VoidCallback? onDuties;
  final Cuts? grip;

  int _of(String key) => Metric.from(figures['obligations_$key']).count ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => strings('legal.tower.$key', args);
    final score = Metric.from(figures['compliance_score']);
    final name = Headline(t('scoreLabel'));

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final small = context.type.bodySmall;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(grip, child: name),
              if (score.isAvailable)
                MetricText(score, kind: MetricKind.percent, style: FigureSize.lead.style(context))
              else ...[
                Text(
                  t('scoreUnknown'),
                  style: context.type.titleLarge?.copyWith(color: context.shades.text2),
                ),
                ProseText(
                  score.reasonText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
                      strings('metric.unavailable'),
                  style: small,
                ),
              ],
              if (score.meta['denominator'] != null)
                ProseText(
                  together(strings, [
                    t('scoreDenominator', {
                      'counted': formats.count(_Tower._count(score, 'numerator')),
                      'total': formats.count(_Tower._count(score, 'denominator')),
                    }),
                    if (asOf case final day?)
                      amidLine(t('asOfLine', {'date': isolated(formats.date(day))})),
                  ]),
                  style: small,
                ),
              DutiesByStanding(
                onRecord: _of('on_record'),
                met: _of('compliant'),
                breached: _of('in_breach'),
                atRisk: _of('at_risk'),
                unknown: _of('compliance_unknown'),
              ),
              Wrap(
                spacing: Space.four,
                runSpacing: Space.two,
                children: [
                  if (figures['obligations_on_record'] != null)
                    _Key(t('onRecord'), formats.count(_of('on_record'))),
                  for (final (key, label, hue) in <(String, String, HueStep Function(Spectrum)?)>[
                    ('in_breach', 'inBreach', (hues) => hues.coral),
                    ('at_risk', 'atRisk', (hues) => hues.amber),
                    ('compliant', 'compliant', (hues) => hues.teal),
                    ('compliance_unknown', 'complianceUnknown', null),
                  ])
                    if (figures['obligations_$key'] != null)
                      _Key(t(label), formats.count(_of(key)), hue: hue, isMarked: true),
                ],
              ),
              const Divider(),
              for (final (key, label, note) in [
                ('overdue', 'overdue', null),
                ('due_soon', 'dueSoon', t('dueSoonWindow', {'days': formats.count(soon)})),
              ])
                if (figures['obligations_$key'] != null)
                  NameAndFigure(
                    least: 0,
                    way: Directionality.of(context),
                    children: [
                      ProseText(note ?? t(label), style: context.type.bodyMedium),
                      Text(
                        formats.count(_of(key)),
                        style: context.type.titleMedium?.copyWith(
                          color: key == 'overdue' && _of(key) > 0 ? context.shades.critical : null,
                        ),
                      ),
                    ],
                  ),
              // What the share leaves out is read beside it: a percentage of nobody knows what is no figure to act on.
              SmallWords(leavesOut),
              AboveGrip(grip, child: onDuties == null ? null : LeadsOn(t('everyDuty'), onDuties)),
            ],
          );
        },
      ),
    );
  }
}

/// What the dots of one hue are, and how many: a ring where nobody can tell.
class _Key extends StatelessWidget {
  const _Key(this.words, this.count, {this.hue, this.isMarked = false});

  final String words;
  final String count;
  final HueStep Function(Spectrum hues)? hue;

  /// All of them together have no mark of their own.
  final bool isMarked;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: 6,
    children: [
      if (isMarked)
        Container(
          width: 11,
          height: 11,
          decoration: bead(
            context,
            hue?.call(context.hues).hue,
            edge: hue == null ? context.shades.text2 : null,
            width: 1.5,
          ),
        ),
      Flexible(child: Text(words, style: context.type.bodySmall)),
      Text(count, style: context.type.titleSmall),
    ],
  );
}

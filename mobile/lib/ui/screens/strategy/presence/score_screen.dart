/// The digital brand score, of the company or of one brand: the value or why there is none, every part with
/// its weight and what it was worked out from, and its course for as long as it was worked out the same way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/metrics.dart' show TrendChart;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../parts/statement.dart';
import '../strategy_page.dart';
import 'presence_words.dart';

class BrandScoreScreen extends StatelessWidget {
  const BrandScoreScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.brandScore',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      _Score(PresenceReader(auth: auth, filters: filters, subject: subject)),
    ],
  );
}

class _Score extends StatefulWidget {
  const _Score(this.reader);

  final PresenceReader reader;

  @override
  State<_Score> createState() => _ScoreState();
}

class _ScoreState extends State<_Score> {
  int _days = 90;

  /// The sites and channels by their numbers, to name those a part was read on. They are asked for apart, and
  /// where they do not come the parts stand without their names.
  final _places = ValueNotifier<List<Json>>(const []);

  @override
  void initState() {
    super.initState();
    _name().ignore();
  }

  @override
  void dispose() {
    _places.dispose();
    super.dispose();
  }

  Future<void> _name() async {
    final now = await widget.reader.repository.home();
    if (mounted) _places.value = [...rowsOf(now['sites']), ...rowsOf(now['channels'])];
  }

  @override
  Widget build(BuildContext context) => PartsBelow([
    ListNote(presenceSays(context, 'score.subtitle')),
    AsyncSection<Json>(
      key: ValueKey(_days),
      rows: 6,
      panel: true,
      load: () => widget.reader.repository.score(_days),
      builder: (context, now) => PartsBelow(_parts(context, now)),
    ),
  ]);

  List<Widget> _parts(BuildContext context, Json now) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'score.$key');
    final brand = rowsOf(now['brands']).where((one) => one['key'] == now['brand']).firstOrNull;
    final score = mapOf(now['score']);
    final trend = mapOrNull(now['trend']);
    // Where none can be worked out now: the last that was, with its day.
    final last = score['value'] == null
        ? rowsOf(trend?['points']).where((one) => one['value'] != null).lastOrNull
        : null;

    return [
      // The parts stand below with what each rests on, and are not said twice.
      ScoreCard(
        title: brand == null
            ? t('company')
            : isolated(inLanguage(strings, brand['name'], brand['name_ar']) ?? ''),
        score: {...score, 'parts': const <Object?>[]},
        partName: (key) => t('names.$key'),
        // The day belongs to a score. One that is not there has none.
        asOf: score['value'] == null ? null : rowsOf(trend?['points']).lastOrNull?['on'] as String?,
      ),
      if (last != null)
        ProseText(
          presenceSays(context, 'score.last', {
            'value': pointsText(strings, last['value']),
            'day': dayOf(context, last['on']),
          }),
        ),
      if (now['brand'] != null) NoteBox(lines: [t('ofABrand')]),
      if (now['kept_id'] != null)
        LinkLine(
          t('evidence'),
          () => showEvidence(
            context,
            what: t('what'),
            load: () => widget.reader.repository.evidence('score', idOf(now['kept_id'])),
          ),
        ),
      ValueListenableBuilder(
        valueListenable: _places,
        builder: (context, places, _) => RowsCard(
          title: t('parts'),
          note: t('partsSubtitle'),
          rows: [
            for (final part in rowsOf(score['parts']))
              _part(context, part, mapOf(mapOf(now['basis'])[part['key']]), places),
          ],
        ),
      ),
      if (trend != null) _course(context, trend),
    ];
  }

  Widget _part(BuildContext context, Json part, Json basis, List<Json> places) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'score.$key');
    final value = pointsText(strings, part['value']);
    final isOfPeople = part['key'] == 'feedback';
    final reviews = isOfPeople && value != null
        ? widget.reader.tap(context, '/strategy/reputation?kind=review')
        : null;

    return RowTile(
      title: t('names.${part['key']}'),
      lines: [sentenceOf(strings, part['missing'] ?? basis['said'])],
      children: [
        Facts([
          (t('value'), value ?? strings('strategy.parts.notKnown')),
          (t('weight'), shareText(part['weight'])),
        ]),
        if (reviews != null) LinkLine(presenceSays(context, 'pages.reputation'), reviews),
        if (!isOfPeople)
          LinksBeside([
            for (final id in listOf(basis['places']))
              if (places.where((one) => one['id'] == id).firstOrNull case final place?)
                if (widget.reader.tap(
                      context,
                      mapOf(place['kind'])['value'] == 'site'
                          ? '/strategy/presence/$id'
                          : '/strategy/channels?channel=$id',
                    )
                    case final open?)
                  LinkLine(nameOfPlace(strings, place), open),
          ]),
      ],
    );
  }

  /// Days that were worked out by another method, or from more or less than those after them, are on no line
  /// together: they are listed, with a mark where that changed.
  Widget _course(BuildContext context, Json trend) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String t(String key, [Map<String, Object?>? args]) => presenceSays(context, 'score.$key', args);
    final points = rowsOf(trend['points']);
    final marks = [
      for (final (at, one) in points.indexed) at == 0 ? null : _changedAt(points[at - 1], one),
    ];
    final from = marks.lastIndexWhere((mark) => mark != null).clamp(0, points.length);
    final line = [
      for (final one in points.skip(from))
        if (one['value'] != null) one,
    ];
    final change = pointsText(strings, trend['change']);
    final methods = {for (final one in points) one['model_version']};

    return SectionCard(
      title: t('course'),
      subtitle: t('courseSays'),
      child: PartsBelow(spacing: 10, [
        CenterTabs(
          tabs: [
            for (final days in const [30, 90, 365]) ('$days', t('d$days')),
          ],
          value: '$_days',
          onChanged: (days) => setState(() => _days = int.parse(days)),
        ),
        if (trend['withheld'] == true) ProseText(strings('strategy.parts.region.withheld')),
        if (points.length < 2)
          ProseText(t('noCourse'))
        else ...[
          if (change != null && shareOf(trend['change']) == 0)
            ProseText(t('same'))
          else if (change != null)
            ProseText(
              t('changed', {
                'change': isolated((shareOf(trend['change']) ?? 0) > 0 ? '+$change' : change),
              }),
            )
          else
            SaidLines(trend['why_not_compared']),
          if (line.length > 2) ...[
            ProseText(_said(context, line), style: small),
            ExcludeSemantics(
              child: TrendChart(
                points: [
                  for (final one in line) {'bucket': one['on'], 'value': cutTo(one['value']!, 1)},
                ],
                decimals: 1,
                unit: strings('metric.pointsUnit'),
                grain: 'day',
              ),
            ),
          ],
          FewRows([
            for (final (at, one) in points.indexed.toList().reversed)
              RowTile(
                title: dayOf(context, one['on']) ?? '',
                lines: [if (marks[at] case final mark?) t(mark)],
                children: [
                  Facts([
                    (
                      t('value'),
                      pointsText(strings, one['value']) ?? strings('strategy.parts.notKnown'),
                    ),
                    (t('coverage'), shareText(one['coverage'])),
                    // The method is named where there was more than one of them.
                    if (methods.length > 1) (t('version'), countOf(context, one['model_version'])),
                  ]),
                ],
              ),
          ], most: 6),
        ],
      ]),
    );
  }

  /// What the line shows, for somebody who does not see it.
  static String _said(BuildContext context, List<Json> line) {
    final strings = Strings.of(context);
    final byValue = [...line]
      ..sort((one, other) => shareOf(one['value'])!.compareTo(shareOf(other['value'])!));

    return presenceSays(context, 'phone.line', {
      'first': pointsText(strings, line.first['value']),
      'from': dayOf(context, line.first['on']),
      'last': pointsText(strings, line.last['value']),
      'to': dayOf(context, line.last['on']),
      'low': pointsText(strings, byValue.first['value']),
      'high': pointsText(strings, byValue.last['value']),
    });
  }

  /// `method` or `known` where a day was worked out otherwise than the one before it. Two parts of one weight
  /// can stand in for one another at the same coverage, so which were known is looked at as well.
  static String? _changedAt(Json before, Json one) {
    String known(Json point) =>
        ([for (final part in listOf(point['known'])) '$part']..sort()).join();
    if (before['model_version'] != one['model_version']) return 'method';

    return before['coverage'] != one['coverage'] || known(before) != known(one) ? 'known' : null;
  }
}

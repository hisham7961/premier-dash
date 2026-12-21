/// Registration thresholds on a handset — V4 §10.
///
/// One question per row: here is a limit the law states, and here is what this business has done
/// against it. The screen's whole job is to keep those two apart, because they are two different
/// kinds of fact and not even the same disclosure — an approved limit is public legal knowledge,
/// already readable through the rule registry, and the figure beside it is this business's
/// turnover.
///
/// ## What this screen must never say
///
/// **Registered. Must register. You are liable.** A figure over a limit means the figure is over
/// the limit and nothing more: whether the business must register depends on its residency, its
/// activities and the exemptions that apply to it, which the obligation engine decides from
/// evidence this screen does not gather. The server sends that sentence and this prints it rather
/// than composing a shorter one.
///
/// **When you will cross it.** §10 allows a forecast "only with appropriate assumptions and
/// coverage" and this platform has neither. The absence is stated rather than left for a reader
/// to notice.
///
/// ## Why a row can be a limit and nothing else
///
/// Three things have to agree before a comparison exists — which figure, which window, which unit
/// — and the server refuses rather than coerces each. So a row whose rule does not say what it
/// measures, or whose limit is in another currency, shows the limit and a sentence and **no bar**.
/// A bar drawn at nought would say the business is comfortably clear of a limit nobody compared it
/// against.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_modules.dart';

class ThresholdsScreen extends StatefulWidget {
  const ThresholdsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;

  /// Carried only so the module strip can hand it back to the other modules. This screen sends no
  /// company selection: which companies count is the server's answer, and only verified links
  /// count.
  final FiltersController filters;

  @override
  State<ThresholdsScreen> createState() => _ThresholdsScreenState();
}

class _ThresholdsScreenState extends State<ThresholdsScreen> {
  final _view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  int? _entityId;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final repository = LegalRepository(widget.auth.api);

    return Scaffold(
      appBar: AppBar(title: Text(strings('legal.threshold.title'))),
      body: AsyncView<Map<String, dynamic>>(
        key: _view,
        skeleton: const PanelSkeleton(rows: 4),
        load: () async {
          final entities = listOf(mapOf(await repository.entities())['data']);

          if (entities.isEmpty) return <String, dynamic>{'entities': const []};

          _entityId ??= (mapOf(entities.first)['id'] as num?)?.toInt();

          return <String, dynamic>{
            'entities': entities,
            'position': await repository.thresholds(entityId: _entityId!),
          };
        },
        builder: (context, payload, state) {
          final entities = listOf(payload['entities']);

          if (entities.isEmpty) {
            return StateBlock(
              state: LoadState.empty,
              title: strings('legal.threshold.noEntity'),
              body: strings('legal.threshold.noEntityBody'),
            );
          }

          final position = mapOf(payload['position']);

          return _Body(
            auth: widget.auth,
            filters: widget.filters,
            entities: entities,
            entityId: _entityId,
            onEntity: (id) {
              setState(() => _entityId = id);
              _view.currentState?.refresh();
            },
            data: mapOf(position['data']),
            meta: mapOf(position['meta']),
          );
        },
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.auth,
    required this.filters,
    required this.entities,
    required this.entityId,
    required this.onEntity,
    required this.data,
    required this.meta,
  });

  final AuthController auth;
  final FiltersController filters;
  final List<dynamic> entities;
  final int? entityId;
  final ValueChanged<int?> onEntity;
  final Map<String, dynamic> data;
  final Map<String, dynamic> meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final thresholds = listOf(data['thresholds']);

    String count(Object? value) => '${(value as num?)?.toInt() ?? 0}';

    final scope = <String>[
      strings('legal.threshold.companiesCounted', {'n': count(data['companies_counted'])}),
      if (((data['companies_excluded_unverified'] as num?) ?? 0) > 0)
        strings('legal.threshold.companiesExcluded', {
          'n': count(data['companies_excluded_unverified']),
        }),
    ];

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
      children: [
        LegalModuleStrip(current: LegalModule.thresholds, auth: auth, filters: filters),

        SectionCard(
          title: strings('legal.threshold.entity'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              DropdownButtonFormField<int>(
                initialValue: entityId,
                isExpanded: true,
                decoration: InputDecoration(labelText: strings('legal.threshold.entity')),
                items: [
                  for (final row in entities.whereType<Map>())
                    DropdownMenuItem<int>(
                      value: (row['id'] as num?)?.toInt(),
                      child: Text(
                        strings.isArabic && '${row['name_ar'] ?? ''}'.isNotEmpty
                            ? '${row['name_ar']}'
                            : '${row['name'] ?? ''}',
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                ],
                onChanged: onEntity,
              ),
              const SizedBox(height: 14),

              // The two sentences this screen exists to keep true, above the rows rather than
              // beneath them: a reader who stops after the first figure has still read them.
              for (final key in const ['crossing_note', 'no_forecast_note'])
                if (meta[key] != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Text(
                      '${meta[key]}',
                      style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ),

              for (final line in scope)
                Text(
                  // One key with its figure in it, never fragments the layout puts in order:
                  // Arabic and English do not order these sentences the same way.
                  isolateFiguresInProse(line),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                ),
            ],
          ),
        ),

        if (thresholds.isEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 24),
            child: StateBlock(
              state: LoadState.empty,
              title: strings('legal.threshold.none'),
              body: strings.isArabic
                  ? '${data['problem_ar'] ?? data['problem'] ?? ''}'
                  : '${data['problem'] ?? ''}',
            ),
          )
        else
          for (final row in thresholds.whereType<Map>())
            Padding(
              padding: const EdgeInsets.only(top: 12),
              child: _Threshold(row: row.cast<String, dynamic>(), figures: mapOf(meta['figures'])),
            ),
      ],
    );
  }
}

class _Threshold extends StatelessWidget {
  const _Threshold({required this.row, required this.figures});

  final Map<String, dynamic> row;

  /// The server's own catalogue of computed figures, so a figure this build has never heard of
  /// still has a name in the reader's language.
  final Map<String, dynamic> figures;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final figure = Metric.from(row['figure']);
    final crossed = row['crossed'] as bool?;
    final currency = row['currency'] as String?;
    final decimals = (row['decimals'] as num?)?.toInt();
    final reason = strings.isArabic
        ? '${row['reason_ar'] ?? row['reason'] ?? ''}'
        : '${row['reason'] ?? ''}';

    final title = strings.isArabic && '${row['title_ar'] ?? ''}'.isNotEmpty
        ? '${row['title_ar']}'
        : '${row['title'] ?? row['rule_key'] ?? ''}';

    final measures = row['measures'] as String?;
    final named = measures == null ? null : mapOf(figures[measures]);
    final measureName = named == null || named.isEmpty
        ? '—'
        : '${strings.isArabic ? named['label_ar'] : named['label']}';

    // How far along the limit, where there is a comparison at all. The bar's width is capped and
    // the percentage beside it is not: a bar that stops at the end tells a reader they are at the
    // limit when they are far past it.
    final limit = double.tryParse('${row['amount'] ?? ''}');
    final value = double.tryParse('${figure.raw ?? ''}');
    final share = crossed == null || limit == null || limit <= 0 || value == null
        ? null
        : value / limit * 100;

    return SectionCard(
      title: title,
      subtitle: '${row['rule_key']}',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Align(
            alignment: AlignmentDirectional.centerStart,
            // State is a word plus a shape, never colour alone: someone colour-blind, or reading
            // a printed export, has to get the same information.
            child: StatusChip(
              crossed == null
                  ? strings('legal.threshold.state.unknown')
                  : (crossed
                        ? strings('legal.threshold.state.crossed')
                        : strings('legal.threshold.state.under')),
              tone: crossed == true ? colors.text : colors.muted,
            ),
          ),
          const SizedBox(height: 10),

          _Fact(
            label: strings('legal.threshold.limit'),
            child: MoneyText(row['amount'], currency: currency, decimals: decimals),
          ),
          _Fact(label: strings('legal.threshold.measures'), child: Text(measureName)),
          _Fact(
            label: strings('legal.threshold.measuredOver'),
            child: Text(
              row['measured_over'] == null
                  ? '—'
                  : strings('legal.threshold.window.${row['measured_over']}'),
            ),
          ),
          _Fact(
            label: strings('legal.threshold.figure'),
            child: figure.isAvailable
                ? MoneyText(figure.raw, currency: figure.currency, decimals: figure.decimals)
                // A dash where the row already carries the sentence below, and the sentence
                // itself where it does not: printing the same words twice makes one refusal look
                // like two separate problems.
                : Text(
                    reason.isNotEmpty
                        ? '—'
                        : (figure.reasonText(
                                strings.isArabic,
                                strings.or,
                                strings('metric.unavailable'),
                              ) ??
                              strings('metric.unavailable')),
                  ),
          ),
          if (row['headroom'] != null)
            _Fact(
              // The label follows the sign. "Room left: −37,880" reads as a subtraction a reader
              // has to perform; "Over by" is the sentence they were going to say anyway.
              label: '${row['headroom']}'.trim().startsWith('-')
                  ? strings('legal.threshold.over')
                  : strings('legal.threshold.headroom'),
              child: MoneyText(
                row['headroom'],
                currency: currency,
                decimals: decimals,
                signed: true,
              ),
            ),
          if (row['window_from'] != null)
            _Fact(
              label: strings('legal.threshold.windowLabel'),
              // One isolate around the whole range, not one per date: isolating each separately
              // leaves the *order* of the two to the paragraph's direction, and the window then
              // reads from its end to its start.
              child: Directionality(
                textDirection: TextDirection.ltr,
                child: Text('${row['window_from']} → ${row['window_to']}'),
              ),
            ),

          if (share != null) ...[
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(999),
                    child: LinearProgressIndicator(
                      value: (share / 100).clamp(0.0, 1.0),
                      minHeight: 6,
                      backgroundColor: colors.muted.withValues(alpha: 0.18),
                      valueColor: AlwaysStoppedAnimation<Color>(
                        crossed == true ? colors.text : colors.muted,
                      ),
                    ),
                  ),
                ),
                const SizedBox(width: 12),
                MoneyText(
                  share.toStringAsFixed(4),
                  percent: true,
                  decimals: 1,
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ],
            ),
          ],

          if (reason.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text(reason, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
          ],
          if (row['basis'] != null) ...[
            const SizedBox(height: 6),
            Text(
              '${row['basis']}',
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
          ],
        ],
      ),
    );
  }
}

/// A label over its figure, which is the shape a narrow screen can read without a table.
class _Fact extends StatelessWidget {
  const _Fact({required this.label, required this.child});

  final String label;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle)),
          DefaultTextStyle.merge(
            style: theme.textTheme.bodyMedium?.copyWith(
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
            child: child,
          ),
        ],
      ),
    );
  }
}

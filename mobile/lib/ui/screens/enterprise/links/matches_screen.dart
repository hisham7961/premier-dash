/// The questions whether two are one, those with the most money first. Several of the same sort are answered in one go.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/things_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'match_parts.dart';

class MatchesScreen extends StatefulWidget {
  const MatchesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `kind`, `sureness` and `currency`, as a link named them.
  final Map<String, String> start;

  @override
  State<MatchesScreen> createState() => _MatchesScreenState();
}

class _MatchesScreenState extends State<MatchesScreen> {
  Json _meta = const {};
  final _chosen = <int, Json>{};

  void _tick(Json match, bool on) =>
      setState(() => on ? _chosen[idOf(match['id'])] = match : _chosen.remove(idOf(match['id'])));

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.matches',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final things = ThingsRepository(subject.desk);
      final acts = ThingActs(strings, things);
      String t(String key, [Map<String, Object?>? args]) => linkSay(strings, key, args);
      List<(String, String, String?)> words(String of) => [
        for (final one in rowsOf(_meta[of]))
          if (one['open'] != 0) ('${one['key']}', saidBy(strings, one['title']) ?? '', null),
        // What a link named is a choice before the server has said its words.
        if (widget.start[of == 'kinds' ? 'kind' : of] case final named? when _meta.isEmpty)
          (named, '…', null),
      ];

      return [
        ProseText(t('subtitle')),
        ActBar(
          others: [pressAct(t('look'), send: things.look, done: t('looking'))],
        ),
        if (_chosen.isNotEmpty)
          RowsCard(
            title: strings.plural('enterprise.links.chosen', _chosen.length),
            foot: [
              ActBar(
                first: acts.all([..._chosen.values], yes: true),
                others: [
                  acts.all([..._chosen.values], yes: false),
                ],
              ),
            ],
          ),
        CenterList(
          title: t('pages.matches'),
          start: widget.start,
          filters: [
            FormAsk.choice('kind', t('kind'), words('kinds')),
            FormAsk.choice('sureness', t('sure'), words('sureness')),
          ],
          ask: (narrowed, page) async {
            final answer = await things.matches(narrowed, page);
            if (mounted) {
              setState(() {
                _meta = mapOf(answer['meta']);
                if (page == 1) _chosen.clear();
              });
            }

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none'),
          notes: (_) => [t('order')],
          row: (match) => MatchTile(
            match,
            ticked: _chosen.containsKey(idOf(match['id'])),
            // Ticked by itself, or with those it goes together with.
            onTick: goTogether(_chosen.values, match) ? (on) => _tick(match, on) : null,
            onTap: enterpriseLink(
              context,
              '/enterprise/matches/${match['id']}?entity=${subject.companies.single['id']}',
              auth: widget.auth,
              filters: widget.filters,
            ),
          ),
        ),
      ];
    },
  );
}

class MatchTile extends StatelessWidget {
  const MatchTile(this.match, {super.key, required this.ticked, this.onTick, this.onTap});

  final Json match;
  final bool ticked;
  final ValueChanged<bool>? onTick;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (ours, theirs) = (
      rowsOf(match['ours']).firstOrNull,
      rowsOf(match['theirs']).firstOrNull ?? const <String, dynamic>{},
    );
    final one = ours == null || ours['hidden'] == true
        ? saidBy(strings, match['name']) ?? ''
        : partName(strings, ours);
    final other = partName(strings, theirs);

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(
          label: linkSay(strings, 'choose', {'what': one}),
          child: Checkbox(
            value: ticked,
            onChanged: onTick == null ? null : (on) => onTick!(on ?? false),
          ),
        ),
        Expanded(
          child: RowTile(
            title: linkSay(strings, 'isItOne', {'one': isolated(one), 'other': isolated(other)}),
            chips: [sureChip(strings, match['sureness'])],
            lines: [
              together(strings, [
                if (ours != null) isolated(saidBy(strings, ours['origin']) ?? ''),
                isolated(saidBy(strings, theirs['origin']) ?? ''),
              ]),
            ],
            figure: match['worth'] == null ? null : MetricText(Metric.from(match['worth'])),
            onTap: onTap,
            children: [
              Reasons(rowsOf(match['for'])),
              if (rowsOf(match['against']) case final against when against.isNotEmpty)
                Reasons(against, against: true),
            ],
          ),
        ),
      ],
    );
  }
}

/// Uses of capital of several companies in the order the criteria put them, with what is left of the sum
/// somebody named after each. It is a proposal with its reasons, and nothing is moved by it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../parts/standing_of.dart';
import 'group_forms.dart';
import 'group_frame.dart';
import 'group_words.dart';

class LaidOptions extends StatefulWidget {
  const LaidOptions(this.desk, this.worked, {super.key, required this.scope});

  final GroupDesk desk;

  /// What `capital/laid` answers.
  final Json worked;
  final Json scope;

  @override
  State<LaidOptions> createState() => _LaidOptionsState();
}

class _LaidOptionsState extends State<LaidOptions> {
  String _by = 'company';

  /// What a guess of the center would be written down as.
  static const _as = {'one_investment': 'same_investment', 'undoes': 'conflicts'};

  Json get _worked => widget.worked;

  List<Json> get _rows => rowsOf(_worked['rows']);

  /// The other end of a tie can be in a company that is theirs and not in this view.
  Called get _called => calledIn(context, [
    ...widget.desk.filters.strategy.companies,
    ...rowsOf(widget.scope['companies']),
  ]);

  /// What an option is called, those outside this view as well.
  String _titled(Object? id) => isolated(
    [
          for (final row in _rows) mapOf(row['option']),
          ...rowsOf(_worked['outside']),
        ].where((one) => one['id'] == id).map((one) => '${one['title']}').firstOrNull ??
        told(context, 'laid.elsewhere'),
  );

  VoidCallback? _open(Json option) =>
      widget.desk.tap(context, optionLink(option['id'], option['company_id']));

  @override
  Widget build(BuildContext context) => SupposedFigures(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        _head(context),
        RowsCard(
          title: told(context, 'laid.stands'),
          rows: [for (final row in _rows) _row(context, row)],
          foot: [
            if (_worked['is_cut'] == true) ProseText(toldOf(context, 'laid.cut', _rows.length)),
            if (rowsOf(_worked['over']) case final over when over.isNotEmpty)
              ProseText(
                told(context, 'laid.over', {
                  'options': formatsOf(context)
                      .list([for (final one in over) isolated('${one['title']}')]),
                }),
              ),
          ],
        ),
        ?_ties(context),
        _spread(context),
        _why(context),
      ],
    ),
  );

  Widget _head(BuildContext context) {
    final strings = Strings.of(context);
    final sum = _worked['available'];
    final known = _rows.map((row) => Metric.from(row['need'])).where((need) => need.isAvailable);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          SaidLines(_worked['said']),
          FactRow(
            told(context, 'laid.available'),
            value: sum == null
                ? told(context, 'laid.noSum')
                : amountTold(
                    context,
                    sum,
                    _worked['currency'],
                    places: known.firstOrNull?.decimals ?? placesOf(sum),
                  ),
          ),
          FactRow(
            told(context, sum == null ? 'laid.comesTo' : 'laid.taken'),
            value: metricTold(context, _worked['taken']),
          ),
          FactRow(
            told(context, 'laid.rates'),
            value: _worked['rates_on'] == null
                ? strings('strategy.parts.notKnown')
                : formatsOf(context).date(_worked['rates_on'] as String?),
          ),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (option, need) = (mapOf(row['option']), Metric.from(row['need']));
    final points = pointsText(strings, mapOf(row['score'])['value']);

    return RowTile(
      title: isolated('${option['title']}'),
      company: _called(option['company_id']),
      figure: MetricText(need, strong: true),
      onTap: _open(option),
      chips: [
        StateChip(
          placeTold(context, row['state'], _worked['available']),
          signalOfPlace(row['state']),
        ),
        if (shareOf(row['place']) case final place?)
          StatusChip(told(context, 'phone.place', {'n': formats.count(place)})),
      ],
      lines: [
        formats.facts([
          told(context, 'acts.${option['act']}'),
          countryName(strings, option['country']),
          monthTold(context, option['begins_in']),
        ]),
        // The sentence of a state that rests on another option names it.
        sentenceOf(strings, row['said']),
        if (listOf(row['because']) case final ids when ids.isNotEmpty)
          formats.list([for (final id in ids) _titled(id)]),
        if (!need.isAvailable) metricTold(context, row['need']),
      ],
      children: [
        if (_worked['available'] != null)
          FactRow(
            told(context, 'laid.left'),
            quiet: row['left'] == null,
            value: row['left'] == null
                ? told(context, 'laid.noneLeft')
                : metricTold(context, row['left']),
          ),
        FactRow(
          told(context, 'laid.score'),
          quiet: points == null,
          value: points ?? notKnown(context),
        ),
      ],
    );
  }

  /// How they belong together: what somebody wrote, what looks as if it did, and the other ends that are
  /// not in this view.
  Widget? _ties(BuildContext context) {
    final strings = Strings.of(context);
    final (ties, guesses, outside) = (
      rowsOf(_worked['ties']),
      rowsOf(_worked['may_be']),
      rowsOf(_worked['outside']),
    );
    final writes = widget.desk.writes;
    if (!writes && ties.isEmpty && guesses.isEmpty && outside.isEmpty) return null;

    return RowsCard(
      title: told(context, 'laid.ties'),
      empty: ties.isEmpty ? told(context, 'laid.noTies') : null,
      rows: [
        for (final one in guesses)
          RowTile(
            title: sentenceOf(strings, one['said']) ?? '',
            lines: [for (final id in listOf(one['option_ids'])) _titled(id)],
            children: [
              if (writes)
                ActBar(
                  firm: false,
                  first: tieAct(
                    context,
                    widget.desk,
                    told(context, 'laid.write.${one['kind']}'),
                    held: {
                      'option_id': '${listOf(one['option_ids']).firstOrNull}',
                      'other_option_id': '${listOf(one['option_ids']).lastOrNull}',
                      'kind': _as[one['kind']],
                    },
                  ),
                ),
            ],
          ),
        for (final one in ties)
          RowTile(
            title: told(context, 'tied.${one['kind']}', {
              'one': _titled(one['option_id']),
              'other': _titled(one['other_option_id']),
            }),
            acts: [if (writes) untieAct(context, widget.desk, one)],
            children: [
              if (one['because'] case final String why when why.isNotEmpty) QuoteText(why),
            ],
          ),
        for (final one in outside)
          RowTile(
            title: isolated('${one['title']}'),
            company: _called(one['company_id']),
            chips: [StandsChip(told(context, 'states.${one['state']}'), one['state'])],
            lines: [told(context, 'laid.outsideNote')],
            onTap: _open(one),
          ),
      ],
      foot: [
        if (guesses.isNotEmpty && ties.isEmpty) ProseText(told(context, 'laid.noTies')),
        if (writes)
          ActBar(firm: false, first: tieAct(context, widget.desk, told(context, 'laid.tie'))),
      ],
    );
  }

  Widget _spread(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(mapOf(_worked['spread'])[_by]);
    String named(Object? key) => switch (_by) {
      _ when key == null || key == '' => told(context, 'laid.noPlace'),
      'company' => _called(key),
      'country' => countryName(strings, key)!,
      _ => told(context, 'acts.$key'),
    };

    return SectionCard(
      title: told(context, 'laid.spread'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          CenterTabs(
            tabs: [
              for (final one in const ['company', 'country', 'act'])
                (one, told(context, 'laid.by.$one')),
            ],
            value: _by,
            onChanged: (one) => setState(() => _by = one),
          ),
          for (final one in rows)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                FactRow(named(one['key']), value: metricTold(context, one['amount'])),
                // Where a part is not known there is no share, and no bar that would look like none.
                if (shareOf(one['share']) case final share?) ...[
                  ExcludeSemantics(child: ProgressBar(percent: share.toDouble(), height: 6)),
                  ProseText(
                    '${told(context, 'laid.share')}: ${valueText(strings, one['share'], 'percent')}',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ] else
                  ProseText(
                    '${told(context, 'laid.share')}: ${notKnown(context)}',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
              ],
            ),
        ],
      ),
    );
  }

  Widget _why(BuildContext context) {
    final strings = Strings.of(context);
    final all = rowsOf(_worked['criteria']);
    String partName(String key) =>
        sentenceOf(strings, all.where((one) => one['key'] == key).firstOrNull?['said']) ??
        told(context, 'weights.$key');

    return GroupPart(
      title: told(context, 'laid.why'),
      children: [
        for (final row in _rows)
          Folded(
            title: isolated('${mapOf(row['option'])['title']}'),
            children: [
              ScoreCard(
                score: mapOf(row['score']),
                title: told(context, 'laid.scoreOf'),
                partName: partName,
              ),
              if (mapOrNull(row['law']) case final law?)
                if (law['state'] == 'did_not_answer')
                  SaidLines(law['said'])
                else
                  LawCard(law, opens: (link) => widget.desk.tap(context, link)),
            ],
          ),
        Folded(
          title: told(context, 'laid.how'),
          children: [
            for (final one in all)
              FactRow(
                sentenceOf(strings, one['said']) ?? '',
                value: sentenceOf(strings, one['how']),
              ),
          ],
        ),
      ],
    );
  }
}

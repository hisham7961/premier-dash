/// Uses of capital of several companies in the order the criteria put them, with what is left of the sum
/// somebody named after each. It is a proposal with its reasons, and nothing is moved by it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/supposed_figures.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../parts/standing_of.dart';
import 'group_forms.dart';
import 'group_frame.dart';
import 'group_words.dart';
import 'record_drawn.dart';

class LaidOptions extends StatefulWidget {
  const LaidOptions(
    this.desk,
    this.worked, {
    super.key,
    required this.scope,
    this.isOrderAbove = false,
  });

  /// The order itself stands on the piece that leads the page ([LaidOrder]), and here is what belongs to it.
  final bool isOrderAbove;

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

  Called get _called => _namesIn(context, widget.desk, widget.scope);

  String _titled(Object? id) => _titleOf(context, _worked, id);

  VoidCallback? _open(Json option) =>
      widget.desk.tap(context, optionLink(option['id'], option['company_id']));

  @override
  Widget build(BuildContext context) => SupposedFigures(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (!widget.isOrderAbove) _order(context),
        ?_ties(context),
        _spread(context),
        _why(context),
      ],
    ),
  );

  Widget _order(BuildContext context) => Tile(
    title: told(context, 'laid.stands'),
    child: LaidOrder(widget.desk, _worked, scope: widget.scope),
  );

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

    return RowPanel(
      title: told(context, 'laid.ties'),
      foot: writes
          ? ActBar(firm: false, first: tieAct(context, widget.desk, told(context, 'laid.tie')))
          : null,
      children: [
        for (final one in guesses)
          EntryRow(
            lead: const SignMark(Signs.help),
            name: sentenceOf(strings, one['said']) ?? '',
            about: [for (final id in listOf(one['option_ids'])) _titled(id)].join('\n'),
            beneath: writes
                ? ActBar(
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
                  )
                : null,
          ),
        if (ties.isEmpty) Text(told(context, 'laid.noTies'), style: context.type.bodyMedium),
        for (final (one, named) in [
          for (final one in ties)
            (
              one,
              told(context, 'tied.${one['kind']}', {
                'one': _titled(one['option_id']),
                'other': _titled(one['other_option_id']),
              }),
            ),
        ])
          EntryRow(
            lead: const SignMark(Signs.link),
            name: named,
            about: typed(one['because']),
            beneath: writes
                ? ActBar(firm: false, first: untieAct(context, widget.desk, one, named: named))
                : null,
          ),
        for (final one in outside)
          EntryRow(
            lead: const SignMark(Signs.building),
            name: isolated('${one['title']}'),
            state: NewsMark(told(context, 'states.${one['state']}')),
            about: '${_called(one['company_id'])}\n${told(context, 'laid.outsideNote')}',
            goesOn: _open(one) != null,
            onTap: _open(one),
          ),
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

    final bars = [
      for (final one in rows)
        if (Metric.from(one['amount']) case final amount)
          Bar(
            named(one['key']),
            amount.isAvailable ? amount.decimal : null,
            about: [
              if (!amount.isAvailable) metricTold(context, one['amount']),
              '${told(context, 'laid.share')}: '
                  '${shareOf(one['share']) == null ? notKnown(context) : valueText(strings, one['share'], 'percent')}',
            ].join('\n'),
          ),
    ];
    final first = rows.map((one) => Metric.from(one['amount'])).where((one) => one.isAvailable);

    return Tile(
      title: told(context, 'laid.spread'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          Segments<String>(
            choices: [
              for (final one in const ['company', 'country', 'act'])
                (one, told(context, 'laid.by.$one')),
            ],
            chosen: _by,
            onChoose: (one) => setState(() => _by = one),
          ),
          InHue(
            (hues) => hues.violet,
            child: Bars(
              bars,
              measure: Measure(
                currency: first.firstOrNull?.currency,
                decimals: first.firstOrNull?.decimals,
              ),
            ),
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

    return RowPanel(
      title: told(context, 'laid.why'),
      children: [
        for (final row in _rows)
          FoldRow(
            name: isolated('${mapOf(row['option'])['title']}'),
            figureText: pointsText(strings, mapOf(row['score'])['value']),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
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
          ),
        FoldRow(
          name: told(context, 'laid.how'),
          within: (_) => Pairs([
            for (final one in all)
              (sentenceOf(strings, one['said']) ?? '', sentenceOf(strings, one['how']) ?? ''),
          ]),
        ),
      ],
    );
  }
}

/// The other end of a tie can be in a company that is theirs and not in this view.
Called _namesIn(BuildContext context, GroupDesk desk, Json scope) =>
    calledIn(context, [...desk.filters.strategy.companies, ...rowsOf(scope['companies'])]);

/// What an option is called, those outside this view as well.
String _titleOf(BuildContext context, Json worked, Object? id) => isolated(
  [
        for (final row in rowsOf(worked['rows'])) mapOf(row['option']),
        ...rowsOf(worked['outside']),
      ].where((one) => one['id'] == id).map((one) => '${one['title']}').firstOrNull ??
      told(context, 'laid.elsewhere'),
);

/// What there is, and each use of it from where the one before it ended, with what it takes, its points and what is left.
/// It stands on the piece of whoever draws it.
class LaidOrder extends StatelessWidget {
  const LaidOrder(this.desk, this.worked, {super.key, required this.scope, this.grip});

  /// What grips into the piece it stands on.
  final Cuts? grip;

  final GroupDesk desk;

  /// What `capital/laid` answers.
  final Json worked;
  final Json scope;

  List<Json> get rows => rowsOf(worked['rows']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (sum, currency) = (worked['available'], '${worked['currency']}');
    final known = rows.map((row) => Metric.from(row['need'])).where((need) => need.isAvailable);
    final amount = Decimal.tryParse('$sum');

    return SupposedFigures(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(told(context, 'laid.available'), style: context.type.bodySmall),
              amount == null
                  ? Text(told(context, 'laid.noSum'), style: context.type.titleSmall)
                  : Digits(
                      amount,
                      currency: currency,
                      decimals: known.firstOrNull?.decimals ?? placesOf(sum),
                      style: FigureSize.high.style(context),
                    ),
            ],
          ),
          RunsOut([for (final row in rows) _inOrder(context, row)], available: sum),
          if (worked['is_cut'] == true) ProseText(toldOf(context, 'laid.cut', rows.length)),
          if (rowsOf(worked['over']) case final over when over.isNotEmpty)
            ProseText(
              told(context, 'laid.over', {
                'options': formatsOf(context)
                    .list([for (final one in over) isolated('${one['title']}')]),
              }),
            ),
          Pairs([
            (
              told(context, sum == null ? 'laid.comesTo' : 'laid.taken'),
              metricTold(context, worked['taken']),
            ),
            (
              told(context, 'laid.rates'),
              worked['rates_on'] == null
                  ? strings('strategy.parts.notKnown')
                  : formatsOf(context).date(worked['rates_on'] as String?),
            ),
          ]),
          AboveGrip(grip, isRead: true, child: SaidLines(worked['said'], isQuiet: true)),
        ],
      ),
    );
  }

  InOrder _inOrder(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (option, need) = (mapOf(row['option']), Metric.from(row['need']));
    final called = _namesIn(context, desk, scope);
    final points = pointsText(strings, mapOf(row['score'])['value']);
    final state = placeTold(context, row['state'], worked['available']);
    String bare(String words) => words.replaceFirst(RegExp(r'[.\s]+$'), '');
    final said = sentenceOf(strings, row['said']);

    return InOrder(
      title: '${option['title']}',
      state: row['state'],
      place: shareOf(row['place']),
      need: need.isAvailable ? double.tryParse('${need.raw}') : null,
      figure: Figure(need),
      lines: [
        formats.facts([
          called(option['company_id']),
          told(context, 'acts.${option['act']}'),
          countryName(strings, option['country']),
          monthTold(context, option['begins_in']),
        ]),
        // A sentence that says no more than the word of its state is left to the word.
        if (said != null && row['state'] != 'fits' && bare(said) != bare(state)) said,
        // The sentence of a state that rests on another option names it.
        if (listOf(row['because']) case final ids when ids.isNotEmpty)
          formats.list([for (final id in ids) _titleOf(context, worked, id)]),
        if (!need.isAvailable) metricTold(context, row['need']),
        formats.facts([
          '${told(context, 'laid.score')}: ${points ?? notKnown(context)}',
          if (worked['available'] != null)
            '${told(context, 'laid.left')}: '
                '${row['left'] == null ? told(context, 'laid.noneLeft') : metricTold(context, row['left'])}',
        ]),
      ],
      onTap: desk.tap(context, optionLink(option['id'], option['company_id'])),
    );
  }
}

/// One contradiction: the two records face to face with only what they differ in, the question with its answers under
/// them, and the figures that rest on it. Neither record is overwritten.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/enterprise/trust_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import '../links/two_sides.dart' show Compared;
import 'questions_screen.dart' show conflictName;
import 'trust_words.dart';

class ConflictScreen extends StatefulWidget {
  const ConflictScreen(this.conflict, {super.key, required this.auth, required this.filters});

  final int conflict;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<ConflictScreen> createState() => _ConflictScreenState();
}

class _ConflictScreenState extends State<ConflictScreen> {
  Json? _its;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.conflict',
    title: switch (_its) {
      final its? => conflictName(Strings.of(context), its),
      _ => null,
    },
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final trust = TrustRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}${widget.conflict}'),
          rows: 6,
          panel: true,
          load: () async {
            final its = await trust.conflict(widget.conflict);
            if (mounted) setState(() => _its = its);

            return its;
          },
          builder: (context, its) => _Conflict(its, trust: trust),
        ),
      ];
    },
  );
}

class _Conflict extends StatelessWidget {
  const _Conflict(this.its, {required this.trust});

  final Json its;
  final TrustRepository trust;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);
    final touches = rowsOf(its['touches']);
    Widget lead(Cuts? grip) => _BothRecords(its, grip: grip);
    Widget answer(Cuts? grip) => _Answer(its, trust: trust, grip: grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: answer)
        else ...[
          lead(null),
          answer(null),
        ],
        Tile(
          title: t('touches'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (touches.isEmpty)
                ProseText(t('noFigure'), style: context.type.bodyMedium)
              else ...[
                ProseText(wordsOf(strings, its['weight']), style: context.type.titleSmall),
                ProseText(
                  together(strings, [for (final one in touches) namedIn(strings, one)]),
                  style: context.type.bodyMedium,
                ),
              ],
              if (its['found_at'] != null)
                ProseText(
                  t('foundOn', {
                    'day': isolated(formatsOf(context).dayInList('${its['found_at']}')),
                  }),
                  style: context.type.bodySmall,
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// The fields that hold an amount, by their names. A code or a quantity is written as it was told.
const _money = {
  ...{'amount', 'balance_after', 'captured', 'cod_amount', 'cost', 'credit', 'debit', 'fee'},
  ...{'fee_back', 'fee_tax', 'fees', 'goods', 'gross', 'held_back', 'least_spend', 'net'},
  ...{'original_amount', 'other', 'other_charges', 'paid', 'paid_amount', 'price', 'recovered'},
  ...{'reduction', 'refunded', 'refunds', 'released', 'shipping', 'shipping_back', 'spend', 'tax'},
  ...{'total', 'unit_value', 'was_price'},
};

const _sides = ['counts', 'other'];

bool _isMoney(Json field) {
  final said = [for (final side in _sides) ?field[side]];

  return _money.contains(field['field']) &&
      said.isNotEmpty &&
      said.every((one) => Decimal.tryParse(one) != null);
}

/// The two records beside each other, each under whoever told it and when: the amount they contradict each other in
/// first and large, and every other matter they differ in on a torn thread between them.
class _BothRecords extends StatelessWidget {
  const _BothRecords(this.its, {this.grip});

  final Json its;
  final Cuts? grip;

  bool get _isOneSource => its['other_source'] == null || its['other_source'] == its['source'];

  /// The amount the contradiction is weighed by, otherwise the first of them.
  Json? _leading(List<Json> shown) {
    final amounts = shown.where(_isMoney);
    final weighed = double.tryParse('${its['amount']}');
    bool isWeighed(Json one) => weighed != null && double.tryParse('${one['counts']}') == weighed;

    return amounts.where(isWeighed).firstOrNull ??
        amounts
            .where((one) => const {'total', 'amount', 'net', 'gross'}.contains(one['field']))
            .firstOrNull ??
        amounts.firstOrNull;
  }

  int _places(Json field) => placesIn(its['currency'], [for (final side in _sides) field[side]]);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => trustSay(strings, key);
    final formats = formatsOf(context);
    final fields = rowsOf(its['fields']);
    final shown = [
      for (final one in fields)
        if (one['is_shown'] == true) one,
    ];
    final lead = _leading(shown);
    final hidden = [
      for (final one in fields)
        if (one['is_shown'] != true) _named(strings, one),
    ];
    bool isBack(String side) =>
        its['believed'] == 'neither' || its['believed'] != null && its['believed'] != side;
    Json side(String which) => {
      'values': [
        for (final one in shown)
          if (one != lead && one[which] != null)
            {
              'key': 'field:${one['field']}:',
              'title': {'text': _named(strings, one), 'text_ar': _named(strings, one)},
              ...switch (one[which]) {
                final amount when _isMoney(one) => {
                  'type': 'figure',
                  'value': {
                    'state': 'ok',
                    'value': '$amount',
                    'currency': its['currency'],
                    'decimals': _places(one),
                  },
                },
                final Map<dynamic, dynamic> said => {'type': 'said', 'value': said},
                final said => {'value': said},
              },
            },
      ],
    };

    return Tile(
      rank: Rank.lead,
      title: t('bothSay'),
      about: together(strings, [
        wordsOf(strings, its['kind_title']),
        if (its['day'] != null) isolated(formats.dayInList('${its['day']}')),
        if (_isOneSource) isolated('${its['source']}'),
      ]),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            _pair([for (final one in _sides) _head(context, strings, one, isBack(one))]),
            if (lead != null) ...[
              Text(
                _named(strings, lead),
                textAlign: TextAlign.center,
                style: context.type.bodySmall,
              ),
              _pair([
                for (final one in _sides)
                  Opacity(
                    opacity: isBack(one) ? 0.6 : 1,
                    child: lead[one] == null
                        ? Text(t('nothing'), style: context.type.bodyMedium)
                        : FittedBox(
                            fit: BoxFit.scaleDown,
                            child: Digits(
                              Decimal.tryParse(lead[one]),
                              currency: its['currency'] as String?,
                              decimals: _places(lead),
                              style: FigureSize.head.style(context),
                            ),
                          ),
                  ),
              ]),
              _Lengths(lead['counts'], lead['other']),
            ],
            Compared(side('counts'), side('other')),
            if (hidden.isNotEmpty)
              ProseText(
                '${t('notShown')}: ${together(strings, hidden)}',
                style: context.type.bodySmall,
              ),
            AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  static String _named(Strings strings, Json field) => mapOf(field['title']).containsKey('text')
      ? wordsOf(strings, field['title'])
      : namedIn(strings, field['title']);

  /// The first at the edge the reader begins at, the second at the other.
  static Widget _pair(List<Widget> two) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.three,
    children: [
      for (final (at, one) in two.indexed)
        Expanded(
          child: Align(
            alignment: at == 0 ? AlignmentDirectional.topStart : AlignmentDirectional.topEnd,
            child: one,
          ),
        ),
    ],
  );

  Widget _head(BuildContext context, Strings strings, String side, bool isBack) {
    final isFirst = side == 'counts';
    final at = its[isFirst ? 'seen_at' : 'other_seen_at'];
    final key = isFirst || its['other_key'] == its['key'] ? null : its['other_key'];

    return Opacity(
      opacity: isBack ? 0.6 : 1,
      child: Column(
        crossAxisAlignment: isFirst ? CrossAxisAlignment.start : CrossAxisAlignment.end,
        children: [
          for (final (words, style) in [
            if (!_isOneSource)
              (isolated('${its[isFirst ? 'source' : 'other_source']}'), context.type.titleSmall),
            (
              trustSay(strings, side),
              _isOneSource ? context.type.titleSmall : context.type.bodyMedium,
            ),
            if (at != null) (formatsOf(context).momentInList('$at'), context.type.bodySmall),
            if (key != null)
              ('${trustSay(strings, 'number')} ${isolated('$key')}', context.type.bodySmall),
          ])
            Text(words, textAlign: isFirst ? TextAlign.start : TextAlign.end, style: style),
        ],
      ),
    );
  }
}

/// Two amounts from the middle outward, on one scale.
class _Lengths extends StatelessWidget {
  const _Lengths(this.one, this.other);

  final Object? one;
  final Object? other;

  @override
  Widget build(BuildContext context) {
    final (a, b) = (double.tryParse('$one')?.abs() ?? 0, double.tryParse('$other')?.abs() ?? 0);
    final most = math.max(a, b);
    if (most == 0) return const SizedBox.shrink();
    final hues = context.hues;
    Widget bar(double value, Color color, {required bool isFirst}) => Expanded(
      child: FractionallySizedBox(
        alignment: isFirst ? AlignmentDirectional.centerEnd : AlignmentDirectional.centerStart,
        widthFactor: value / most,
        child: Container(height: 22, decoration: bead(context, color, corner: Corner.mark)),
      ),
    );

    return ExcludeSemantics(
      child: Row(
        spacing: 3,
        children: [bar(a, hues.violet.hue, isFirst: true), bar(b, hues.coral.hue, isFirst: false)],
      ),
    );
  }
}

/// The question with its answers, each with what follows from it, for whoever may decide; answered, what was answered, why, by
/// whom and when.
class _Answer extends StatelessWidget {
  const _Answer(this.its, {required this.trust, this.grip});

  final Json its;
  final TrustRepository trust;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => trustSay(strings, key);
    final ways = rowsOf(its['ways']);
    final isOpen = its['state'] == 'open';
    final may = isOpen && its['may_decide'] == true && ways.isNotEmpty;
    // What two answers have in common stands once, under both.
    bool isLastOfItsKind(int at) =>
        at + 1 == ways.length ||
        wordsOf(strings, ways[at + 1]['says']) != wordsOf(strings, ways[at]['says']);

    Widget piece(WidgetBuilder within) => isOpen || its['believed'] == null
        ? Tile(
            rank: may ? Rank.signal : Rank.usual,
            grip: grip,
            child: Builder(builder: within),
          )
        : Tile(
            block: (hues) => hues.teal,
            grip: grip,
            child: Builder(builder: within),
          );

    return piece(
      (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(
            grip,
            child: Headline(isOpen ? t('answerTitle') : wordsOf(strings, its['state_title'])),
          ),
          if (may)
            for (final (at, way) in ways.indexed) ...[
              EntryRow(
                name: wordsOf(strings, way['title']),
                goesOn: true,
                onTap: () => _ask(strings, way).form!(context),
              ),
              if (isLastOfItsKind(at))
                ProseText(wordsOf(strings, way['says']), style: context.type.bodySmall),
            ]
          else if (isOpen)
            ProseText(t('mayNot'), style: context.type.bodyMedium)
          else ...[
            if (its['believed_title'] != null)
              ProseText(
                wordsOf(strings, its['believed_title']),
                style: FigureSize.head.words(context),
              ),
            if (its['why'] != null)
              ProseText(isolated('${its['why']}'), style: context.type.bodyMedium),
            if (its['decided_by'] != null || its['ended_at'] != null)
              ProseText(
                together(strings, [
                  if (its['decided_by'] != null) isolated('${its['decided_by']}'),
                  if (its['ended_at'] != null)
                    formatsOf(context).momentInList('${its['ended_at']}'),
                ]),
                style: context.type.bodySmall,
              ),
          ],
        ],
      ),
    );
  }

  /// The answer that was pressed is chosen already and can be changed there; why is asked of every one.
  PageAct _ask(Strings strings, Json way) => askAct(
    wordsOf(strings, way['title']),
    title: trustSay(strings, 'answerTitle'),
    record: conflictName(strings, its),
    body: trustSay(strings, 'answerMeans'),
    action: trustSay(strings, 'keepAnswer'),
    held: {'believed': way['key']},
    asks: () async =>
        (_) => [
          FormAsk.choice('believed', trustSay(strings, 'which'), [
            for (final one in rowsOf(its['ways']))
              ('${one['key']}', wordsOf(strings, one['title']), wordsOf(strings, one['says'])),
          ], required: true),
          noteAsk('why', trustSay(strings, 'why'), hint: trustSay(strings, 'whyHint')),
        ],
    send: (answers) => trust.decide(its, '${answers['believed']}', '${answers['why']}'),
    done: trustSay(strings, 'kept'),
  );
}

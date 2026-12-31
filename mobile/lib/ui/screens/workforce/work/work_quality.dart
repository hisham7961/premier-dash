/// How one piece of work stood its checks and who looked at it, on its page or on that of one of its results. It
/// holds the two acts that belong to it: asking for a second look, and saying what came of the work.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/moments.dart';
import '../quality/quality_words.dart';
import '../quality/review_parts.dart';

class WorkQuality extends StatelessWidget {
  const WorkQuality(
    this.work, {
    super.key,
    required this.order,
    this.result,
    required this.auth,
    required this.filters,
  });

  final OrdersRepository work;
  final int order;

  /// One of its results alone, where the page is about that one.
  final int? result;
  final AuthController auth;
  final FiltersController filters;

  String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
      qualitySay(strings, 'way.$key', args);

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: _t(Strings.of(context), 'title'),
    load: () => work.quality(order),
    builder: _build,
  );

  Widget _build(BuildContext context, Json told) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _t(strings, key, args);
    final about = mapOf(told['order']);
    final may = listOfActs(told);
    // The last one first: it is the one that counts or waits.
    final results = [
      for (final one in rowsOf(told['results']).reversed)
        if (result == null || one['id'] == result) one,
    ];
    final before = result == null ? rowsOf(told['before']) : const <Json>[];
    if (results.isEmpty && before.isEmpty) return const SizedBox.shrink();

    // While somebody has it before them, nobody else is asked. Only what counts can be looked at again.
    final last = results.firstOrNull;
    final takesALook =
        last != null &&
        may.contains('ask_for_a_look') &&
        last['state'] == 'passed' &&
        !rowsOf(last['reviews']).any((one) => mapOf(one['state'])['code'] == 'waiting');
    final acts = [
      if (may.contains('say_outcome')) _outcome(strings, told),
      if (takesALook) _look(strings, last),
    ];

    return SectionCard(
      title: t('title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (about['look_on'] != null)
            QuietLine(
              together(strings, [
                t('lookOn', {'day': dayOf(context, about['look_on'])}),
                if (about['expected_outcome'] case final String expected) isolated(expected),
              ]),
            ),
          if (last == null) QuietLine(t('noResult')) else _way(context, last),
          if (results.length > 1)
            Folded(
              title: strings.plural('workforce.quality.way.earlier', results.length - 1),
              bare: true,
              children: [
                for (final one in results.skip(1))
                  Padding(padding: const EdgeInsets.only(bottom: 16), child: _way(context, one)),
              ],
            ),
          if (before.isNotEmpty)
            Folded(title: t('before'), bare: true, children: [CheckRows(before)]),
          if (acts.isNotEmpty) ActBar(others: acts, firm: false),
        ],
      ),
    );
  }

  /// One result: how it stood its checks, and who looked at it with what they said.
  Widget _way(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final reviews = rowsOf(one['reviews']);
    final counted = [
      for (final check in rowsOf(one['checks']))
        if (const {'passed': true, 'noted': true, 'failed': false}[mapOf(check['state'])['code']]
            case final isHeld?)
          isHeld,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        if (result == null)
          Text(
            _t(strings, 'result', {'n': countOf(context, one['number'])}),
            style: theme.titleSmall,
          ),
        // The page of one result draws them already.
        if (result == null && counted.isNotEmpty) ChecksHeld(counted, color: context.hues.teal.hue),
        CheckRows(
          rowsOf(one['checks']),
          aside: {
            for (final review in reviews)
              for (final check in rowsOf(mapOrNull(review['set_aside'])?['checks']))
                '${check['key']}',
          },
        ),
        if (reviews.isEmpty)
          QuietLine(_t(strings, 'nobodyLooked'))
        else ...[
          Text(_t(strings, 'reviews'), style: theme.titleSmall),
          for (final review in reviews.reversed)
            ReviewSaid(review, auth: auth, filters: filters, isBeside: true),
        ],
      ],
    );
  }

  PageAct _look(Strings strings, Json one) => askAct(
    _t(strings, 'look'),
    title: _t(strings, 'lookTitle'),
    body: _t(strings, 'lookBody'),
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => work.askForALook(idOf(one['id'])),
    done: _t(strings, 'lookAsked'),
  );

  PageAct _outcome(Strings strings, Json told) => askAct(
    _t(strings, 'outcome'),
    title: _t(strings, 'outcomeTitle'),
    body: _t(strings, 'outcomeBody'),
    asks: () async =>
        (_) => [
          FormAsk.choice('verdict', _t(strings, 'outcomeWhich'), [
            for (final one in rowsOf(told['outcomes']))
              ('${one['code']}', saidIn(strings, one) ?? '', null),
          ], required: true),
          noteAsk('note', _t(strings, 'outcomeNote'), hint: _t(strings, 'outcomeHint')),
        ],
    send: (answers) => work.sayOutcome(order, answers),
    done: _t(strings, 'outcomeSaid'),
  );
}

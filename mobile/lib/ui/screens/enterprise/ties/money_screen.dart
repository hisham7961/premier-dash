/// How much of the money hangs together from the shop to the bank, and where a number in hand went.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../data/enterprise/money_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/lights.dart' show LargeSentence;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'money_parts.dart';
import 'money_way.dart';

class MoneyScreen extends StatefulWidget {
  const MoneyScreen({super.key, required this.auth, required this.filters, this.number = ''});

  final AuthController auth;
  final FiltersController filters;

  /// What is looked for at once, as a link named it.
  final String number;

  @override
  State<MoneyScreen> createState() => _MoneyScreenState();
}

class _MoneyScreenState extends State<MoneyScreen> with ToldOfOne {
  late final _typed = TextEditingController(text: widget.number);
  late String _number = widget.number.trim();

  @override
  void dispose() {
    _typed.dispose();
    super.dispose();
  }

  void _find() => setState(() => _number = _typed.text.trim());

  /// Whoever came with a number is answered first; without one the way leads and the search grips into it.
  late final bool _isFollowed = widget.number.trim().isNotEmpty;

  /// What the server said of the way, for the pieces under it.
  List<Json> _told = const [];

  @override
  void letGo() => _told = const [];

  /// The currency the way is drawn in, where another one was chosen than that of most records.
  String? _currency;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.money',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      nowOf(subject.desk);
      final money = MoneyRepository(subject.desk);
      Widget way(Cuts? grip) => AsyncSection<Json>(
        key: ValueKey('${subject.desk}'),
        rows: 6,
        panel: true,
        called: moneySay(Strings.of(context), 'agreedTitle'),
        grip: grip,
        load: () async {
          final answer = await money.agreed();
          if (isStillOf(subject.desk)) setState(() => _told = rowsOf(answer['data']));

          return answer;
        },
        builder: (context, answer) => _way(context, answer, grip),
      );
      Widget number(Cuts? grip) => _follow(context, money, subject, grip);
      final cannot = [
        for (final one in _told)
          if (countOf(one['cannot']) > 0) one,
      ];
      final beside = [
        for (final one in _told)
          if (!isOnTheWay(one)) one,
      ];

      return [
        Sides.led([
          if (!_isFollowed && Gripping.isFor(context))
            Gripping(above: way, below: number)
          else
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: _isFollowed ? [number(null), way(null)] : [way(null), number(null)],
            ),
          if (cannot.isNotEmpty) CannotBeTied(cannot),
          if (beside.isNotEmpty) BesideTheWay(beside),
        ]),
      ];
    },
  );

  /// How many records are tied, and the way of the money in one currency.
  Widget _way(BuildContext context, Json answer, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
    final all = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);
    int counted(String key) => all.fold(0, (sum, one) => sum + countOf(one[key]));
    final records = <String, int>{};
    for (final one in all.where(isOnTheWay)) {
      records.update(
        currencyOf(one),
        (n) => n + countOf(one['count']),
        ifAbsent: () => countOf(one['count']),
      );
    }
    final currencies = [...records.keys]..sort((a, b) => records[b]!.compareTo(records[a]!));
    final currency = currencies.contains(_currency) ? _currency : currencies.firstOrNull;

    return Tile(
      title: t(all.isEmpty ? 'agreedTitle' : 'tied'),
      about: meta['from'] == null
          ? null
          : t('daysOf', {
              'from': isolated(formats.dayInList('${meta['from']}')),
              'to': isolated(formats.dayInList('${meta['to']}')),
            }),
      beside: currencies.length < 2
          ? null
          : Segments<String>(
              choices: [for (final one in currencies) (one, one)],
              chosen: currency!,
              onChoose: (one) => setState(() => _currency = one),
            ),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (all.isEmpty) ...[
              LargeSentence(t('nothingAsked'), style: context.type.headlineSmall),
              AboveGrip(grip, child: Text(t('nothingAskedMeans'))),
            ] else ...[
              Wrap(
                spacing: Space.two,
                crossAxisAlignment: WrapCrossAlignment.end,
                children: [
                  Digits(
                    Decimal.tryParse('${counted('tied')}'),
                    style: FigureSize.lead.style(context),
                  ),
                  Text(t('tiedSay', {'all': isolated(formats.count(counted('count')))})),
                ],
              ),
              if (currency != null) WayToBank(stagesOf(all, currency)),
              AboveGrip(grip, child: Text(t('chainKey'), style: context.type.bodySmall)),
            ],
          ],
        ),
      ),
    );
  }

  /// A number in hand, and the records it belongs to: asked and answered in one piece.
  Widget _follow(
    BuildContext context,
    MoneyRepository money,
    EnterpriseSubject subject,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    final entity = subject.companies.single['id'];
    String t(String key) => moneySay(strings, key);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Text(t('findTitle'), style: context.type.titleSmall)),
            FindField(
              says: t('number'),
              help: t('numberHint'),
              controller: _typed,
              onSubmitted: (_) => _find(),
            ),
            Act(t('find'), kind: ActKind.main, isWide: true, onPressed: _find),
            if (_number.isNotEmpty)
              AsyncSection<List<Json>>(
                key: ValueKey('${subject.desk}$_number'),
                rows: 1,
                called: t('found'),
                load: () => money.find(_number),
                builder: (context, sides) => sides.isEmpty
                    ? Text(t('notFound'), style: context.type.titleSmall)
                    : Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Text(t('found'), style: context.type.titleSmall),
                          for (final side in sides)
                            switch (enterpriseLink(
                              context,
                              wayOf(side, entity),
                              auth: widget.auth,
                              filters: widget.filters,
                            )) {
                              final go => EntryRow(
                                name: sideName(strings, side),
                                about: [
                                  if (side['hidden'] == true) t('hidden'),
                                  if (side['gone'] == true) t('gone'),
                                  placeAndDay(context, side),
                                ].where((line) => line.isNotEmpty).join('\n'),
                                figure: side['amount'] == null
                                    ? null
                                    : Figure(Metric.from(side['amount'])),
                                onTap: go,
                                goesOn: go != null,
                              ),
                            },
                        ],
                      ),
              ),
          ],
        ),
      ),
    );
  }
}

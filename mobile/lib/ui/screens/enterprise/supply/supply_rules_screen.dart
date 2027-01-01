/// What stores hold, how the bills of a consignment are shared out and what suppliers are measured by: what waits, what
/// holds and what held. Below it the counts that differ from the books, and what somebody found.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/enterprise/supply_rules_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/choosing.dart';
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../keep/keep_parts.dart' show listed;
import '../links/match_parts.dart' show saidBy;
import '../stretches.dart';
import '../threads.dart';

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.supply.$key', args);

String _title(Strings strings, Object? word) => switch (mapOf(word)['title']) {
  final String name => name,
  final said => saidBy(strings, said) ?? '',
};

String _valueOf(Object? word) => '${mapOf(word)['value']}';

class SupplyRulesScreen extends StatelessWidget {
  const SupplyRulesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.supply_rules',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final supply = SupplyRulesRepository(subject.desk);
      final company = subject.companies.single['id'];
      VoidCallback? opens(String view) => enterpriseLink(
        context,
        '/enterprise/supply?view=supply.$view&entity=$company',
        auth: auth,
        filters: filters,
      );
      final seesStock = auth.user?.can('inventory.view') ?? false;
      final approvals = approvalsLink(context, company, auth: auth, filters: filters);
      // The lead says which count is furthest from the books and the list has all of them: one answer for both.
      Future<Json>? counts;

      return [
        AsyncSection<Json>(
          key: ValueKey('rules ${subject.desk}'),
          rows: 6,
          panel: true,
          load: () async {
            final its = seesStock ? counts = supply.differences() : null;
            its?.ignore();
            final told = await supply.all();
            try {
              return {...told, 'counts': await its};
            } on Object {
              // The list of the counts says that they did not come, and asks again.
              return told;
            }
          },
          builder: (context, told) =>
              _Reckoned(told, supply: supply, approvals: approvals, landed: opens('landed')),
        ),
        if (seesStock)
          AsyncSection<Json>(
            key: ValueKey('differences ${subject.desk}'),
            called: _say(strings, 'differences'),
            rows: 3,
            load: () {
              final its = counts;
              counts = null;

              return its ?? supply.differences();
            },
            builder: (context, told) =>
                _differences(context, told, supply: supply, stores: opens('stores')),
          ),
      ];
    },
  );
}

String _count(BuildContext context, Object? value) =>
    isolated(formatsOf(context).count(num.tryParse('$value')));

/// What a rule says besides what it is about: for which consignments, by what, and its figures.
List<String> _saysOf(BuildContext context, Json rule) {
  final strings = Strings.of(context);
  String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);

  return [
    if (rule['bill'] != null)
      [
        rule['consignment'] == null
            ? t('everyConsignment')
            : t('consignment', {'name': isolated('${rule['consignment']}')}),
        amidLine(t('sharedBy', {'what': amidLine(_title(strings, rule['by']))})),
      ].join(strings.isArabic ? '، ' : ', '),
    if (rowsOf(rule['shares']) case final shares when shares.isNotEmpty)
      [
        for (final one in shares)
          t('is', {'what': isolated('${one['article']}'), 'n': isolated('${one['part']}%')}),
      ].join(strings.isArabic ? '، ' : ', '),
    if (rowsOf(rule['says']) case final says when says.isNotEmpty)
      [
        for (final one in says)
          t('is', {'what': _title(strings, one), 'n': _count(context, one['is'])}),
      ].join(strings.isArabic ? '، ' : ', '),
  ];
}

String _nameOf(Strings strings, Json rule) =>
    _title(strings, rule['store'] ?? rule['bill'] ?? rule['kind']);

/// Who said it and who answered.
Widget _who(BuildContext context, Json rule) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final isStore = rule['store'] != null;
  String by(String key, Object? name, Object? day) =>
      _say(strings, key, {'name': isolated('$name'), 'day': isolated(formats.date('$day'))});

  return Builder(
    builder: (context) => Text(
      [
        by(isStore ? 'saidBy' : 'proposedBy', rule['proposed_by'], rule['proposed_at']),
        if (rule['decided_by'] != null && !isStore)
          by('decidedBy', rule['decided_by'], rule['decided_at']),
      ].join('\n'),
      style: context.type.bodySmall,
    ),
  );
}

/// How the supply is reckoned today: each bill on its thread to what it is shared out by, what waits for somebody,
/// what a supplier is measured by, what the stores hold, and last what else was said and what held before.
class _Reckoned extends StatefulWidget {
  const _Reckoned(this.told, {required this.supply, required this.approvals, required this.landed});

  final Json told;
  final SupplyRulesRepository supply;
  final VoidCallback? approvals;
  final VoidCallback? landed;

  @override
  State<_Reckoned> createState() => _ReckonedState();
}

class _ReckonedState extends State<_Reckoned> {
  /// The most the server answers with, newest first.
  static const _most = 200;

  /// The bill that is read, by its kind.
  String? _bill;

  List<Json> get _rules => rowsOf(widget.told['data']);
  Json get _meta => mapOf(widget.told['meta']);

  static bool _holds(Json rule) => _valueOf(rule['state']) == 'holds';
  static bool _waits(Json rule) => _valueOf(rule['state']) == 'proposed';
  static bool _isOfAll(Json rule) => rule['bill'] != null && rule['consignment'] == null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    final rules = _rules;
    final acts = _meta['may_say'] == true ? _Acts(strings, widget.supply, _meta) : null;
    final waits = [
      for (final one in rules)
        if (_waits(one)) one,
    ];
    final counts = mapOf(widget.told['counts']);
    final unread = [
      for (final one in rowsOf(counts['data']))
        if (one['look'] == null) one,
    ].firstOrNull;
    final score = rules.where((one) => _valueOf(one['kind']) == 'score' && _holds(one)).firstOrNull;
    final wants = waits.isNotEmpty
        ? (Cuts? grip) => _waiting(context, waits, grip)
        : unread != null
        ? (Cuts? grip) => _apart(context, unread, counts, grip)
        : null;
    Widget weighs(Cuts? grip) => _weights(context, score, acts, grip);
    final second = wants ?? weighs;

    // What stands on no thread, in no store and on no block of its own above.
    final rest = [
      for (final one in rules)
        if (_waits(one) && one != waits.last ||
            _holds(one) &&
                one != score &&
                one['store'] == null &&
                !(_isOfAll(one) && _billOf(one) != null))
          one,
    ];
    final over = [
      for (final one in rules)
        if (!_waits(one) && !_holds(one)) one,
    ];

    return Sides.led([
      if (Gripping.isFor(context))
        Gripping(above: (grip) => _lead(context, acts, grip), below: second)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [_lead(context, acts, null), second(null)],
        ),
      if (wants != null) weighs(null),
      ?_stores(context, acts),
      if (rest.isNotEmpty || acts != null)
        RowPanel(
          title: t('rules'),
          // Shares hold for one consignment, and those that do stand here.
          foot: acts == null ? null : ActBar(others: [acts.shares()], firm: false),
          children: [
            if (rest.isEmpty) Blank(title: t('noneHere'), room: Room.row),
            for (final one in rest) _rule(context, one, acts),
          ],
        ),
      if (over.isNotEmpty)
        Tile(
          child: FoldRow(
            name: t('endedOnes'),
            figureText: '${over.length}',
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final one in over) _rule(context, one, null)],
            ),
          ),
        ),
      if (widget.landed != null || rules.length >= _most)
        RowPanel(
          foot: rules.length >= _most
              ? Text(t('atMost', {'n': _most}), style: context.type.bodySmall)
              : null,
          children: [
            if (widget.landed case final open?)
              EntryRow(name: t('openLanded'), goesOn: true, onTap: open),
          ],
        ),
    ]);
  }

  /// The kind of a bill as it is offered. Null where a rule is about one that is offered no longer.
  Json? _billOf(Json rule) =>
      rowsOf(_meta['bills']).where((one) => _valueOf(one) == _valueOf(rule['bill'])).firstOrNull;

  static final _hues = <HueStep Function(Spectrum)>[
    (hues) => hues.violet,
    (hues) => hues.teal,
    (hues) => hues.azure,
    (hues) => hues.orchid,
    (hues) => hues.sky,
  ];

  Widget _lead(BuildContext context, _Acts? acts, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    Json? of(Object? bill, bool Function(Json) stands) => _rules
        .where((one) => _isOfAll(one) && _valueOf(one['bill']) == bill && stands(one))
        .firstOrNull;

    final bills = [
      for (final one in rowsOf(_meta['bills']))
        (one, rule: of(one['value'], _holds), asked: of(one['value'], _waits)),
    ];
    final drivers = rowsOf(_meta['drivers']);
    final first = _rules.where(_waits).lastOrNull;
    List<Thread> threads(Object? driver) => [
      for (final one in bills)
        if ((one.rule == null ? null : _valueOf(one.rule!['by'])) == driver)
          Thread(
            _valueOf(one.$1),
            _title(strings, one.$1),
            // The one that waits longest is told in full beside this piece.
            about: one.asked == null || one.asked!['id'] == first?['id']
                ? null
                : t('askedBy', {'what': _title(strings, one.asked!['by'])}),
            says: one.asked == null
                ? null
                : t('askedBy', {'what': _title(strings, one.asked!['by'])}),
            look: one.rule != null
                ? ThreadLook.firm
                : one.asked != null
                ? ThreadLook.open
                : ThreadLook.usual,
          ),
    ];
    final read = bills.where((one) => _valueOf(one.$1) == _bill).firstOrNull;

    return Tile(
      title: t('bills'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Threads(
              [
                for (final (at, one) in drivers.indexed)
                  if (threads(one['value']) case final its when its.isNotEmpty)
                    ThreadEnd(_title(strings, one), _hues[at % _hues.length], its),
                if (threads(null) case final its when its.isNotEmpty)
                  // Those that wait first, for they are pressed.
                  ThreadEnd(t('itself'), (hues) => hues.lime, [
                    for (final look in const [ThreadLook.open, ThreadLook.usual])
                      for (final one in its)
                        if (one.look == look) one,
                  ]),
              ],
              chosen: _bill,
              onChoose: (bill) => setState(() => _bill = _bill == bill ? null : bill),
            ),
            if (read != null)
              for (final one in [?read.rule, ?read.asked])
                _said(context, one, name: _title(strings, read.$1)),
            if (acts != null)
              ActBar(
                first: acts.bill(_bill),
                others: [if (read?.rule case final rule?) acts.end(rule)],
                firm: false,
              ),
            AboveGrip(
              grip,
              child: read != null
                  ? null
                  : ProseText(
                      t(
                        bills.any((one) => one.rule != null || one.asked != null)
                            ? 'unsaid'
                            : _rules.isEmpty
                            ? 'none'
                            : 'itselfMeans',
                      ),
                      style: context.type.bodySmall,
                    ),
            ),
          ],
        ),
      ),
    );
  }

  /// A rule on the black piece, once its thread was pressed.
  Widget _said(BuildContext context, Json rule, {required String name}) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Text(
          _waits(rule)
              ? '$name: ${_say(strings, 'askedBy', {'what': _title(strings, rule['by'])})}'
              : '$name: ${_saysOf(context, rule).first}',
          style: context.type.titleMedium,
        ),
        ProseText(isolated('${rule['why']}'), style: context.type.bodyMedium),
        _who(context, rule),
      ],
    );
  }

  /// The one that was proposed first, with what a second person has to know of it.
  Widget _waiting(BuildContext context, List<Json> waits, Cuts? grip) {
    final strings = Strings.of(context);
    final first = waits.last;
    final way = widget.approvals;

    return Tile(
      rank: way == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(_title(strings, first['state']))),
            Text(_nameOf(strings, first), style: FigureSize.head.words(context)),
            for (final line in _saysOf(context, first)) Text(line, style: context.type.titleSmall),
            ProseText(isolated('${first['why']}')),
            _who(context, first),
            if (way != null)
              Act(strings('legal.shared.openApprovals'), kind: ActKind.main, onPressed: way),
            if (waits.length > 1)
              Text(
                _say(strings, 'moreWait', {'n': isolated('${waits.length - 1}')}),
                style: context.type.bodySmall,
              ),
          ],
        ),
      ),
    );
  }

  /// The count that is furthest from the books and that nobody looked at.
  Widget _apart(BuildContext context, Json one, Json counts, Cuts? grip) {
    final strings = Strings.of(context);
    final mayLook = mapOf(counts['meta'])['may_look'] == true;

    return Tile(
      rank: mayLook ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(_say(strings, 'nobodyLooked'))),
            NameText('${one['name']}', style: FigureSize.head.words(context)),
            _face(context, one),
            if (mayLook) ActBar(first: _look(strings, widget.supply, mapOf(counts['meta']), one)),
          ],
        ),
      ),
    );
  }

  Widget _weights(BuildContext context, Json? rule, _Acts? acts, Cuts? grip) {
    final strings = Strings.of(context);
    final said = {for (final one in rowsOf(rule?['says'])) one['value']: one['is']};
    final usual = mapOf(_meta['usual_weights']);

    return Tile(
      block: (hues) => hues.teal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                _say(strings, 'measured'),
                about: rule == null ? _say(strings, 'usualOnes') : null,
              ),
            ),
            Pillars(
              [
                for (final one in rowsOf(_meta['parts']))
                  Pillar(
                    _title(strings, one),
                    Decimal.tryParse(
                      _Acts._boxed(said[one['value']] ?? (rule == null ? usual[one['value']] : 0)),
                    ),
                    (hues) => hues.teal,
                    isNotYet: rule == null,
                  ),
              ],
              high: 104,
              measure: const Measure(unit: '%'),
              says: _say(strings, 'measured'),
              unknown: _say(strings, 'unknown'),
            ),
            if (rule != null) ...[
              ProseText(isolated('${rule['why']}'), style: context.type.bodyMedium),
              _who(context, rule),
            ],
            if (acts != null)
              ActBar(first: acts.score(), others: [if (rule != null) acts.end(rule)], firm: false),
          ],
        ),
      ),
    );
  }

  /// What the stores hold, those that something was said of; the days their goods are to last on one scale.
  Widget? _stores(BuildContext context, _Acts? acts) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    final its = [
      for (final one in _rules)
        if (one['store'] != null && _holds(one)) one,
    ];
    final offered = rowsOf(_meta['stores']);
    final untold = [
      for (final one in offered)
        if (!its.any((rule) => _valueOf(rule['store']) == one['value']))
          isolated(_title(strings, one)),
    ];
    if (its.isEmpty && offered.isEmpty) return null;

    Json? part(Json rule, String key) =>
        rowsOf(rule['says']).where((one) => one['value'] == key).firstOrNull;
    double? days(Json rule, String key) => double.tryParse('${part(rule, key)?['is']}');
    final longest = [
      for (final one in its) ...[?days(one, 'most_days'), ?days(one, 'least_days')],
    ].fold(0.0, math.max);

    return RowPanel(
      title: t('storesHold'),
      foot: acts == null || offered.isEmpty ? null : ActBar(others: [acts.store()], firm: false),
      children: [
        for (final one in its)
          FoldRow(
            name: _title(strings, one['store']),
            figureText: switch (part(one, 'pieces')) {
              final said? => _count(context, said['is']),
              _ => null,
            },
            under: switch (part(one, 'pieces')) {
              final said? => _title(strings, said),
              _ => null,
            },
            about: amidLines([
              for (final said in rowsOf(one['says']))
                if (said['value'] != 'pieces')
                  t('is', {
                    'what': _title(strings, said),
                    'n': said['value'] == 'cost_a_month'
                        ? isolated(
                            '${formatsOf(context).count(num.tryParse('${said['is']}'))}\u00A0${_meta['currency']}',
                          )
                        : _count(context, said['is']),
                  }),
            ]).join(strings.isArabic ? '، ' : ', '),
            beneath: switch ((days(one, 'least_days'), days(one, 'most_days'))) {
              (final least?, final most?) when longest > 0 => Stretches([
                (
                  from: least / longest,
                  to: most / longest,
                  look: StretchLook.whole,
                  hue: (hues) => hues.amber,
                ),
              ], isTime: true),
              _ => null,
            },
            within: (context) => _behind(context, one, [
              if (acts != null) ...[acts.store(one), acts.end(one)],
            ]),
          ),
        if (untold.isNotEmpty)
          EntryRow(name: t('noLimit'), about: untold.join(strings.isArabic ? '، ' : ', ')),
      ],
    );
  }

  Widget _rule(BuildContext context, Json rule, _Acts? acts) {
    final strings = Strings.of(context);

    return FoldRow(
      name: _nameOf(strings, rule),
      about: _saysOf(context, rule).join('\n'),
      state: _waits(rule) ? NewsMark(_title(strings, rule['state']), news: News.watch) : null,
      within: (context) =>
          _behind(context, rule, [if (acts != null && _holds(rule)) acts.end(rule)]),
    );
  }

  static Widget _behind(BuildContext context, Json rule, List<PageAct> acts) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      ProseText(isolated('${rule['why']}')),
      _who(context, rule),
      if (acts.isNotEmpty) ActBar(others: acts, firm: false),
    ],
  );
}

/// What was counted against what the books say: each in words, with its bar under it on one scale.
Widget _face(BuildContext context, Json one) {
  final strings = Strings.of(context);
  final [counted, booked] = [
    for (final key in const ['counted', 'in_books'])
      (double.tryParse('${one[key]}') ?? 0).clamp(0.0, double.infinity),
  ];
  final most = math.max(counted, booked);
  List<Widget> line(String words, double value, StretchLook look) => [
    Text(words, style: context.type.bodyMedium),
    if (most > 0) Stretches([(from: 0, to: value / most, look: look, hue: (hues) => hues.amber)]),
  ];

  return Builder(
    builder: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        ...line(
          _say(strings, 'counted', {
            'n': _count(context, one['counted']),
            'day': isolated(formatsOf(context).date('${one['counted_on']}')),
          }),
          counted,
          StretchLook.whole,
        ),
        ...line(
          _say(strings, 'booked', {'n': _count(context, one['in_books'])}),
          booked,
          StretchLook.outline,
        ),
      ],
    ),
  );
}

PageAct _look(Strings strings, SupplyRulesRepository supply, Json meta, Json one) {
  String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);

  return askAct(
    t('look.act'),
    title: t('look.title', {'name': isolated('${one['name']}')}),
    record: listed(strings, [
      t('counted', {
        'n': isolated('${one['counted']}'),
        'day': isolated(dayIn(strings, one['counted_on']) ?? ''),
      }),
      t('booked', {'n': isolated('${one['in_books']}')}),
    ]),
    body: t('look.means'),
    action: t('keep'),
    asks: () async =>
        (_) => [
          FormAsk.choice(
            'found',
            t('look.found'),
            _choices(strings, meta['found']),
            required: true,
          ),
          noteAsk('note', t('look.note')),
        ],
    send: (answers) => supply.look({
      'article': one['article'],
      'counted': one['counted'],
      'in_books': one['in_books'],
      'found': answers['found'],
      'note': '${answers['note'] ?? ''}'.trim(),
    }),
    done: t('kept'),
  );
}

/// The counts that differ from the books, and what somebody found.
Widget _differences(
  BuildContext context,
  Json told, {
  required SupplyRulesRepository supply,
  required VoidCallback? stores,
}) {
  final strings = Strings.of(context);
  String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
  final all = rowsOf(told['data']);
  final meta = mapOf(told['meta']);

  return RowPanel(
    title: t('differences'),
    about: switch (meta['compared']) {
      _ when all.isNotEmpty => t('differencesSay'),
      final int n when n > 0 => t('agrees', {'n': n}),
      _ => t('noneCompared'),
    },
    children: [
      for (final one in all)
        if (one['look'] case final Map<String, dynamic> look)
          FoldRow(
            name: '${one['name']}',
            figureText: _count(context, one['more']),
            about: _title(strings, look['found']),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                _face(context, one),
                ProseText(isolated('${look['note']}')),
                Text(
                  t('lookedBy', {
                    'what': _title(strings, look['found']),
                    'name': isolated('${look['by']}'),
                    'day': isolated(formatsOf(context).date('${look['at']}')),
                  }),
                  style: context.type.bodySmall,
                ),
              ],
            ),
          )
        else
          FoldRow(
            name: '${one['name']}',
            figureText: _count(context, one['more']),
            state: NewsMark(t('nobodyLooked'), news: News.watch),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                _face(context, one),
                if (meta['may_look'] == true)
                  ActBar(others: [_look(strings, supply, meta, one)], firm: false),
              ],
            ),
          ),
      if (stores != null) EntryRow(name: t('openStores'), goesOn: true, onTap: stores),
    ],
  );
}

List<(String, String, String?)> _choices(Strings strings, Object? list, {String? without}) => [
  for (final one in rowsOf(list))
    if (one['value'] != without) ('${one['value']}', _title(strings, one), null),
];

class _Acts {
  const _Acts(this.strings, this.supply, this.meta);

  final Strings strings;
  final SupplyRulesRepository supply;
  final Json meta;

  String _t(String key) => _say(strings, key);

  static String _typed(Json answers, String key) => '${answers[key] ?? ''}'.trim();

  /// A figure as it is typed: without the empty places the server keeps behind it.
  static String _boxed(Object? value) =>
      '$value'.contains('.') ? '$value'.replaceFirst(RegExp(r'\.?0+$'), '') : '$value';

  FormAsk _why() => noteAsk('why', _t('why'), hint: _t('whyHint'));

  FormAsk _bill() =>
      FormAsk.choice('bill', _t('bill.bill'), _choices(strings, meta['bills']), required: true);

  PageAct store([Json? rule]) => askAct(
    rule == null ? _t('store.act') : _t('change'),
    held: {
      if (rule != null) 'store': _valueOf(rule['store']),
      for (final one in rowsOf(rule?['says'])) '${one['value']}': _boxed(one['is']),
    },
    title: _t('store.title'),
    body: _t('store.means'),
    action: _t('keep'),
    folds: [
      (name: _t('store.days'), asks: const {'least_days', 'most_days', 'days_to_reach'}),
    ],
    asks: () async =>
        (_) => [
          FormAsk.choice(
            'store',
            _t('store.store'),
            _choices(strings, meta['stores']),
            required: true,
          ),
          for (final one in rowsOf(meta['of_a_store']))
            FormAsk.words(
              '${one['value']}',
              _title(strings, one),
              number: true,
              hint: one['value'] == 'cost_a_month' ? '${meta['currency']}' : null,
            ),
          _why(),
        ],
    send: (answers) => supply.say({
      'kind': 'store',
      'store': _typed(answers, 'store'),
      for (final one in rowsOf(meta['of_a_store']))
        if (_typed(answers, '${one['value']}').isNotEmpty)
          '${one['value']}': _typed(answers, '${one['value']}'),
      'why': _typed(answers, 'why'),
    }),
    done: _t('kept'),
  );

  PageAct bill([String? held]) => askAct(
    _t('bill.act'),
    held: {'bill': ?held},
    title: _t('bill.title'),
    body: _t('bill.means'),
    action: _t('propose'),
    asks: () async =>
        (_) => [
          _bill(),
          // Shares belong to one consignment and have a form of their own.
          FormAsk.choice(
            'by',
            _t('bill.by'),
            _choices(strings, meta['drivers'], without: 'share'),
            required: true,
          ),
          _why(),
        ],
    send: (answers) => supply.say({
      'kind': 'dividing',
      'bill': _typed(answers, 'bill'),
      'by': _typed(answers, 'by'),
      'why': _typed(answers, 'why'),
    }),
    done: _t('asked'),
  );

  /// The articles come with the consignment, so their boxes open once it is chosen.
  PageAct shares() {
    final found = <String, List<Json>>{};
    List<Json> articles(Json answers) => switch (answers['consignment']) {
      final Choice one => found[one.$1] ?? const [],
      _ => const [],
    };

    return askAct(
      _t('shares.act'),
      title: _t('shares.title'),
      body: '${_t('shares.means')} ${_t('shares.shareMeans')}',
      action: _t('propose'),
      asks: () async =>
          (answers) => [
            _bill(),
            pickAsk(
              'consignment',
              _t('shares.consignment'),
              hint: _t('shares.hint'),
              required: true,
              search: (words) async => [
                for (final one in await supply.consignments(words))
                  () {
                    found['${one['value']}'] = rowsOf(one['articles']);
                    return ('${one['value']}', '${one['title']}', null);
                  }(),
              ],
            ),
            for (final one in articles(answers))
              FormAsk.words(
                'share ${one['value']}',
                '${one['title']}',
                number: true,
                required: true,
                hint: one['value'] == articles(answers).last['value']
                    ? _together([
                        for (final each in articles(answers)) answers['share ${each['value']}'],
                      ])
                    : '%',
              ),
            _why(),
          ],
      send: (answers) => supply.say({
        'kind': 'dividing',
        'bill': _typed(answers, 'bill'),
        'consignment': (answers['consignment'] as Choice).$1,
        'by': 'share',
        'shares': {
          for (final one in articles(answers))
            '${one['value']}': _typed(answers, 'share ${one['value']}'),
        },
        'why': _typed(answers, 'why'),
      }),
      done: _t('asked'),
    );
  }

  /// What the parts come to while they are typed, under the last of them: they have to make a hundred.
  String _together(List<Object?> parts) {
    final sum = parts.fold(0.0, (all, one) => all + (double.tryParse(figureTyped(one ?? '')) ?? 0));

    return _say(strings, 'comesTo', {
      'n': sum.toStringAsFixed(2).replaceFirst(RegExp(r'\.?0+$'), ''),
    });
  }

  /// Opens with the usual weights, as on the web; what weighs now is drawn on the page behind it.
  PageAct score() => askAct(
    _t('score.act'),
    title: _t('score.title'),
    body: _t('score.means'),
    action: _t('propose'),
    held: {
      for (final MapEntry(:key, :value) in mapOf(meta['usual_weights']).entries) key: '$value',
    },
    asks: () async =>
        (answers) => [
          for (final one in rowsOf(meta['parts']))
            FormAsk.words(
              '${one['value']}',
              _title(strings, one),
              number: true,
              required: true,
              hint: one['value'] == rowsOf(meta['parts']).last['value']
                  ? _together([
                      for (final each in rowsOf(meta['parts'])) answers['${each['value']}'],
                    ])
                  : null,
            ),
          _why(),
        ],
    send: (answers) => supply.say({
      'kind': 'score',
      'weights': {
        for (final one in rowsOf(meta['parts']))
          '${one['value']}': _typed(answers, '${one['value']}'),
      },
      'why': _typed(answers, 'why'),
    }),
    done: _t('asked'),
  );

  PageAct end(Json rule) => askAct(
    _t('end.act'),
    title: _t('end.title'),
    record: _nameOf(strings, rule),
    body: _t('end.means'),
    danger: true,
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => supply.end(rule['id'] as Object),
    done: _t('end.done'),
  );
}

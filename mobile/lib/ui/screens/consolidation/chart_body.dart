/// The accounts of a group, and where each account of each company stands among them. A draft is
/// written here: an account of the group at a time, and a company's accounts one press each.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/choice_menu.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/choosing.dart' show ReadySheet, chooseOne;
import 'drafting.dart';
import 'group_pieces.dart';

class ChartBody extends StatelessWidget {
  const ChartBody(this.desk, this.paper, {super.key, this.editable = false});

  final GroupDesk desk;
  final Json paper;

  /// A draft this reader may change.
  final bool editable;

  List<Json> get _accounts => rowsOf(paper['accounts']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key) => strings('consolidation.chart.$key');
    final accounts = _accounts;

    // The fullest of them has the whole bar, whatever it stands under.
    final most = accounts.fold(1, (most, one) => math.max(most, countOf(one['placed'])));

    Widget row(Json account) {
      final name = _nameOf(strings, account);
      final placed = countOf(account['placed']);
      final said = isolated(formats.count(placed));
      final bar = Semantics(
        label: '${word('placedHere')}: $said',
        child: Bullet(
          value: placed.toDouble(),
          of: most.toDouble(),
          color: _hueOf(codeOf(account['class']))(context.hues).hue,
          high: 6,
        ),
      );
      if (!editable) return EntryRow(name: name, figureText: said, beneath: bar);

      return FoldRow(
        name: name,
        figureText: said,
        beneath: bar,
        within: (context) => Wrap(
          spacing: Space.two,
          runSpacing: Space.two,
          children: [
            Act(
              strings('app.edit'),
              sign: Signs.pencil,
              onPressed: () => askAndSettle(context, _writing(strings, account)),
            ),
            Act(
              word('remove'),
              harms: true,
              onPressed: () => askAndSettle(context, _removing(strings, account)),
            ),
          ],
        ),
      );
    }

    /// The first account of each kind has the name of the kind over it, which the others under it do not say again.
    final kinds = <String, List<Json>>{};
    for (final account in accounts) {
      (kinds[codeOf(account['class'])] ??= []).add(account);
    }
    final rows = [
      for (final held in kinds.values)
        for (final (at, account) in held.indexed)
          at > 0
              ? row(account)
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Padding(
                      padding: const EdgeInsets.only(top: Space.three),
                      child: Semantics(
                        header: true,
                        child: Text(
                          asCell(strings, account['class']),
                          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                        ),
                      ),
                    ),
                    row(account),
                  ],
                ),
    ];

    return Tile(
      title: word('accounts'),
      about: accounts.isEmpty ? null : strings.plural('consolidation.chart.count', accounts.length),
      beside: editable
          ? RoundAct(
              Signs.add,
              says: word('add'),
              onPressed: () => askAndSettle(context, _writing(strings, null)),
            )
          : null,
      child: accounts.isEmpty
          ? Blank(title: word('none'), room: Room.row)
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                ShortList(rows, first: _first),
                ProseText(
                  word('placedNote'),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ],
            ),
    );
  }

  /// What each kind of account is drawn in, as the web and the reports of the group have it.
  static HueStep Function(Spectrum) _hueOf(String kind) => switch (kind) {
    'asset' => (hues) => hues.azure,
    'liability' => (hues) => hues.coral,
    'equity' => (hues) => hues.violet,
    'income' => (hues) => hues.teal,
    'cost_of_sales' => (hues) => hues.amber,
    'expense' => (hues) => hues.orchid,
    _ => (hues) => hues.mute,
  };

  /// As many accounts as are read at once.
  static const _first = 12;

  /// The whole list goes back each time. An account that keeps its code keeps what stands on it.
  Future<String> _save(Strings strings, List<Json> accounts) async {
    await desk.repository.change(GroupPart.charts, idOf(paper['id']), {
      'effective_from': paper['effective_from'],
      'note': paper['note'],
      'accounts': accounts,
    });

    return strings('consolidation.chart.saved');
  }

  List<Json> _othersThan(Json? account) => [
    for (final one in _accounts)
      if (one['code'] != account?['code'])
        {
          'code': one['code'],
          'name': one['name'],
          'name_ar': one['name_ar'],
          'class': codeOf(one['class']),
        },
  ];

  /// [account] is null for a new one.
  Widget _writing(Strings strings, Json? account) {
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.chart.$key', args);

    return ReadySheet<Json>(
      load: GroupsRepository(desk.auth.api).options,
      builder: (context, options) {
        List<FormAsk> asks(Json _) => [
          FormAsk.words('code', word('code'), hint: word('codeHint'), required: true),
          FormAsk.choice(
            'class',
            word('class'),
            choicesOf(strings, options['classes']),
            required: true,
          ),
          FormAsk.words('name', word('nameEn'), required: true),
          FormAsk.words('name_ar', word('nameAr'), required: true),
        ];

        return FormSheet(
          title: account == null
              ? word('add')
              : word('changeTitle', {'account': _nameOf(strings, account)}),
          body: account == null ? null : word('changeBody'),
          action: strings('app.save'),
          held: account == null ? const {} : {...account, 'class': codeOf(account['class'])},
          asks: asks,
          send: (answers) => _save(
            strings,
            [..._othersThan(account), answersOf(asks(answers), answers)]..sort(byCode),
          ),
        );
      },
    );
  }

  Widget _removing(Strings strings, Json account) {
    final placed = countOf(account['placed']);

    return FormSheet(
      title: strings('consolidation.chart.removeTitle', {'account': _nameOf(strings, account)}),
      body: placed > 0 ? strings.plural('consolidation.chart.removeBody', placed) : null,
      action: strings('consolidation.chart.remove'),
      danger: true,
      send: (_) => _save(strings, _othersThan(account)),
    );
  }
}

/// An account of the group by its code and its name in the reader's language.
String _nameOf(Strings strings, Json account) =>
    accountIn({'code': account['code'], 'name': nameOf(strings, account)});

/// Where the accounts of one company stand among those of the group.
class Placings extends StatefulWidget {
  const Placings(this.desk, this.paper, {super.key, required this.editable});

  /// Whether there is anything to place, and somewhere to place it.
  static bool has(Json paper) =>
      rowsOf(paper['accounts']).isNotEmpty && rowsOf(paper['companies']).isNotEmpty;

  final GroupDesk desk;
  final Json paper;
  final bool editable;

  @override
  State<Placings> createState() => _PlacingsState();
}

class _PlacingsState extends State<Placings> {
  late int _company = _toBeginWith();
  bool _onlyLeft = false;
  String _words = '';
  int _most = _step;

  static const _step = 40;

  List<Json> get _companies => rowsOf(widget.paper['companies']);

  static int _idOf(Json one) => idOf(mapOf(one['company'])['id']);

  /// The first company that has something left to place.
  int _toBeginWith() => _idOf(
    _companies.firstWhere((one) => countOf(one['not_placed']) > 0, orElse: () => _companies.first),
  );

  @override
  void didUpdateWidget(Placings old) {
    super.didUpdateWidget(old);
    // It stays with its company while that fills up, unless the group has let go of it.
    if (!_companies.any((one) => _idOf(one) == _company)) _company = _toBeginWith();
  }

  void _show(VoidCallback change) => setState(() {
    change();
    _most = _step;
  });

  bool _isShown(Json account) =>
      (!_onlyLeft || (account['placed_on'] == null && account['is_beside'] != true)) &&
      '${account['code'] ?? ''} ${account['name'] ?? ''}'.toLowerCase().contains(
        _words.toLowerCase(),
      );

  Future<void> _choose() async {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final chosen = await showChoiceSheet<int>(
      context,
      title: strings('consolidation.placings.company'),
      value: _company,
      choices: [
        for (final one in _companies)
          (
            _idOf(one),
            strings('consolidation.placings.ofCompany', {
              'company': companyIn(strings, one['company']),
              'placed': isolated(formats.count(countOf(one['placed']))),
              'n': isolated(formats.count(countOf(one['accounts']))),
            }),
            null,
          ),
      ],
    );
    if (chosen != null && mounted) _show(() => _company = chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.placings.$key', args);
    final own = _companies.firstWhere((one) => _idOf(one) == _company);

    return Tile(
      title: word('title'),
      about: word('body'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ScopeLine([
            ScopePick(
              label: word('company'),
              value: word('ofCompany', {
                'company': companyIn(strings, own['company']),
                'placed': isolated(formats.count(countOf(own['placed']))),
                'n': isolated(formats.count(countOf(own['accounts']))),
              }),
              onTap: _choose,
            ),
          ]),
          FindField(says: word('search'), onChanged: (words) => _show(() => _words = words)),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Choice(
              word('onlyNotPlaced'),
              isOn: _onlyLeft,
              onChange: (only) => _show(() => _onlyLeft = only),
            ),
          ),
          AsyncSection<Json>(
            key: ValueKey(_company),
            load: () => widget.desk.repository.accountsOf(idOf(widget.paper['id']), _company),
            shape: Shape.rows(6),
            builder: (context, answer) {
              final found = [
                for (final account in rowsOf(answer['data']))
                  if (_isShown(account)) account,
              ];

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (found.isEmpty)
                    Blank(
                      title: word(
                        _words.isNotEmpty
                            ? 'noneFound'
                            : _onlyLeft
                            ? 'allPlaced'
                            : 'none',
                      ),
                      room: Room.row,
                    ),
                  for (final account in found.take(_most))
                    _Placed(
                      key: ValueKey(account['account_odoo_id']),
                      account,
                      on: widget.editable ? rowsOf(widget.paper['accounts']) : const [],
                      place: (code) => widget.desk.repository.place(
                        idOf(widget.paper['id']),
                        company: _company,
                        account: idOf(account['account_odoo_id']),
                        on: code,
                      ),
                    ),
                  if (found.length > _most) ...[
                    ProseText(
                      word('shown', {
                        'n': isolated(formats.count(_most)),
                        'all': isolated(formats.count(found.length)),
                      }),
                      style: context.type.bodySmall,
                    ),
                    Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: Act(word('more'), onPressed: () => setState(() => _most += _step)),
                    ),
                  ],
                ],
              );
            },
          ),
        ],
      ),
    );
  }
}

/// One account of a company and its place. On a draft a press on it offers the accounts it can
/// stand on, and the one chosen is saved at once.
class _Placed extends StatefulWidget {
  const _Placed(this.account, {super.key, required this.on, required this.place});

  final Json account;

  /// The accounts of the group, where this reader may change what stands on them.
  final List<Json> on;
  final Future<void> Function(String? code) place;

  @override
  State<_Placed> createState() => _PlacedState();
}

class _PlacedState extends State<_Placed> with Acts {
  /// Outside the balance sheet, or of no type in Odoo: it stands on no account of the group.
  bool get _canStand =>
      widget.account['is_beside'] != true && mapOrNull(widget.account['class']) != null;

  Json? get _place => mapOrNull(widget.account['placed_on']);

  Future<void> _choose() async {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.placings.$key', args);
    final here = '${_place?['code'] ?? ''}';

    final chosen = await chooseOne(
      context,
      title: word('placeOf', {'account': accountIn(widget.account)}),
      chosen: here,
      choices: [
        ('', word('nowhere'), null),
        for (final account in widget.on)
          if (standsWith(codeOf(widget.account['class']), codeOf(account['class'])))
            ('${account['code']}', _nameOf(strings, account), asCell(strings, account['class'])),
      ],
    );
    if (chosen == null || chosen.$1 == here) return;

    final done = await act(() => widget.place(chosen.$1.isEmpty ? null : chosen.$1));
    if (done && mounted) await settled(context, word('saved'));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.placings.$key');
    final account = widget.account;
    final opens = _canStand && widget.on.isNotEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          name: accountIn(account),
          // Where it stands is what is read here. Its type says why it can stand nowhere else.
          about: together(strings, [
            if (!_canStand)
              word(account['is_beside'] == true ? 'beside' : 'cannot')
            else if (_place case final place?)
              _nameOf(strings, place),
            '${word('type')}: ${mapOrNull(account['type']) == null ? word('noType') : said(strings, account['type'])}',
          ]),
          state: _canStand && _place == null ? NewsMark(word('nowhere'), news: News.watch) : null,
          goesOn: opens,
          onTap: opens && !busy ? _choose : null,
        ),
        if (busy) const LinearProgressIndicator(),
        if (refusals.isNotEmpty) RefusalNote(refusals),
      ],
    );
  }
}

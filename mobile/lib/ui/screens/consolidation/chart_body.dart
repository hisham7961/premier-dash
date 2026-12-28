/// The accounts of a group, and where each account of each company stands among them. A draft is
/// written here: an account of the group at a time, and a company's accounts one press each.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/choosing.dart' show ReadySheet, chooseOne;
import '../legal/compliance_pieces.dart'
    show FactRow, FirstFew, FootButton, PageAct, RowTile, RowsCard;
import '../legal/market_pieces.dart' show NothingYet;
import '../legal/searched_list.dart' show SearchField;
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
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      _listed(context),
      if (_accounts.isNotEmpty && rowsOf(paper['companies']).isNotEmpty)
        _Placings(desk, paper, editable: editable),
    ],
  );

  Widget _listed(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key) => strings('consolidation.chart.$key');
    final accounts = _accounts;

    return FirstFew(
      count: accounts.length,
      most: 12,
      builder: (context, shown, more) => RowsCard(
        title: word('accounts'),
        note: accounts.isEmpty
            ? null
            : strings.plural('consolidation.chart.count', accounts.length),
        action: editable
            ? (word('add'), () => askAndSettle(context, _writing(strings, null)))
            : null,
        rows: [
          for (final account in accounts.take(shown))
            RowTile(
              title: _nameOf(strings, account),
              lines: [
                asCell(strings, account['class']),
                '${word('placedHere')}: ${isolated(formats.count(countOf(account['placed'])))}',
              ],
              acts: [
                if (editable) ...[
                  PageAct.asking(
                    strings('app.edit'),
                    (context) => askAndSettle(context, _writing(strings, account)),
                  ),
                  PageAct.asking(
                    word('remove'),
                    (context) => askAndSettle(context, _removing(strings, account)),
                  ),
                ],
              ],
            ),
        ],
        foot: more,
        empty: word('none'),
      ),
    );
  }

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
class _Placings extends StatefulWidget {
  const _Placings(this.desk, this.paper, {required this.editable});

  final GroupDesk desk;
  final Json paper;
  final bool editable;

  @override
  State<_Placings> createState() => _PlacingsState();
}

class _PlacingsState extends State<_Placings> {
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
  void didUpdateWidget(_Placings old) {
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.placings.$key', args);

    return RowsCard(
      title: word('title'),
      note: word('body'),
      head: [
        ChoiceMenu<int>(
          label: word('company'),
          value: _company,
          choices: [
            for (final one in _companies)
              (
                _idOf(one),
                word('ofCompany', {
                  'company': companyIn(strings, one['company']),
                  'placed': isolated(formats.count(countOf(one['placed']))),
                  'n': isolated(formats.count(countOf(one['accounts']))),
                }),
              ),
          ],
          onChanged: (company) => _show(() => _company = company ?? _company),
        ),
        SearchField(
          label: word('search'),
          hint: '',
          value: _words,
          onChanged: (words) => _show(() => _words = words),
        ),
        SwitchListTile(
          contentPadding: EdgeInsets.zero,
          title: Text(word('onlyNotPlaced')),
          value: _onlyLeft,
          onChanged: (only) => _show(() => _onlyLeft = only),
        ),
      ],
      rows: [
        AsyncSection<Json>(
          key: ValueKey(_company),
          load: () => widget.desk.repository.accountsOf(idOf(widget.paper['id']), _company),
          rows: 6,
          builder: (context, answer) {
            final found = [
              for (final account in rowsOf(answer['data']))
                if (_isShown(account)) account,
            ];

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (found.isEmpty)
                  NothingYet(
                    word(
                      _words.isNotEmpty
                          ? 'noneFound'
                          : _onlyLeft
                          ? 'allPlaced'
                          : 'none',
                    ),
                  ),
                for (final (index, account) in found.take(_most).indexed) ...[
                  if (index > 0) const Divider(),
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
                ],
                if (found.length > _most) ...[
                  const Divider(),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 10, 16, 4),
                    child: ProseText(
                      word('shown', {
                        'n': isolated(formats.count(_most)),
                        'all': isolated(formats.count(found.length)),
                      }),
                      style: small,
                    ),
                  ),
                  FootButton(word('more'), () => setState(() => _most += _step)),
                ],
              ],
            );
          },
        ),
      ],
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
    final theme = Theme.of(context).textTheme;
    String word(String key) => strings('consolidation.placings.$key');
    final account = widget.account;

    return RowTile(
      title: accountIn(account),
      lines: [
        '${word('type')}: ${mapOrNull(account['type']) == null ? word('noType') : said(strings, account['type'])}',
        if (!_canStand) word(account['is_beside'] == true ? 'beside' : 'cannot'),
      ],
      onTap: _canStand && widget.on.isNotEmpty && !busy ? _choose : null,
      children: [
        if (_canStand)
          FactRow(
            word('place'),
            child: switch (_place) {
              final place? => ProseText(_nameOf(strings, place), style: theme.bodyMedium),
              null => ProseText(
                word('nowhere'),
                style: theme.bodyMedium?.copyWith(
                  color: PremierColors.of(context).warning,
                  fontWeight: FontWeight.w500,
                ),
              ),
            },
          ),
        if (busy) const LinearProgressIndicator(),
        if (refusals.isNotEmpty) RefusalNote(refusals),
      ],
    );
  }
}

/// Can the system I work with be connected, and what would it tell me?
///
/// The sockets lead: every provider that is known here is one of them, in the row of its area, and a row that is pressed
/// narrows the list to it. What was begun and not finished grips into them. A provider is then a name and what it tells;
/// what it asks for, and how far it is proven, is said on its row only where it is not what most of them say.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/choice_menu.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';
import 'sockets.dart';

class CatalogueScreen extends StatefulWidget {
  const CatalogueScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `search` and `area`, as a link named them.
  final Map<String, String> start;

  @override
  State<CatalogueScreen> createState() => _CatalogueScreenState();
}

class _CatalogueScreenState extends State<CatalogueScreen> {
  late String _search = widget.start['search'] ?? '';
  late String? _area = widget.start['area'];
  final _whole = <String>{};
  final _list = GlobalKey();

  /// The order they are looked for in: what sells, what brings buyers, where the money goes, then the rest.
  static const _areas = [
    'commerce',
    'marketing',
    'payments',
    'banking',
    'logistics',
    'technology',
    'own',
  ];

  /// How many of an area are read before the rest of it is asked for.
  static const _first = 3;

  String _t(String key, [Map<String, Object?>? args]) =>
      centerSay(Strings.of(context), 'catalogue.$key', args);

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.catalogue',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<(List<Json>, List<Json>)>(
          key: ValueKey('${subject.desk}'),
          rows: 10,
          panel: true,
          load: () async {
            final (connectors, accounts) = await (of.connectors(), of.accounts()).wait;

            return (rowsOf(connectors['data']), rowsOf(accounts['data']));
          },
          builder: (context, told) => _known(context, told.$1, [
            for (final one in told.$2)
              if (!const {'disconnected', 'retired'}.contains(one['state'])) one,
          ]),
        ),
      ];
    },
  );

  Widget _known(BuildContext context, List<Json> all, List<Json> accounts) {
    // Each provider with its accounts, as they were always counted: all but those that ended. How many of them only
    // began is told beside that, and takes nothing from it.
    (int, int) readOf(Json one) {
      final its = accounts.where((its) => mapOf(its['provider'])['key'] == one['key']);

      return (its.length, its.where(isBegun).length);
    }

    final areas = {for (final one in all) '${one['area']}'}.toList()
      ..sort((one, other) => _placeOf(one).compareTo(_placeOf(other)));
    final area = areas.contains(_area) ? _area : null;
    final begun = [
      for (final one in accounts)
        if (isBegun(one) && listOf(one['may']).isNotEmpty) one,
    ];
    Widget lead(Cuts? grip) => _board(context, all, areas, area, readOf, grip);
    Widget? below(BuildContext context, Cuts? grip) => begun.isNotEmpty
        ? _unfinished(context, begun, grip)
        : accounts.isNotEmpty
        ? _read(context, accounts, grip)
        : null;
    final hasBelow = accounts.isNotEmpty;

    return Sides.led([
      if (hasBelow && Gripping.isFor(context))
        Gripping(above: lead, below: (grip) => below(context, grip)!)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), ?below(context, null)],
        ),
      _register(context, all, areas, area, readOf),
      _otherwise(context, all),
    ]);
  }

  Widget _board(
    BuildContext context,
    List<Json> all,
    List<String> areas,
    String? area,
    (int, int) Function(Json one) readOf,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    Socket lookOf(Json one) => switch (readOf(one)) {
      (final connected, final begun) when connected > begun => Socket.read,
      (_, > 0) => Socket.begun,
      _ when one['can_be_connected'] == true => Socket.ready,
      _ => Socket.not,
    };
    final looks = [for (final one in all) lookOf(one)];
    final ready = all.where((one) => one['can_be_connected'] == true).length;

    return Tile(
      rank: Rank.lead,
      title: _t('canNow'),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Wrap(
              spacing: Space.two,
              crossAxisAlignment: WrapCrossAlignment.end,
              children: [
                Digits(Decimal.tryParse(ready), style: FigureSize.lead.style(context)),
                Padding(
                  padding: const EdgeInsets.only(bottom: Space.two),
                  child: Text(_t('ofKnown', {'all': isolated('${all.length}')})),
                ),
              ],
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in areas)
                  SocketRow(
                    name: _t('areas.$one'),
                    sockets: [
                      for (final it in all)
                        if (it['area'] == one) lookOf(it),
                    ]..sort((one, other) => one.index.compareTo(other.index)),
                    says: centerSay(strings, 'phone.whole', {
                      'ready': isolated(
                        '${all.where((it) => it['area'] == one && it['can_be_connected'] == true).length}',
                      ),
                      'all': isolated('${all.where((it) => it['area'] == one).length}'),
                    }),
                    isChosen: area == one,
                    isAside: area != null && area != one,
                    onTap: () => _narrow(area == one ? null : one),
                  ),
              ],
            ),
            AboveGrip(
              grip,
              child: SocketKey([
                for (final look in Socket.values)
                  if (looks.where((one) => one == look).length case final count when count > 0)
                    (
                      look,
                      look == Socket.begun
                          ? centerSay(strings, 'phone.begun')
                          : _t('looks.${look.name}'),
                      count,
                    ),
              ]),
            ),
          ],
        ),
      ),
    );
  }

  /// An area out of the sockets, and the list that is now about it.
  void _narrow(String? area) {
    Feel.choose();
    setState(() => _area = area);
    if (area == null) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final list = _list.currentContext;
      if (list == null) return;
      Scrollable.ensureVisible(
        list,
        duration: MediaQuery.disableAnimationsOf(list) ? Duration.zero : Time.slow,
        alignment: 0.12,
      );
    });
  }

  Widget _unfinished(BuildContext context, List<Json> begun, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            BesideGrip(grip, child: Headline(centerSay(strings, 'phone.begun'))),
            for (final one in begun)
              EntryRow(
                name: isolated('${one['name']}'),
                about: wordOf(strings, one, 'state_label'),
                goesOn: true,
                onTap: _open('/enterprise/integrations/accounts/${one['id']}/connect'),
              ),
          ],
        ),
      ),
    );
  }

  Widget _read(BuildContext context, List<Json> accounts, Cuts? grip) {
    final strings = Strings.of(context);
    final open = _open('/enterprise/integrations');

    return Tile(
      block: (hues) => hues.teal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(_t('accountsFact'))),
            Digits(Decimal.tryParse(accounts.length), style: FigureSize.high.style(context)),
            Text(_few(strings, [for (final one in accounts) isolated('${one['name']}')], 3)),
            if (open != null) WordLink.on(_t('showAll'), onPressed: open),
          ],
        ),
      ),
    );
  }

  Widget _register(
    BuildContext context,
    List<Json> all,
    List<String> areas,
    String? area,
    (int, int) Function(Json one) readOf,
  ) {
    final strings = Strings.of(context);
    final seen = [
      for (final one in all)
        if ((area == null || one['area'] == area) && _fits(one)) one,
    ];
    final proven = _usual([for (final one in all) wordOf(strings, one, 'state_label')]);
    final asks = _usual([for (final one in all) _asks(one)]);
    final isNarrow = area != null || _search.trim().isNotEmpty;

    return Tile(
      key: _list,
      title: _t('everyProvider'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ScopeLine([
            FindPick(
              term: _search,
              says: _t('searchHint'),
              onFind: (typed) => setState(() => _search = typed),
            ),
            ScopePick(
              label: _t('area'),
              value: area == null ? _t('everyArea') : _t('areas.$area'),
              onClear: area == null ? null : () => _narrow(null),
              onTap: () async {
                final chosen = await showChoiceSheet<String>(
                  context,
                  title: _t('area'),
                  value: area ?? '',
                  choices: [
                    ('', _t('everyArea'), null),
                    for (final one in areas) (one, _t('areas.$one'), null),
                  ],
                );
                if (chosen != null && mounted) {
                  setState(() => _area = chosen.isEmpty ? null : chosen);
                }
              },
            ),
          ]),
          if (seen.isEmpty)
            Blank(
              title: _t('noneFits'),
              room: Room.row,
              act: Act(
                _t('showAll'),
                onPressed: () => setState(() {
                  _area = null;
                  _search = '';
                }),
              ),
            ),
          for (final one in areas)
            if ([
                  for (final it in seen)
                    if (it['area'] == one) it,
                ]
                case final its when its.isNotEmpty)
              _ofArea(context, one, its, readOf, proven, asks, isWhole: isNarrow),
          if (seen.isNotEmpty)
            ProseText(
              [
                for (final (label, value) in [(_t('proven'), proven), (_t('asks'), asks)])
                  if (value != null)
                    strings('enterprise.ground.usualRow', {'label': label, 'value': value}),
              ].join(' '),
              style: context.type.bodySmall,
            ),
        ],
      ),
    );
  }

  Widget _ofArea(
    BuildContext context,
    String area,
    List<Json> its,
    (int, int) Function(Json one) readOf,
    String? proven,
    String? asks, {
    required bool isWhole,
  }) {
    final isOpen = isWhole || its.length <= _first + 1 || _whole.contains(area);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Semantics(
          header: true,
          child: Padding(
            padding: const EdgeInsets.only(top: Space.three, bottom: Space.one),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    _t('areas.$area'),
                    style: context.type.labelLarge?.copyWith(color: context.hues.teal.ink),
                  ),
                ),
                Text('${its.length}', style: context.type.bodySmall),
              ],
            ),
          ),
        ),
        for (final one in isOpen ? its : its.take(_first))
          _row(context, one, readOf(one), proven, asks),
        if (!isWhole && its.length > _first + 1)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.folds(
              _t('showAll'),
              isOpen: isOpen,
              onPressed: () => setState(() {
                if (!_whole.remove(area)) _whole.add(area);
              }),
            ),
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Json one, (int, int) its, String? proven, String? asks) {
    final strings = Strings.of(context);
    // They go on in a line: the first of them begins it.
    List<String> names(Object? sets) =>
        amidLines([for (final set in rowsOf(sets)) namedOf(strings, set)]);
    final (tells, byFile) = (names(one['datasets']), names(one['by_file_named']));
    final (connected, begun) = its;
    final (wants, state) = (_asks(one), wordOf(strings, one, 'state_label'));

    return EntryRow(
      name: namedOf(strings, one),
      about: [
        if (tells.isNotEmpty) _few(strings, tells, 2),
        if (wants != null && wants != asks) '${_t('asks')}: $wants',
        if (byFile.isNotEmpty) '${_t('byFile')}: ${_few(strings, byFile, 2)}',
        if (connected > 0)
          [
            strings.plural('enterprise.center.catalogue.connected', connected),
            if (begun > 0)
              begun >= connected
                  ? amidLine(centerSay(strings, 'phone.begun'))
                  : strings.plural('enterprise.center.phone.ofThemBegun', begun),
          ].join(strings.isArabic ? '، ' : ', ')
        else if (begun > 0)
          centerSay(strings, 'phone.begun'),
      ].join('\n'),
      state: state == null || state == proven ? null : NewsMark(state),
      goesOn: true,
      onTap: _open('/enterprise/integrations/catalogue/${one['key']}'),
    );
  }

  Widget _otherwise(BuildContext context, List<Json> all) {
    final strings = Strings.of(context);
    final byFile = all.where((one) => rowsOf(one['by_file_named']).isNotEmpty).length;
    final rows = [
      for (final (name, says, to) in [
        (
          'file',
          [
            _t('fileSays'),
            if (byFile > 0) strings.plural('enterprise.center.catalogue.fileFor', byFile),
          ].join(' '),
          '/enterprise/integrations/files',
        ),
        ('written', _t('writtenSays'), '/enterprise/connectors/written'),
      ])
        if (_open(to) case final open?)
          EntryRow(name: _t(name), about: says, goesOn: true, onTap: open),
    ];

    return rows.isEmpty
        ? const SizedBox.shrink()
        : RowPanel(title: _t('elsewhere'), children: rows);
  }

  String? _asks(Json one) => switch (one['signs_in']) {
    null => null,
    _ when one['has_consent'] == true => _t('consent'),
    final signs => _t('signs.$signs'),
  };

  static String _few(Strings strings, List<String> names, int most) {
    final comma = strings.isArabic ? '، ' : ', ';
    final more = names.length - most;

    return more <= 0
        ? names.join(comma)
        : strings.plural('enterprise.ground.andMore', more, {
            'names': names.take(most).join(comma),
            'count': '$more',
          });
  }

  /// What more than half of them say.
  static String? _usual(List<String?> all) {
    final said = all.nonNulls.toList();

    return {...said}
        .where((one) => said.where((other) => other == one).length * 2 > said.length)
        .firstOrNull;
  }

  static int _placeOf(String area) {
    final at = _areas.indexOf(area);

    return at < 0 ? _areas.length : at;
  }

  bool _fits(Json one) {
    final typed = _search.trim().toLowerCase();

    return typed.isEmpty ||
        [
          one['name'],
          one['name_ar'],
          for (final set in [...rowsOf(one['datasets']), ...rowsOf(one['by_file_named'])]) ...[
            set['name'],
            set['name_ar'],
          ],
        ].any((word) => '${word ?? ''}'.toLowerCase().contains(typed));
  }

  VoidCallback? _open(String to) =>
      enterpriseLink(context, to, auth: widget.auth, filters: widget.filters);
}

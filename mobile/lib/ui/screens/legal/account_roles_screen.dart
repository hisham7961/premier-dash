/// Which accounts are the owners', the lenders', next year's income and the warehouse's.
///
/// It is read from the role: every role is a field on the black piece, whole with the account that has it, an outline where
/// none does, and pressed there. The chart of accounts grips in beneath it, by the parts Odoo keeps it in.
///
/// Odoo has no type for any of these, so nothing is discovered and nothing is suggested from a name.
/// An account has a role once somebody gives it one, and the checks that need it wait until then.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/company_repository.dart';
import '../../../data/settings_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart' show isolateFigure;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'books_rights.dart' show closedAccountRows;
import 'choosing.dart';
import 'compliance_pieces.dart' show FootButton;
import 'officer_pieces.dart' show FootNote;

/// Opens them over a page, which is read again afterwards: some of what it says may wait for them.
Future<void> nameAccounts(
  BuildContext context,
  AuthController auth,
  FiltersController filters, [
  int? companyId,
]) async {
  await openPage<void>(
    context,
    AccountRolesScreen(auth: auth, filters: filters, companyId: companyId),
  );
  if (context.mounted) await SectionedPage.refresh(context);
}

class AccountRolesScreen extends StatefulWidget {
  const AccountRolesScreen({super.key, required this.auth, required this.filters, this.companyId});

  final AuthController auth;
  final FiltersController filters;

  /// Whose accounts it opens on. Null is the first of the companies chosen at the top.
  final int? companyId;

  @override
  State<AccountRolesScreen> createState() => _AccountRolesScreenState();
}

class _AccountRolesScreenState extends State<AccountRolesScreen> {
  late final _repository = AccountRolesRepository(widget.auth.api);
  late int? _company = widget.companyId;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('accounts.side.roles'))),
    body: SectionedPage(
      child: AsyncSection<Json>(
        key: ValueKey(_company),
        load: () => _repository.roles(_company),
        rows: 8,
        panel: true,
        builder: _page,
      ),
    ),
  );

  Future<void> _chooseCompany(BuildContext context, Object? now) async {
    final chosen = await chooseOne(
      context,
      title: Strings.of(context)('legal.audit.company'),
      chosen: '$now',
      choices: [
        for (final company in widget.filters.available)
          ('${company.id}', company.displayName, null),
      ],
    );
    if (chosen != null && mounted) setState(() => _company = int.parse(chosen.$1));
  }

  Widget _page(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final accounts = rowsOf(data['accounts']);
    final roles = rowsOf(meta['roles']);
    final here = rowsOf(data['books_kept_here']);
    final isChosen = widget.filters.available.length > 1;
    Future<void> give(Json account, String? role) =>
        _repository.give(idOf(account['account_id']), role);

    return Sides([
      if (isChosen)
        ScopeLine([
          ScopePick(
            label: strings('legal.audit.company'),
            value: named(data['company_name']),
            onTap: () => _chooseCompany(context, data['company_id']),
          ),
        ]),
      // Only books kept here have nothing in Odoo to give a role.
      if (here.isEmpty || data['company_id'] != null)
        ...gripped(
          context,
          above: (grip) => _Board(
            accounts,
            roles: roles,
            give: give,
            title: isChosen ? null : named(data['company_name']),
            grip: grip,
          ),
          below: (grip) => _Chart(
            key: ValueKey(data['company_id']),
            accounts,
            roles: roles,
            give: give,
            counted: strings('accounts.roles.named', {
              'n': isolated(formatsOf(context).count(meta['named'] as num?)),
              'total': isolated(formatsOf(context).count(accounts.length)),
            }),
            note: inLanguage(strings, meta['note'], meta['note_ar']),
            grip: grip,
          ),
        ),
      // An account of books kept here has no role: it is marked by itself.
      if (here.isNotEmpty)
        RowPanel(
          title: strings('accounts.roles.booksTitle'),
          about: strings('accounts.roles.booksHere'),
          children: [
            for (final book in here)
              FoldRow(
                name: named(book['entity_name']),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: closedAccountRows(
                    context,
                    closed: rowsOf(book['closed_accounts']),
                    accounts: rowsOf(book['accounts']),
                    close: CompanyRepository(widget.auth.api, idOf(book['entity_id'])).closeAccount,
                    done: () => SectionedPage.refresh(context),
                  ),
                ),
              ),
          ],
        ),
    ]);
  }
}

typedef _Give = Future<void> Function(Json account, String? role);

String _roleName(Strings strings, Json role) =>
    inLanguage(strings, role['label'], role['label_ar']) ?? '';

/// What a role means, and whose eyes its entries are for from then on.
String _means(Strings strings, Json role) => [
  ?inLanguage(strings, role['description'], role['description_ar']),
  if (mapOrNull(role['opens_with']) case final opens?)
    strings('accounts.roles.opensWith', {
      'right': inLanguage(strings, opens['name'], opens['name_ar']),
    }),
].join(' ');

/// An account by its number and its part of the chart.
String _placeOf(Strings strings, Json account, [String? role]) => together(strings, [
  if (account['code'] case final code?) isolateFigure('$code'),
  strings('accounts.roles.group.${account['group']}'),
  ?role,
]);

bool _fits(Json role, Json account) => listOf(role['groups']).contains(account['group']);

/// Gives a role from either side: to the account that was pressed, or to one that is chosen for the role that was.
mixin _Gives<W extends StatefulWidget> on State<W>, Acts<W> {
  List<Json> get roles;
  _Give get give;

  String _t(String key, [Json? args]) => Strings.of(context)('accounts.roles.$key', args);

  /// The roles that can sit where Odoo keeps the account, each with what it means. The server refuses any other.
  Future<void> chooseRole(Json account) async {
    final strings = Strings.of(context);
    final now = '${account['role'] ?? ''}';
    final chosen = await chooseOne(
      context,
      title: _t('of', {'account': named(account['name'])}),
      chosen: now,
      choices: [
        ('', _t('none'), null),
        for (final role in roles)
          if (_fits(role, account))
            ('${role['id']}', _roleName(strings, role), _means(strings, role)),
      ],
    );
    if (chosen == null || chosen.$1 == now) return;
    await _save(account, chosen.$1.isEmpty ? null : chosen.$1);
  }

  /// The accounts that can take [role], each with the role it would lose by it.
  Future<void> chooseAccount(Json role, List<Json> accounts) async {
    final strings = Strings.of(context);
    final chosen = await chooseOne(
      context,
      title: _t('giveTo', {'role': _roleName(strings, role)}),
      about: _means(strings, role),
      choices: [
        for (final account in accounts)
          (
            '${account['account_id']}',
            named(account['name']),
            _placeOf(strings, account, switch (roles
                .where((one) => one['id'] == account['role'])
                .firstOrNull) {
              final has? => _roleName(strings, has),
              null => null,
            }),
          ),
      ],
    );
    final account = accounts.where((one) => '${one['account_id']}' == chosen?.$1).firstOrNull;
    if (account != null) await _save(account, '${role['id']}');
  }

  /// One of the several that have [role], and then its role.
  Future<void> chooseHolder(Json role, List<Json> holders) async {
    final strings = Strings.of(context);
    final chosen = await chooseOne(
      context,
      title: _roleName(strings, role),
      about: _means(strings, role),
      choices: [
        for (final account in holders)
          ('${account['account_id']}', named(account['name']), _placeOf(strings, account)),
      ],
    );
    final account = holders.where((one) => '${one['account_id']}' == chosen?.$1).firstOrNull;
    if (account != null && mounted) await chooseRole(account);
  }

  Future<void> _save(Json account, String? role) async {
    final done = await act(() async {
      await give(account, role);
      if (mounted) await SectionedPage.refresh(context);
    });
    if (done && mounted) sayDone(context, _t(role == null ? 'takenBack' : 'saved'));
  }
}

/// Every role there is, two beside each other: which account has it, and which nobody has given yet.
class _Board extends StatefulWidget {
  const _Board(this.accounts, {required this.roles, required this.give, this.title, this.grip});

  final List<Json> accounts;
  final List<Json> roles;
  final _Give give;
  final String? title;
  final Cuts? grip;

  @override
  State<_Board> createState() => _BoardState();
}

class _BoardState extends State<_Board> with Acts, _Gives {
  @override
  List<Json> get roles => widget.roles;
  @override
  _Give get give => widget.give;

  List<Json> _holders(Json role) => [
    for (final account in widget.accounts)
      if (account['role'] == role['id']) account,
  ];

  void Function()? _press(Json role, List<Json> holders) {
    if (busy) return null;
    if (holders.length == 1) return () => chooseRole(holders.single);
    if (holders.isNotEmpty) return () => chooseHolder(role, holders);
    final fitting = widget.accounts.where((account) => _fits(role, account)).toList();

    return fitting.isEmpty ? null : () => chooseAccount(role, fitting);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final across = MediaQuery.textScalerOf(context).scale(1) > 1.3 ? 1 : 2;
    final fields = [
      for (final role in roles)
        if (_holders(role) case final holders)
          _Field(_roleName(strings, role), holders, onTap: _press(role, holders)),
    ];
    final given = roles.where((role) => _holders(role).isNotEmpty).length;

    return Tile(
      title: widget.title,
      rank: Rank.lead,
      grip: widget.grip,
      child: InHue(
        (hues) => hues.sky,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              LeadCount(given, of: _t('given', {'n': formatsOf(context).count(roles.length)})),
              Column(
                spacing: Space.two,
                children: [
                  for (var at = 0; at < fields.length; at += across)
                    IntrinsicHeight(
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        spacing: Space.two,
                        children: [
                          for (var beside = 0; beside < across; beside++)
                            Expanded(
                              child: fields.elementAtOrNull(at + beside) ?? const SizedBox(),
                            ),
                        ],
                      ),
                    ),
                ],
              ),
              if (refusals.isNotEmpty) RefusalNote(refusals),
              if (widget.grip != null) AboveGrip(widget.grip),
            ],
          ),
        ),
      ),
    );
  }
}

/// One role on the board: whole with the number of its account, an outline where none has it.
class _Field extends StatelessWidget {
  const _Field(this.name, this.holders, {required this.onTap});

  final String name;
  final List<Json> holders;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hue = context.hues.sky;
    final isGiven = holders.isNotEmpty;
    final radius = BorderRadius.circular(Corner.small);
    String called(Json account) => isolateFigure('${account['code'] ?? named(account['name'])}');

    return Semantics(
      button: onTap != null,
      label: together(strings, [
        name,
        if (isGiven)
          for (final account in holders) named(account['name'])
        else
          strings('accounts.roles.nobody'),
      ]),
      excludeSemantics: true,
      onTap: onTap,
      child: InkWell(
        onTap: onTap,
        borderRadius: radius,
        child: Container(
          constraints: const BoxConstraints(minHeight: 68),
          padding: const EdgeInsets.all(Space.three),
          decoration: bead(
            context,
            isGiven ? hue.hue : null,
            corner: Corner.small,
            edge: isGiven ? null : context.shades.text3,
            width: 1,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            spacing: Space.one,
            children: [
              Text(
                name,
                style: context.type.labelMedium?.copyWith(
                  color: isGiven ? hue.on : context.shades.text2,
                ),
              ),
              if (isGiven)
                Text(
                  holders.length > 2
                      ? '${called(holders.first)} ${isolateFigure('+${holders.length - 1}')}'
                      : together(strings, holders.map(called).toList()),
                  style: context.type.titleMedium?.copyWith(color: hue.on),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The accounts that could have a role, under the part of the chart they are kept in.
class _Chart extends StatefulWidget {
  const _Chart(
    this.accounts, {
    super.key,
    required this.roles,
    required this.give,
    required this.counted,
    required this.note,
    this.grip,
  });

  final List<Json> accounts;
  final List<Json> roles;
  final _Give give;

  /// How many of them have one, and what comes of it where one has none.
  final String counted;
  final String? note;
  final Cuts? grip;

  @override
  State<_Chart> createState() => _ChartState();
}

class _ChartState extends State<_Chart> {
  /// How many are drawn before somebody asks for more. A chart of accounts runs to hundreds.
  static const _step = 40;

  String _words = '';
  int _most = _step;

  bool _isFound(Json account) => '${account['code'] ?? ''} ${account['name'] ?? ''}'
      .toLowerCase()
      .contains(_words.toLowerCase());

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final found = widget.accounts.where(_isFound).toList();
    final shown = found.take(_most).toList();

    return Tile(
      grip: widget.grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(widget.grip, child: Headline(strings('accounts.roles.chart'))),
            if (widget.accounts.isNotEmpty)
              ScopeLine([
                FindPick(
                  term: _words,
                  says: strings('accounts.roles.chart'),
                  onFind: (words) => setState(() {
                    _words = words.trim();
                    _most = _step;
                  }),
                ),
              ]),
            if (widget.accounts.isNotEmpty) SmallWords([widget.counted]),
            if (found.isEmpty)
              Text(
                strings(
                  widget.accounts.isEmpty ? 'accounts.roles.empty' : 'legal.compliance.noMatch',
                ),
              ),
            for (final group in {for (final account in shown) '${account['group']}'})
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Padding(
                    padding: const EdgeInsets.only(top: Space.two),
                    child: Text(
                      strings('accounts.roles.group.$group'),
                      style: context.type.labelMedium?.copyWith(color: context.shades.text2),
                    ),
                  ),
                  for (final account in shown)
                    if ('${account['group']}' == group)
                      _Account(
                        key: ValueKey(account['account_id']),
                        account,
                        roles: widget.roles,
                        give: widget.give,
                      ),
                ],
              ),
            if (found.length > _most)
              FootButton(strings('app.more'), () => setState(() => _most += _step)),
            if (widget.note case final note?) FootNote(note),
          ],
        ),
      ),
    );
  }
}

/// One account, and its role where it has one. A press on it offers the roles that can sit where Odoo keeps it, and the
/// one chosen is saved at once.
class _Account extends StatefulWidget {
  const _Account(this.account, {super.key, required this.roles, required this.give});

  final Json account;
  final List<Json> roles;
  final _Give give;

  @override
  State<_Account> createState() => _AccountState();
}

class _AccountState extends State<_Account> with Acts, _Gives {
  @override
  List<Json> get roles => widget.roles;
  @override
  _Give get give => widget.give;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final account = widget.account;
    final has = roles.where((role) => role['id'] == account['role']).firstOrNull;

    return EntryRow(
      name: named(account['name']),
      about: has == null ? null : _roleName(strings, has),
      figure: busy
          ? const PressedMark(size: 14)
          : Text(
              isolateFigure('${account['code'] ?? ''}'),
              style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
            ),
      beneath: refusals.isEmpty ? null : RefusalNote(refusals),
      onTap: busy ? null : () => chooseRole(account),
    );
  }
}

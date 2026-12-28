/// Which accounts are the owners', the lenders', next year's income and the warehouse's.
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
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'books_rights.dart' show closedAccountRows;
import 'choosing.dart';
import 'compliance_pieces.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show SearchField;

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
  /// How many are drawn before somebody asks for more. A chart of accounts runs to hundreds.
  static const _step = 40;

  late final _repository = AccountRolesRepository(widget.auth.api);
  late int? _company = widget.companyId;
  String _words = '';
  int _most = _step;

  void _look({int? company, String words = ''}) => setState(() {
    _company = company ?? _company;
    _words = words;
    _most = _step;
  });

  bool _isFound(Json account) => '${account['code'] ?? ''} ${account['name'] ?? ''}'
      .toLowerCase()
      .contains(_words.toLowerCase());

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('accounts.side.roles'))),
    body: SectionedPage(
      child: AsyncSection<Json>(
        key: ValueKey(_company),
        load: () => _repository.roles(_company),
        rows: 8,
        builder: _accounts,
      ),
    ),
  );

  Widget _accounts(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final accounts = rowsOf(data['accounts']);
    final found = accounts.where(_isFound).toList();
    String number(Object? n) => isolated(formatsOf(context).count(n as num?));

    final card = RowsCard(
      title: named(data['company_name']),
      note: strings('accounts.roles.named', {
        'n': number(meta['named']),
        'total': number(accounts.length),
      }),
      head: [
        if (widget.filters.available.length > 1)
          ChoiceMenu<int>(
            label: strings('legal.audit.company'),
            value: idOf(data['company_id']),
            choices: [
              for (final company in widget.filters.available) (company.id, company.displayName),
            ],
            onChanged: (company) => _look(company: company),
          ),
        if (accounts.isNotEmpty)
          SearchField(
            label: strings('app.search'),
            hint: '',
            value: _words,
            onChanged: (words) => _look(words: words),
          ),
      ],
      empty: strings(accounts.isEmpty ? 'accounts.roles.empty' : 'legal.compliance.noMatch'),
      rows: [
        for (final account in found.take(_most))
          _Account(
            key: ValueKey(account['account_id']),
            account,
            roles: rowsOf(meta['roles']),
            give: (role) => _repository.give(idOf(account['account_id']), role),
          ),
      ],
      foot: [
        if (found.length > _most)
          FootButton(strings('app.more'), () => setState(() => _most += _step)),
        ProseText(
          inLanguage(strings, meta['note'], meta['note_ar']) ?? '',
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
    final here = rowsOf(data['books_kept_here']);

    if (here.isEmpty) return card;

    // An account of books kept here has no role: it is marked by itself.
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 16,
      children: [
        if (data['company_id'] != null) card,
        for (final book in here)
          Card(
            child: FoldedPart(
              title: named(book['entity_name']),
              said: strings('accounts.roles.booksHere'),
              rows: true,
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
    );
  }
}

/// One account and its role. A press on it offers the roles that can sit where Odoo keeps it, each
/// with what it means, and the one chosen is saved at once.
class _Account extends StatefulWidget {
  const _Account(this.account, {super.key, required this.roles, required this.give});

  final Json account;

  /// All there are. The server refuses one that cannot sit in the account's part of the chart.
  final List<Json> roles;
  final Future<void> Function(String? role) give;

  @override
  State<_Account> createState() => _AccountState();
}

class _AccountState extends State<_Account> with Acts {
  String _t(String key, [Json? args]) => Strings.of(context)('accounts.roles.$key', args);

  String _labelOf(Json role) =>
      inLanguage(Strings.of(context), role['label'], role['label_ar']) ?? '';

  Future<void> _choose() async {
    final strings = Strings.of(context);
    final now = '${widget.account['role'] ?? ''}';
    final chosen = await chooseOne(
      context,
      title: _t('of', {'account': named(widget.account['name'])}),
      chosen: now,
      choices: [
        ('', _t('none'), null),
        for (final role in widget.roles)
          if (listOf(role['groups']).contains(widget.account['group']))
            (
              '${role['id']}',
              _labelOf(role),
              [
                ?inLanguage(strings, role['description'], role['description_ar']),
                if (mapOrNull(role['opens_with']) case final opens?)
                  _t('opensWith', {'right': inLanguage(strings, opens['name'], opens['name_ar'])}),
              ].join(' '),
            ),
      ],
    );
    if (chosen == null || chosen.$1 == now) return;

    final role = chosen.$1.isEmpty ? null : chosen.$1;
    final done = await act(() async {
      await widget.give(role);
      if (mounted) await SectionedPage.refresh(context);
    });
    if (done && mounted) sayDone(context, _t(role == null ? 'takenBack' : 'saved'));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    final account = widget.account;
    final has = widget.roles.where((role) => role['id'] == account['role']).firstOrNull;

    return RowTile(
      title: named(account['name']),
      lines: [
        together(Strings.of(context), [
          if (account['code'] case final code?) isolateFigure('$code'),
          _t('group.${account['group']}'),
        ]),
      ],
      onTap: busy ? null : _choose,
      children: [
        Row(
          spacing: 10,
          children: [
            Flexible(
              child: Text(
                has == null ? _t('none') : _labelOf(has),
                style: has == null
                    ? theme.bodyMedium?.copyWith(color: PremierColors.of(context).muted)
                    : theme.labelLarge,
              ),
            ),
            if (busy) const PressedMark(size: 14),
          ],
        ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
      ],
    );
  }
}

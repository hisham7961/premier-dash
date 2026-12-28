/// The expense accounts Odoo gives no kind for: how much of what each company spent stands on them, and
/// what two people say they are for.
///
/// Nothing here is worked out on the handset. The share, the amounts and the first day that is open are
/// the server's, and a kind counts from the approval on. The rules are the web's
/// (`AccountKindsPage.vue`).
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../widgets/company_chip.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';
import 'legal/paper_pieces.dart';
import 'planning_decisions.dart';

class AccountKindsScreen extends StatefulWidget {
  const AccountKindsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<AccountKindsScreen> createState() => _AccountKindsScreenState();
}

class _AccountKindsScreenState extends State<AccountKindsScreen> {
  final _view = GlobalKey<AsyncViewState<Json>>();

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  Future<void> _reload() async => _view.currentState?.refresh();

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('accountKinds.title'))),
    body: AsyncView<Json>(
      key: _view,
      load: widget.auth.planning.accountKinds,
      builder: (context, answer, _) => _body(context, answer),
    ),
  );

  Widget _body(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final companies = {for (final one in rowsOf(data['companies'])) idOf(one['id']): one};
    final accounts = rowsOf(data['accounts']);
    final kinds = rowsOf(data['kinds']);
    final parts = [
      for (final company in companies.values)
        for (final part in rowsOf(company['expenses']))
          if (_countOf(part['postings']) > 0) (company, part),
    ];
    bool waits(Json one) => rowsOf(one['said']).any((said) => said['waiting'] != null);
    // What waits for somebody's answer comes first.
    final open = [
      ...accounts.where(waits),
      ...accounts.where((one) => !waits(one) && _countOf(one['unknown']) > 0),
    ];
    final settled = [
      for (final one in accounts)
        if (!open.contains(one)) one,
    ];

    if (accounts.isEmpty && parts.isEmpty) {
      return ListView(
        padding: pageRoom(context),
        children: [
          StateBlock(
            state: LoadState.empty,
            title: strings('accountKinds.none'),
            body: strings('accountKinds.noneBody'),
          ),
        ],
      );
    }

    return ListView(
      padding: pageRoom(context),
      children: [
        ProseText(strings('accountKinds.subtitle'), style: Theme.of(context).textTheme.bodyMedium),
        const SizedBox(height: 14),
        if (parts.isNotEmpty) ...[
          Panel(
            title: strings('accountKinds.amount'),
            rows: [
              for (final (company, part) in parts)
                PanelRow(
                  key: ValueKey('${company['id']}:${part['currency']}'),
                  children: [_part(context, company, part)],
                ),
            ],
          ),
          const SizedBox(height: 14),
        ],
        for (final (titleKey, rows) in [
          ('accountKinds.open', open),
          ('accountKinds.settled', settled),
        ])
          if (rows.isNotEmpty) ...[
            Panel(
              title: strings(titleKey),
              rows: [
                for (final one in rows)
                  PanelRow(
                    key: ValueKey('${one['company_id']}:${one['account_id']}:${one['currency']}'),
                    children: [
                      _account(context, one, companies[idOf(one['company_id'])] ?? const {}, kinds),
                    ],
                  ),
              ],
            ),
            const SizedBox(height: 14),
          ],
        if (inLanguage(
              strings,
              mapOf(mapOf(answer['meta'])['note'])['text'],
              mapOf(mapOf(answer['meta'])['note'])['text_ar'],
            )
            case final note?)
          ProseText(note, style: Theme.of(context).textTheme.bodySmall),
      ],
    );
  }

  static int _countOf(Object? raw) => (raw as num?)?.toInt() ?? 0;

  Widget _money(Object? raw, TextStyle? style) {
    final one = mapOf(raw);

    return MoneyText(
      one['amount'],
      currency: '${one['currency']}',
      decimals: (one['decimals'] as num?)?.toInt(),
      style: style,
    );
  }

  /// How much of one company's expenses is of a kind not known. Two companies are never added together.
  Widget _part(BuildContext context, Json company, Json part) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final share = part['share_percent'];
    final postings = strings.plural('accountKinds.postings', _countOf(part['postings']));
    final without = _countOf(part['without_an_account']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        FigureRow(
          start: Text(isolated('${company['name']}'), style: theme.textTheme.titleSmall),
          end: _money(part['unknown'], theme.textTheme.titleSmall),
        ),
        ProseText(
          share == null
              ? postings
              : strings('accountKinds.share', {'share': isolated('$share%'), 'postings': postings}),
          style: theme.textTheme.bodySmall,
        ),
        if (without > 0)
          ProseText(
            strings.plural('accountKinds.withoutAccount', without),
            style: theme.textTheme.bodySmall,
          ),
      ],
    );
  }

  Widget _account(BuildContext context, Json account, Json company, List<Json> kinds) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final quiet = theme.textTheme.bodySmall;
    final said = rowsOf(account['said']);
    bool stands(Json one) => const ['proposed', 'approved'].contains(mapOf(one['state'])['code']);
    final now = said.where(stands).toList();
    final before = said.where((one) => !stands(one)).toList();
    final postings = _countOf(account['postings']);
    final unknown = _countOf(account['unknown']);
    final mayPropose =
        company['may_propose'] == true &&
        account['source_says'] == null &&
        !said.any((one) => one['waiting'] != null);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        FigureRow(
          start: Text(
            isolated('${account['code']} ${account['name']}'.trim()),
            style: theme.textTheme.titleSmall,
          ),
          end: account['amount'] == null
              ? const SizedBox.shrink()
              : _money(account['amount'], theme.textTheme.titleSmall),
        ),
        Wrap(
          spacing: 8,
          runSpacing: 4,
          children: companyRowChip(widget.filters, (account['company_id'] as num?)?.toInt()),
        ),
        if (postings > 0)
          ProseText(
            strings('accountKinds.posted', {
              'postings': strings.plural('accountKinds.postings', postings),
              'from': _day(context, account['first_on']),
              'to': _day(context, account['last_on']),
            }),
            style: quiet,
          ),
        if (unknown > 0 && unknown < postings)
          FigureRow(
            start: Text(strings('accountKinds.ofWhichUnknown'), style: quiet),
            end: _money(account['unknown_amount'], quiet),
          ),
        if (account['source_says'] != null)
          ProseText(strings('accountKinds.odooSays'), style: quiet),
        for (final one in now) _said(context, account, one),
        if (mayPropose)
          ActRow(
            [
              RecordAct.asking(
                strings('accountKinds.propose'),
                () => _propose(context, account, company, kinds),
              ),
            ],
            done: (_) {
              sayDone(context, strings('accountKinds.sent'));

              return _reload();
            },
          ),
        if (before.isNotEmpty)
          FoldedPart(
            title: strings('accountKinds.before', {
              'n': isolated(formatsOf(context).count(before.length)),
            }),
            inset: 0,
            children: [
              for (final (at, one) in before.indexed) ...[
                if (at > 0) const Divider(height: 20),
                _said(context, account, one),
              ],
            ],
          ),
      ],
    );
  }

  static String _day(BuildContext context, Object? on) => isolated(formatsOf(context).date('$on'));

  /// One thing that was said of the account: the kind, its days, by whom, and what waits for an answer.
  Widget _said(BuildContext context, Json account, Json one) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final quiet = Theme.of(context).textTheme.bodySmall;
    final state = mapOf(one['state']);
    final waiting = mapOrNull(one['waiting']);
    final because = mapOf(one['replaced_because']);
    final planning = widget.auth.planning;
    String? word(Json from) => inLanguage(strings, from['en'], from['ar']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        Wrap(
          spacing: 8,
          runSpacing: 4,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text(
              word(mapOf(one['kind'])) ?? '',
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
            ),
            StatusChip(
              word(state) ?? '',
              tone: switch (state['code']) {
                'proposed' => colors.info,
                'approved' => colors.positive,
                'refused' => colors.negative,
                _ => null,
              },
            ),
          ],
        ),
        for (final line in [
          one['valid_to'] == null
              ? strings('accountKinds.since', {'from': _day(context, one['valid_from'])})
              : strings('accountKinds.days', {
                  'from': _day(context, one['valid_from']),
                  'to': _day(context, one['valid_to']),
                }),
          if (one['decided_by'] != null)
            strings('accountKinds.by.${state['code']}', {
              'who': named(one['decided_by']),
              'asked': named(one['proposed_by']),
              'when': _day(context, one['decided_at']),
            }),
          ?word(because),
          if (state['code'] == 'approved' && one['is_applied'] != true)
            strings('accountKinds.beingApplied'),
          if (one['evidence'] case final what?)
            strings('accountKinds.restsOn', {'what': isolated('$what')}),
        ])
          ProseText(line, style: quiet),
        QuoteText('${one['reason']}'),
        if (waiting != null)
          WaitingRequest(
            waiting,
            send: (how, note) => planning.answerAccountKind(
              idOf(account['company_id']),
              idOf(one['id']),
              how,
              note: note,
              seenDigest: how == 'withdrawn' ? null : '${waiting['payload_digest']}',
            ),
            onChanged: _reload,
          ),
      ],
    );
  }

  Widget _propose(BuildContext context, Json account, Json company, List<Json> kinds) {
    final strings = Strings.of(context);
    final closed = rowsOf(company['closed']).firstOrNull;

    return FormSheet(
      title: strings('accountKinds.propose'),
      action: strings('accountKinds.send'),
      body: isolated('${account['code']} ${account['name']}'.trim()),
      asks: (_) => [
        FormAsk.choice('kind', strings('accountKinds.kind'), [
          // "Not known" takes an approved kind back, so it is offered where one stands.
          for (final kind in kinds.where(
            (one) => one['takes_back'] != true || account['has_a_kind'] == true,
          ))
            (
              '${kind['code']}',
              inLanguage(strings, kind['en'], kind['ar']) ?? '',
              inLanguage(strings, kind['means_en'], kind['means_ar']),
            ),
        ], required: true),
        FormAsk.day(
          'valid_from',
          strings('accountKinds.from'),
          required: true,
          hint: closed == null
              ? strings('accountKinds.firstPosted', {'on': _day(context, account['first_on'])})
              : strings('accountKinds.closedUntil', {'on': _day(context, closed['to'])}),
        ),
        FormAsk.day('valid_to', strings('accountKinds.to'), hint: strings('accountKinds.toHint')),
        FormAsk.words('reason', strings('accountKinds.reason'), required: true, lines: 3),
        FormAsk.words(
          'evidence',
          strings('accountKinds.evidence'),
          hint: strings('accountKinds.evidenceHint'),
          lines: 2,
        ),
      ],
      send: (answers) => widget.auth.planning.proposeAccountKind(idOf(account['company_id']), {
        'account_id': account['account_id'],
        'kind': answers['kind'],
        'valid_from': answers['valid_from'],
        'valid_to': ?answers['valid_to'],
        'reason': typedIn(answers['reason']),
        'evidence': ?typedIn(answers['evidence']),
      }),
    );
  }
}

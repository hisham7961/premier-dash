/// The expense accounts Odoo gives no kind for: how much of what each company spent stands on them, and
/// what two people say they are for.
///
/// Nothing here is worked out on the handset. The share, the amounts and the first day that is open are
/// the server's, and a kind counts from the approval on. The rules are the web's
/// (`AccountKindsPage.vue`).
library;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/metric.dart';
import '../../models/papers.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart';
import '../widgets/figure_text.dart' show figureRun;
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';
import 'legal/paper_pieces.dart' show QuoteText;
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
  Widget build(BuildContext context) => CenterLight(
    HouseCenter.finance,
    child: Scaffold(
      appBar: HeadBar(title: ScreenTitle(Strings.of(context)('accountKinds.title'))),
      body: AsyncView<Json>(
        key: _view,
        load: widget.auth.planning.accountKinds,
        builder: (context, answer, _) => ListView(
          padding: pageRoom(context, hasSides: true),
          children: [_body(context, answer)],
        ),
      ),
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
    final waiting = accounts.where(waits).toList();
    final open = [
      for (final one in accounts)
        if (!waits(one) && _countOf(one['unknown']) > 0) one,
    ];
    final settled = [
      for (final one in accounts)
        if (!waits(one) && !open.contains(one)) one,
    ];

    if (accounts.isEmpty && parts.isEmpty) {
      return Blank(
        title: strings('accountKinds.none'),
        body: strings('accountKinds.noneBody'),
        sign: Signs.checkCircle,
        room: Room.page,
      );
    }

    final note = mapOf(mapOf(answer['meta'])['note']);
    Widget rows(String title, List<Json> of, {bool isOpen = false}) => Tile(
      title: title,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in of)
            _account(
              context,
              one,
              companies[idOf(one['company_id'])] ?? const {},
              kinds,
              isOpen: isOpen && of.length == 1,
            ),
        ],
      ),
    );

    return Sides([
      if (parts.isNotEmpty) _amounts(context, parts),
      // One at a time, and answered where it is read. Those after it stand under it.
      if (waiting.firstOrNull case final first?)
        Tile(
          rank: Rank.signal,
          child: Builder(
            builder: (context) => _waitingAccount(
              context,
              first,
              companies[idOf(first['company_id'])] ?? const {},
              kinds,
            ),
          ),
        ),
      if (waiting.length > 1) rows(strings('accountKinds.alsoWaiting'), waiting.skip(1).toList()),
      if (open.isNotEmpty) Aside(rows(strings('accountKinds.open'), open, isOpen: true)),
      if (settled.isNotEmpty) Aside(rows(strings('accountKinds.settled'), settled)),
      Aside(
        StateLine([
          Caution(
            title: strings('accountKinds.how'),
            body: [
              strings('accountKinds.subtitle'),
              ?inLanguage(strings, note['text'], note['text_ar']),
            ].join('\n'),
            news: News.calm,
          ),
        ]),
      ),
    ]);
  }

  static int _countOf(Object? raw) => (raw as num?)?.toInt() ?? 0;

  /// An amount this answer sends, as every other figure of the app is kept.
  static Metric _amount(Object? raw) {
    final one = mapOf(raw);

    return Metric(
      state: MetricState.ok,
      raw: one['amount'],
      currency: '${one['currency']}',
      decimals: (one['decimals'] as num?)?.toInt(),
    );
  }

  /// How much of the expenses is of a kind not known, company by company. Two are never added together.
  Widget _amounts(BuildContext context, List<(Json, Json)> parts) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              for (final (at, (company, part)) in parts.indexed)
                Column(
                  key: ValueKey('${company['id']}:${part['currency']}'),
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    Text(isolated('${company['name']}'), style: quiet),
                    Figure(
                      _amount(part['unknown']),
                      size: at == 0 ? FigureSize.lead : FigureSize.head,
                      marked: false,
                    ),
                    if (double.tryParse('${part['share_percent']}') case final share?)
                      Bullet(value: share, of: 100, color: context.shades.watch),
                    ProseText(_shareOf(strings, part), style: quiet),
                    if (_countOf(part['without_an_account']) case final without when without > 0)
                      ProseText(
                        strings.plural('accountKinds.withoutAccount', without),
                        style: quiet,
                      ),
                  ],
                ),
            ],
          );
        },
      ),
    );
  }

  static String _shareOf(Strings strings, Json part) {
    final postings = strings.plural('accountKinds.postings', _countOf(part['postings']));

    return part['share_percent'] == null
        ? postings
        : strings('accountKinds.share', {
            'share': isolated('${part['share_percent']}%'),
            'postings': postings,
          });
  }

  static String _nameOf(Json account) => isolated('${account['code']} ${account['name']}'.trim());

  /// Whose it is, where the reader reads several, and on how much it rests.
  String _aboutOf(BuildContext context, Json account) {
    final strings = Strings.of(context);

    return [
      ?companyRowWord(widget.filters, (account['company_id'] as num?)?.toInt()),
      if (_countOf(account['postings']) case final postings when postings > 0)
        strings('accountKinds.posted', {
          'postings': strings.plural('accountKinds.postings', postings),
          'from': _day(context, account['first_on']),
          'to': _day(context, account['last_on']),
        }),
    ].join('  ·  ');
  }

  /// The kind that counts for an account, which a closed row says too. None while nothing was approved, and none where
  /// Odoo says the kind itself.
  static String? _kindOf(BuildContext context, Json account) {
    if (account['source_says'] != null) return null;
    final counts = rowsOf(account['said'])
        .where((one) => mapOf(one['state'])['code'] == 'approved' && one['is_applied'] == true)
        .firstOrNull;
    final kind = mapOf(counts?['kind']);

    return inLanguage(Strings.of(context), kind['en'], kind['ar']);
  }

  /// What of an account is of a kind not known, where that is a part of it: the amount of its row is the whole.
  static String? _unknownOf(BuildContext context, Json account) {
    final unknown = _countOf(account['unknown']);
    if (unknown == 0 || unknown >= _countOf(account['postings'])) return null;
    final part = _amount(account['unknown_amount']);
    final amount = part.decimal;
    if (amount == null) return null;

    return '${Strings.of(context)('accountKinds.ofWhichUnknown')} '
        '${figureRun(const MoneyFormat().format(amount, decimals: part.displayDecimals), currency: part.currency)}';
  }

  /// The account somebody is asked about: what it is, how much stands on it, what is said of it, and the answer.
  Widget _waitingAccount(BuildContext context, Json account, Json company, List<Json> kinds) =>
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ProseText(_nameOf(account), style: context.type.titleMedium),
          if (account['amount'] != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Figure(_amount(account['amount']), size: FigureSize.head, marked: false),
            ),
          ProseText(_aboutOf(context, account), style: context.type.bodySmall),
          _within(context, account, company, kinds),
        ],
      );

  Widget _account(
    BuildContext context,
    Json account,
    Json company,
    List<Json> kinds, {
    required bool isOpen,
  }) => FoldRow(
    key: ValueKey('${account['company_id']}:${account['account_id']}:${account['currency']}'),
    name: _nameOf(account),
    about: [
      ?_kindOf(context, account),
      ?_unknownOf(context, account),
      _aboutOf(context, account),
    ].join('  ·  '),
    figure: account['amount'] == null
        ? null
        : Figure(_amount(account['amount']), marked: false, style: EntryRow.figureStyle(context)),
    isOpen: isOpen,
    within: (context) => _within(context, account, company, kinds),
  );

  /// What is said of an account, and what may be done about it.
  Widget _within(BuildContext context, Json account, Json company, List<Json> kinds) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall;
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
      spacing: Space.two,
      children: [
        if (unknown > 0 && unknown < postings)
          FigureRow(
            start: Text(strings('accountKinds.ofWhichUnknown'), style: quiet),
            end: Figure(_amount(account['unknown_amount']), marked: false, style: quiet),
          ),
        if (account['source_says'] != null)
          ProseText(strings('accountKinds.odooSays'), style: quiet),
        for (final one in now) _said(context, account, one),
        if (mayPropose)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(
              strings('accountKinds.propose'),
              sign: Signs.pencil,
              onPressed: () => _ask(context, account, company, kinds),
            ),
          ),
        if (before.isNotEmpty)
          FoldRow(
            name: strings('accountKinds.before', {
              'n': isolated(formatsOf(context).count(before.length)),
            }),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [for (final one in before) _said(context, account, one)],
            ),
          ),
      ],
    );
  }

  Future<void> _ask(BuildContext context, Json account, Json company, List<Json> kinds) async {
    final sent = await showSheet(context, _propose(context, account, company, kinds));
    if (sent == null || !mounted) return;
    toast(this.context, Strings.of(this.context)('accountKinds.sent'));
    await _reload();
  }

  static String _day(BuildContext context, Object? on) => isolated(formatsOf(context).date('$on'));

  /// One thing that was said of the account: the kind, its days, by whom, and what waits for an answer.
  Widget _said(BuildContext context, Json account, Json one) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall;
    final state = mapOf(one['state']);
    final waiting = mapOrNull(one['waiting']);
    final because = mapOf(one['replaced_because']);
    final planning = widget.auth.planning;
    String? word(Json from) => inLanguage(strings, from['en'], from['ar']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        ProseText(word(mapOf(one['kind'])) ?? '', style: context.type.titleSmall),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: NewsMark(
            word(state) ?? '',
            news: switch (state['code']) {
              'approved' => News.good,
              'refused' => News.critical,
              _ => News.calm,
            },
          ),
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

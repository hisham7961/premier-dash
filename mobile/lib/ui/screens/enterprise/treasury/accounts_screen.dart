/// The accounts of a company at its banks.
///
/// The question the screen answers in its first view: **how much can be used at each bank, how much of it
/// is held back and why, and which booked movements nobody has explained**. Each account is one panel —
/// its name, the figure that can be used leading, the rest of the balance as a statement in that account's
/// own currency — and under them the register of movements that wait for a word.
///
/// What the page may do, and what it never does (nothing is moved, nothing at the bank or in Odoo changes),
/// is the one sentence folded into the line at the head: it holds for the whole page, so it is said once
/// and read on a press instead of standing over the figures as a paragraph.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/accounts_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../stretches.dart';
import '../ties/money_parts.dart' show amountSaid, titleIn;
import 'account_acts.dart';

class AccountsScreen extends StatefulWidget {
  const AccountsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `account`, `state` and `movement`, as a link named them.
  final Map<String, String> start;

  @override
  State<AccountsScreen> createState() => _AccountsScreenState();
}

class _AccountsScreenState extends State<AccountsScreen> with ToldOfOne {
  /// The movements as they stand unnarrowed: the first of them is asked beside the accounts.
  List<Json> _rows = const [];

  /// The one movement a link leads to, until the reader wants the others.
  late String? _only = widget.start['movement'];
  bool _wordsAreClosed = false;

  @override
  void letGo() {
    _rows = const [];
    _wordsAreClosed = false;
  }

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.accounts',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      nowOf(subject.desk);
      final strings = Strings.of(context);
      final desk = AccountsRepository(subject.desk);
      final acts = AccountActs(strings, desk, day: (day) => formatsOf(context).date(day));

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 6,
          panel: true,
          load: desk.accounts,
          builder: (context, told) => _told(context, told, desk, acts, subject.desk),
        ),
      ];
    },
  );

  Widget _told(
    BuildContext context,
    Json told,
    AccountsRepository desk,
    AccountActs acts,
    Object whose,
  ) {
    final strings = Strings.of(context);
    final accounts = rowsOf(told['accounts']);
    final may = mapOf(told['may'])['decide'] == true;
    String t(String key, [Map<String, Object?>? args]) => accountSay(strings, key, args);
    if (accounts.isEmpty) {
      final files = enterpriseLink(
        context,
        '/enterprise/integrations/files',
        auth: widget.auth,
        filters: widget.filters,
      );

      return LeadWords(
        t('none'),
        name: t('free'),
        act: files == null ? null : Act(t('bring'), kind: ActKind.main, onPressed: files),
      );
    }
    final first = _only == null ? _rows.firstOrNull : null;

    final marks = [for (final account in accounts) ...rowsOf(account['restrictions'])];
    bool isEnded(Json mark) => mark['state'] == 'ended';
    final standing = marks.where((one) => !isEnded(one));
    final ended = marks.where(isEnded);

    return Sides.led([
      if (first == null)
        AccountsFree(accounts)
      else if (Gripping.isFor(context))
        Gripping(
          above: (grip) => AccountsFree(accounts, grip: grip),
          below: (grip) => _first(context, first, told, may ? acts : null, grip),
        )
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [AccountsFree(accounts), _first(context, first, told, may ? acts : null, null)],
        ),
      if (marks.isNotEmpty)
        RowPanel(
          title: t('restrictions'),
          children: [
            for (final one in standing) _Restriction(one, acts: may ? acts : null),
            if (ended.isNotEmpty)
              FoldRow(
                name: strings.plural('enterprise.treasury.earlier', ended.length),
                within: (_) => Column(children: [for (final one in ended) _Restriction(one)]),
              ),
          ],
        ),
      // What each account is in the books, and what may be done with it, under its row.
      RowPanel(
        title: t('inTheBooks'),
        children: [
          for (final account in accounts) AccountCard(account, told: told, acts: may ? acts : null),
        ],
      ),
      CenterList(
        key: ValueKey('movements $_only'),
        title: t('movements'),
        counted: (context, total) =>
            Strings.of(context).plural('enterprise.treasury.counted', total),
        start: _only == null ? const {} : widget.start,
        isNarrowed: _only != null,
        filters: [
          FormAsk.choice('account', t('account'), [
            for (final one in accounts) ('${one['id']}', '${one['name']}', null),
          ]),
          FormAsk.choice('state', t('show'), [('said', t('said'), null)]),
        ],
        ask: (narrowed, page) async {
          final answer = await desk.movements({...narrowed, 'movement': ?_only}, page);
          final closed = mapOf(answer['meta'])['words_are_closed'] == true;
          if (isStillOf(whose)) {
            setState(() {
              _wordsAreClosed = closed;
              if (narrowed.isEmpty && page == 1 && _only == null) _rows = rowsOf(answer['data']);
            });
          }

          return answer;
        },
        none: (narrowed, {required isNarrowed}) => t(switch (narrowed) {
          _ when _only != null => 'oneIsSettled',
          {'account': _} => 'noneFits',
          {'state': 'said'} => 'nothingSaid',
          _ => 'allExplained',
        }),
        // The sentences that hold for every row stand over the rows, folded. The press back to all the
        // movements stands with the sentence that says only one of them is here, where a reader who
        // arrived by a link will look for it.
        notes: (_) => [
          // What this page may do and what it never does — no money is moved, nothing at the bank or
          // in Odoo changes — holds for the acts of this register, so it is said where they are, once,
          // and not as a paragraph over the figures a reader came for.
          t('subtitle'),
          t('movementsSay'),
          if (_wordsAreClosed) t('wordsClosed'),
          if (_only != null) t('oneOnly'),
        ],
        act: _only == null
            ? null
            : WordLink(t('showAll'), onPressed: () => setState(() => _only = null)),
        // The first of them stands under the accounts, with its answer.
        row: (movement) => first != null && movement['id'] == first['id']
            ? const SizedBox.shrink()
            : _movement(context, movement, told, may ? acts : null, isOpen: _only != null),
      ),
    ]);
  }

  /// What is known of a movement beside its amount and what it was said to be.
  static List<String> _known(BuildContext context, Json movement) {
    final strings = Strings.of(context);
    String at(String key, Object? account, Object? day) => accountSay(strings, key, {
      'account': isolated('$account'),
      'day': isolated(formatsOf(context).dayInList('$day').replaceAll(' ', '\u00A0')),
    });

    return [
      // What kind of movement the bank says it is. What nobody explained says so once, over all of them.
      if (movement['is_a'] == null && !'${mapOf(movement['kind'])['key']}'.endsWith('unknown'))
        '${titleIn(strings, movement['kind'])}${strings.isArabic ? '، ' : ', '}${at('at', mapOf(movement['account'])['name'], movement['day'])}'
      else
        at('at', mapOf(movement['account'])['name'], movement['day']),
      if (movement['is_a'] != null && movement['words'] != null) isolated('${movement['words']}'),
      if (movement['said'] != null) isolated('${movement['said']}'),
      for (final side in rowsOf(movement['other_sides']))
        at(movement['is_a'] != null ? 'itsOtherSide' : 'otherSide', side['account'], side['day']),
    ];
  }

  /// What it was said to be, or the words the bank wrote on it.
  static String _named(Strings strings, Json movement) => movement['is_a'] != null
      ? titleIn(strings, movement['is_a'])
      : movement['words'] != null
      ? isolated('${movement['words']}')
      : accountSay(strings, 'open');

  /// The first movement nobody explained, asked of whoever may say what it was.
  Widget _first(BuildContext context, Json movement, Json told, AccountActs? acts, Cuts? grip) =>
      Tile(
        rank: acts == null ? Rank.usual : Rank.signal,
        grip: grip,
        child: Builder(
          builder: (context) {
            final strings = Strings.of(context);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                BesideGrip(
                  grip,
                  child: Text(accountSay(strings, 'movements'), style: context.type.titleSmall),
                ),
                Figure(Metric.from(movement['amount']), size: FigureSize.high, signed: true),
                Text(_named(strings, movement), style: context.type.titleMedium),
                Text(_known(context, movement).join('\n'), style: context.type.bodySmall),
                if (acts != null)
                  ActBar(
                    first: acts.say(movement, told),
                    others: [if (movement['is_a'] != null) acts.takeBack(movement)],
                  ),
              ],
            );
          },
        ),
      );

  /// One booked movement by the words the bank wrote on it, or by what it was said to be. Pressed, it is answered.
  static Widget _movement(
    BuildContext context,
    Json movement,
    Json told,
    AccountActs? acts, {
    bool isOpen = false,
  }) {
    final amount = Metric.from(movement['amount']);
    final about = _known(context, movement).join('\n');
    final name = _named(Strings.of(context), movement);
    final figure = Figure(amount, signed: true, tone: moneyTone(context, amount));
    // The register lets its rows run from edge to edge.
    Widget inRoom(Widget row) => Padding(
      padding: const EdgeInsets.symmetric(horizontal: Space.four),
      child: row,
    );
    if (acts == null) return inRoom(EntryRow(name: name, about: about, figure: figure));

    final row = FoldRow(
      name: name,
      about: about,
      figure: figure,
      isOpen: isOpen,
      within: (_) => ActBar(
        firm: false,
        first: acts.say(movement, told),
        others: [if (movement['is_a'] != null) acts.takeBack(movement)],
      ),
    );

    return inRoom(row);
  }
}

/// Money that came and money that went, in the two colours the system keeps for them. Nothing on these
/// screens takes a colour from its sign alone.
Color? moneyTone(BuildContext context, Metric amount) => switch (amount.decimal) {
  null => null,
  final value when value.isZero => null,
  final value => value.negative ? context.shades.outflow : context.shades.inflow,
};

double _sized(Object? amount) => double.tryParse('${mapOf(amount)['value']}')?.abs() ?? 0;

/// What can be used today, account by account, each over what the bank booked: whole is free, hatched is held back, coral
/// is below nought. Accounts of several currencies stand under one another and are never added.
class AccountsFree extends StatelessWidget {
  const AccountsFree(this.accounts, {super.key, this.grip});

  final List<Json> accounts;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: accountSay(strings, 'free'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            for (final (at, account) in accounts.indexed)
              if (at == accounts.length - 1 && grip != null)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    _account(context, account, isFirst: at == 0, isFootApart: true),
                    AboveGrip(grip, child: _foot(context, account)),
                  ],
                )
              else
                _account(context, account, isFirst: at == 0),
          ],
        ),
      ),
    );
  }

  Widget _account(
    BuildContext context,
    Json account, {
    required bool isFirst,
    bool isFootApart = false,
  }) => MergeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        NameText('${account['name']}', style: context.type.titleSmall),
        for (final held in rowsOf(account['holds'])) ...[
          Figure(Metric.from(held['free']), size: isFirst ? FigureSize.lead : FigureSize.high),
          const SizedBox(height: Space.one),
          _length(held),
          const SizedBox(height: Space.one),
        ],
        if (!isFootApart) _foot(context, account),
      ],
    ),
  );

  Widget _length(Json held) {
    final (free, back, below) = (
      _sized(held['free']),
      _sized(held['restricted']),
      _sized(held['missing']),
    );
    final all = below > 0 ? below : free + back;
    if (all == 0) return const SizedBox.shrink();

    return Stretches([
      if (below > 0)
        (from: 0, to: 1, look: StretchLook.hatched, hue: (hues) => hues.coral)
      else ...[
        if (free > 0)
          (
            from: 0,
            to: free / all,
            // Where nobody said what of it is held back, what is free is an estimate.
            look: mapOf(held['free'])['state'] == 'estimated'
                ? StretchLook.hatched
                : StretchLook.whole,
            hue: (hues) => hues.azure,
          ),
        if (back > 0)
          (from: free / all, to: 1, look: StretchLook.hatched, hue: (hues) => hues.amber),
      ],
    ]);
  }

  static String _day(BuildContext context, Json held) =>
      '${accountSay(Strings.of(context), 'day')} ${isolated(formatsOf(context).dayInList('${held['day']}'))}';

  /// What it is reckoned from, and what is to be known of the account.
  Widget _foot(BuildContext context, Json account) {
    final strings = Strings.of(context);
    String t(String key) => accountSay(strings, key);
    final holds = rowsOf(account['holds']);

    return Text(
      [
        if (holds.isEmpty) t('neverTold'),
        for (final held in holds) ...[
          // The same amount as stands over it is not written twice.
          if (amountSaid(strings, held['booked']) == amountSaid(strings, held['free']))
            together(strings, [t('booked'), if (held['day'] != null) amidLine(_day(context, held))])
          else
            '${t('booked')}: ${amountSaid(strings, held['booked'])}',
          if (_sized(held['restricted']) > 0)
            '${t('restricted')}: ${amountSaid(strings, held['restricted'])}',
          // A bank that does not tell what is held back: nobody knows here how much of it is free.
          if (Metric.from(held['restricted']) case final kept
              when held['restricted'] != null && !kept.isAvailable)
            '${t('restricted')}: ${amidLine(strings('metric.unavailable'))}',
          if (_sized(held['missing']) > 0)
            '${t('missing')}: ${amountSaid(strings, held['missing'])}',
          if (held['day'] == null)
            t('neverTold')
          else if (amountSaid(strings, held['booked']) != amountSaid(strings, held['free']))
            _day(context, held),
        ],
        if (account['left_out'] != null) titleIn(strings, account['left_out']),
      ].join('\n'),
      style: context.type.bodySmall,
    );
  }
}

/// One account in the books: its journal and what stands there. Pressed, it says what the two sums are to each other, and
/// what may be done with the account.
class AccountCard extends StatelessWidget {
  const AccountCard(this.account, {super.key, required this.told, this.acts});

  final Json account;
  final Json told;

  /// Null for a reader who only reads.
  final AccountActs? acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => accountSay(strings, key, args);
    final journal = mapOrNull(account['journal']);
    final hasJournals = rowsOf(told['journals']).isNotEmpty;
    final books = isolated('${journal?['name'] ?? journal?['key']}');
    final about = journal != null
        ? books
        : hasJournals
        ? t('noJournal')
        : null;
    final figure = journal?['in_the_books'] == null
        ? null
        : Figure(Metric.from(journal!['in_the_books']));
    if (journal == null && acts == null) {
      return EntryRow(name: '${account['name']}', about: about, figure: figure);
    }

    return FoldRow(
      name: '${account['name']}',
      about: about,
      figure: figure,
      within: (_) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (journal != null) ProseText(t('isJournal', {'name': books})),
          if (acts case final acts?)
            ActBar(
              firm: false,
              first: acts.restrict(account, told),
              others: [if (hasJournals) acts.connect(account, told)],
            ),
        ],
      ),
    );
  }
}

/// One amount that may not be used: what for and until when; who wrote it down, on what paper and the end of it under it.
class _Restriction extends StatelessWidget {
  const _Restriction(this.mark, {this.acts});

  final Json mark;
  final AccountActs? acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => accountSay(strings, key, args);
    String day(Object? of) => isolated(formatsOf(context).date('$of').replaceAll(' ', '\u00A0'));
    final isEnded = mark['state'] == 'ended';
    final by = isolated('${mark['by'] ?? t('somebody')}');

    return FoldRow(
      name: titleIn(strings, mark['reason']),
      about: [
        isolated('${mark['about']}'),
        if (isEnded)
          t('ended', {
            'day': day(mark['ended_at']),
            'name': isolated('${mark['ended_by'] ?? t('somebody')}'),
            'why': isolated('${mark['ended_why']}'),
          })
        else
          mark['until_day'] == null ? t('noEnd') : t('until', {'day': day(mark['until_day'])}),
      ].join('\n'),
      state: isEnded ? NewsMark(t('isEnded'), isQuiet: true) : null,
      figure: Figure(Metric.from(mark['amount'])),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ProseText(
            [
              together(strings, [
                t('since', {'day': day(mark['from_day'])}),
                if (isEnded)
                  mark['until_day'] == null
                      ? t('noEnd')
                      : t('until', {'day': day(mark['until_day'])}),
              ]),
              if (mark['paper'] != null) t('paper', {'paper': isolated('${mark['paper']}')}),
              if (mark['is_left_out'] == true) t('leftOut'),
              t('recordedBy', {'name': by}),
            ].join('\n'),
          ),
          if (acts != null && !isEnded) ActBar(firm: false, others: [acts!.release(mark)]),
        ],
      ),
    );
  }
}

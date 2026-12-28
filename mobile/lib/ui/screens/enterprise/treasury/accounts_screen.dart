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
import '../../../../theme/app_theme.dart';
import '../../../kit/act.dart' show WordLink;
import '../../../kit/figure.dart' show Figure, FigureSize;
import '../../../kit/mark.dart';
import '../../../kit/page/record.dart' show Pairs, SubjectHead;
import '../../../kit/page/statement.dart';
import '../../../kit/rows.dart' show EntryRow;
import '../../../kit/tile.dart' show Tile;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_page.dart';
import '../ties/money_parts.dart' show titleIn;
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

class _AccountsScreenState extends State<AccountsScreen> {
  /// The one movement a link leads to, until the reader wants the others.
  late String? _only = widget.start['movement'];
  bool _wordsAreClosed = false;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.accounts',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final desk = AccountsRepository(subject.desk);
      final acts = AccountActs(strings, desk, day: (day) => formatsOf(context).date(day));

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 6,
          load: desk.accounts,
          builder: (context, told) => _told(context, told, desk, acts),
        ),
      ];
    },
  );

  Widget _told(BuildContext context, Json told, AccountsRepository desk, AccountActs acts) {
    final strings = Strings.of(context);
    final accounts = rowsOf(told['accounts']);
    final may = mapOf(told['may'])['decide'] == true;
    String t(String key, [Map<String, Object?>? args]) => accountSay(strings, key, args);
    if (accounts.isEmpty) return ProseText(t('none'));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final account in accounts) AccountCard(account, told: told, acts: may ? acts : null),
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
            if (mounted && closed != _wordsAreClosed) setState(() => _wordsAreClosed = closed);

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
          row: (movement) => _movement(context, movement, told, may ? acts : null),
        ),
      ],
    );
  }

  /// One booked movement: what it was, or that nobody has said; where and when; and the amount at the end
  /// in the colour the system keeps for money in and money out.
  static Widget _movement(BuildContext context, Json movement, Json told, AccountActs? acts) {
    final strings = Strings.of(context);
    final amount = Metric.from(movement['amount']);
    final isSaid = movement['is_a'] != null;
    String at(String key, Object? account, Object? day) => accountSay(strings, key, {
      'account': isolated('$account'),
      'day': isolated(formatsOf(context).date('$day')),
    });

    final under = [
      at('at', mapOf(movement['account'])['name'], movement['day']),
      if (movement['words'] != null) isolated('${movement['words']}'),
      if (movement['said'] != null) isolated('${movement['said']}'),
      for (final side in rowsOf(movement['other_sides']))
        at(isSaid ? 'itsOtherSide' : 'otherSide', side['account'], side['day']),
    ];

    return EntryRow(
      name: isSaid ? titleIn(strings, movement['is_a']) : accountSay(strings, 'open'),
      about: under.join(' · '),
      figure: Figure(amount, signed: true, tone: moneyTone(context, amount)),
      beneath: acts == null
          ? null
          : ActBar(
              firm: false,
              first: acts.say(movement, told),
              others: [if (isSaid) acts.takeBack(movement)],
            ),
    );
  }
}

/// Money that came and money that went, in the two colours the system keeps for them. Nothing on these
/// screens takes a colour from its sign alone.
Color? moneyTone(BuildContext context, Metric amount) => switch (amount.decimal) {
  null => null,
  final value when value.isZero => null,
  final value => value.negative ? context.shades.outflow : context.shades.inflow,
};

/// One account as a panel: what can be used leading, the rest of the balance as a statement in that
/// account's currency, the facts of the account as pairs, and what is held back as rows.
///
/// It was a card of label-and-value rows, five per currency, with the figure a reader opens the screen
/// for — what is free to use — third in the list and in the size of all the others.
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
    final holds = rowsOf(account['holds']);
    final journal = mapOrNull(account['journal']);
    final hasJournals = rowsOf(told['journals']).isNotEmpty;
    final marks = rowsOf(account['restrictions']);
    final standing = [
      for (final one in marks)
        if (one['state'] != 'ended') one,
    ];
    final ended = [
      for (final one in marks)
        if (one['state'] == 'ended') one,
    ];
    final first = holds.firstOrNull;

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // The subject of the panel and the figure a reader came for, in one view.
          SubjectHead(
            '${account['name']}',
            about: account['left_out'] == null ? null : titleIn(strings, account['left_out']),
            states: [if (holds.isEmpty) NewsMark(t('neverTold'), news: News.watch)],
            figure: first == null
                ? null
                : Figure(Metric.from(first['free']), size: FigureSize.head),
            reading: first == null ? null : '${t('free')}, ${isolated('${first['currency']}')}',
          ),
          // Each currency the account holds as its own statement: what is booked, what is held back, what
          // is below nought, and what that leaves free, with the currency said once and the points under
          // one another.
          for (final held in holds)
            Statement(
              currency: '${held['currency']}',
              about: held['day'] == null
                  ? t('neverTold')
                  : '${t('day')} ${isolated(formatsOf(context).date('${held['day']}'))}',
              lines: [
                StatementLine(t('booked'), figures: [Metric.from(held['booked'])]),
                StatementLine(t('restricted'), figures: [Metric.from(held['restricted'])]),
                if (Metric.from(held['missing']).decimal?.isZero == false)
                  StatementLine(t('missing'), figures: [Metric.from(held['missing'])]),
                StatementLine(
                  t('free'),
                  figures: [Metric.from(held['free'])],
                  kind: LineKind.total,
                ),
              ],
            ),
          // Which journal of the books it is, and what the books hold there: facts about the account.
          if (journal != null)
            Pairs([
              (t('inTheBooks'), '${journal['name'] ?? journal['key']}'),
              if (journal['in_the_books'] != null)
                (t('booked'), Figure(Metric.from(journal['in_the_books']))),
            ])
          else if (hasJournals)
            Pairs([(t('inTheBooks'), t('noJournal'))]),
          if (journal != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(6, Space.two, 6, 0),
              child: ProseText(
                t('isJournal', {'name': isolated('${journal['name'] ?? journal['key']}')}),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ),
          if (standing.isNotEmpty) ...[
            Padding(
              padding: const EdgeInsets.fromLTRB(6, Space.three, 6, 0),
              child: Text(t('restrictions'), style: context.type.titleSmall),
            ),
            for (final one in standing) _mark(context, one),
          ],
          if (ended.isNotEmpty)
            Folded(
              title: strings.plural('enterprise.treasury.earlier', ended.length),
              bare: true,
              children: [for (final one in ended) _mark(context, one)],
            ),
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

  /// One amount that may not be used: what for, how much, since when, who wrote it down.
  Widget _mark(BuildContext context, Json mark) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => accountSay(strings, key, args);
    String day(Object? of) => isolated(formatsOf(context).date('$of'));
    final isEnded = mark['state'] == 'ended';

    final under = [
      isolated('${mark['about']}'),
      together(strings, [
        t('since', {'day': day(mark['from_day'])}),
        mark['until_day'] == null ? t('noEnd') : t('until', {'day': day(mark['until_day'])}),
      ]),
      if (mark['paper'] != null) t('paper', {'paper': isolated('${mark['paper']}')}),
      if (mark['is_left_out'] == true) t('leftOut'),
      t('recordedBy', {'name': isolated('${mark['by'] ?? t('somebody')}')}),
      if (isEnded)
        t('ended', {
          'day': day(mark['ended_at']),
          'name': isolated('${mark['ended_by'] ?? t('somebody')}'),
          'why': isolated('${mark['ended_why']}'),
        }),
    ];

    return EntryRow(
      name: titleIn(strings, mark['reason']),
      about: under.join(' · '),
      // One that still holds money back is the usual case here and says nothing; one that has ended is a
      // fact of the past and is marked as such, quietly.
      state: isEnded ? NewsMark(t('isEnded'), isQuiet: true) : null,
      figure: Figure(Metric.from(mark['amount'])),
      beneath: acts != null && !isEnded ? ActBar(firm: false, others: [acts!.release(mark)]) : null,
    );
  }
}

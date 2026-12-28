/// The accounts of a company at its banks: what a person restricted, which journal each is, and what nobody
/// explained yet.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/accounts_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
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
        ProseText(accountSay(strings, 'subtitle')),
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
          start: _only == null ? const {} : widget.start,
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
          notes: (_) => [t('movementsSay'), if (_wordsAreClosed) t('wordsClosed')],
          row: (movement) => _movement(context, movement, told, may ? acts : null),
        ),
        if (_only != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: TextButton(
              onPressed: () => setState(() => _only = null),
              child: Text(t('showAll')),
            ),
          ),
      ],
    );
  }

  static Widget _movement(BuildContext context, Json movement, Json told, AccountActs? acts) {
    final strings = Strings.of(context);
    String at(String key, Object? account, Object? day) => accountSay(strings, key, {
      'account': isolated('$account'),
      'day': isolated(formatsOf(context).date('$day')),
    });

    return RowTile(
      title: titleIn(strings, movement['is_a'] ?? movement['kind']),
      figure: MetricText(Metric.from(movement['amount']), signed: true),
      lines: [
        at('at', mapOf(movement['account'])['name'], movement['day']),
        if (movement['words'] != null) isolated('${movement['words']}'),
        if (movement['said'] != null) isolated('${movement['said']}'),
        for (final side in rowsOf(movement['other_sides']))
          at(movement['is_a'] == null ? 'otherSide' : 'itsOtherSide', side['account'], side['day']),
      ],
      children: [
        if (acts != null)
          ActBar(
            firm: false,
            first: acts.say(movement, told),
            others: [if (movement['is_a'] != null) acts.takeBack(movement)],
          ),
      ],
    );
  }
}

/// One account: what it holds in each currency on which day, what is restricted there and why, and its journal.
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
    final ended = [
      for (final one in marks)
        if (one['state'] == 'ended') one,
    ];

    return RowsCard(
      title: '${account['name']}',
      head: [
        if (account['left_out'] != null) ProseText(titleIn(strings, account['left_out'])),
        if (holds.isEmpty) ProseText(t('neverTold')),
        for (final held in holds) ...[
          FactRow(
            '${t('free')}, ${isolated('${held['currency']}')}',
            child: MetricText(Metric.from(held['free']), strong: true),
          ),
          FactRow(t('booked'), child: MetricText(Metric.from(held['booked']))),
          FactRow(t('restricted'), child: MetricText(Metric.from(held['restricted']))),
          if (Metric.from(held['missing']).decimal?.isZero == false)
            FactRow(t('missing'), child: MetricText(Metric.from(held['missing']))),
          FactRow(
            t('day'),
            value: held['day'] == null ? t('neverTold') : formatsOf(context).date('${held['day']}'),
          ),
        ],
        if (journal != null) ...[
          ProseText(t('isJournal', {'name': isolated('${journal['name'] ?? journal['key']}')})),
          if (journal['in_the_books'] != null)
            FactRow(t('inTheBooks'), child: MetricText(Metric.from(journal['in_the_books']))),
        ] else if (hasJournals)
          ProseText(t('noJournal')),
      ],
      rows: [
        for (final one in marks)
          if (one['state'] != 'ended') _mark(context, one),
      ],
      foot: [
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
    );
  }

  Widget _mark(BuildContext context, Json mark) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => accountSay(strings, key, args);
    String day(Object? of) => isolated(formatsOf(context).date('$of'));
    final isEnded = mark['state'] == 'ended';

    return RowTile(
      title: titleIn(strings, mark['reason']),
      figure: MetricText(Metric.from(mark['amount'])),
      lines: [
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
      ],
      children: [
        if (acts != null && !isEnded) ActBar(firm: false, others: [acts!.release(mark)]),
      ],
    );
  }
}

/// One of the three registers kept beside the books: tax credits, provisions, or the taxable result
/// of each period with the losses carried from one to the next.
///
/// An entry counts once a second person has approved it, and until it is replaced or taken off. The
/// three read alike, so one page draws them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show amountText, figureOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tax_ledger.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'tax_credit_pieces.dart';
import 'tax_held_back.dart';
import 'tax_pieces.dart';
import 'tax_register_acts.dart';

class TaxRegisterScreen extends StatelessWidget {
  const TaxRegisterScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.register,
  });

  final AuthController auth;
  final FiltersController filters;
  final TaxRegister register;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxLedger,
    page: 'legal.taxLedger.register',
    title: Strings.of(context)('legal.taxLedger.tabs.${register.name}'),
    auth: auth,
    filters: filters,
    entity: true,
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return [
        AsyncSection<Json>(
          rows: 5,
          panel: true,
          load: () => desk.api.register(register),
          builder: (context, answer) => _Register(desk, register, answer),
        ),
      ];
    },
  );
}

/// The way to the register of credits, for a reader it is open to.
VoidCallback? registerOfCredits(
  BuildContext context,
  AuthController auth,
  FiltersController filters,
) => auth.opens(LegalModule.taxLedger)
    ? () => openAndReturn(
        context,
        TaxRegisterScreen(auth: auth, filters: filters, register: TaxRegister.credits),
      )
    : null;

String _whatAndWhere(Strings strings, Json row) => together(strings, [
  strings('legal.otherTax.tax.${row['tax_type']}'),
  nameOf(strings, row['jurisdiction']),
]);

/// The entry this reader can take a step further, and where there is none the first that waits.
RegisterEntry? _whichLeads(List<RegisterEntry> waiting, TaxDesk desk) =>
    waiting.where((one) => _isMyStep(one, desk)).firstOrNull ?? waiting.firstOrNull;

/// Asking for the approval is for whoever records, carrying out what was approved for whoever decides.
bool _isMyStep(RegisterEntry entry, TaxDesk desk) =>
    !desk.rests &&
    switch (entry.approval) {
      null => desk.mayRecord,
      {'status': 'pending'} => false,
      _ => desk.mayDecide,
    };

/// The days an entry is about: a whole year by its number, anything else from the first to the last.
String _daysOf(BuildContext context, Json row) {
  final days = mapOf(row['period']);
  final (from, to) = ('${days['from']}', '${days['to']}');

  return isolated(
    from.length > 4 && from.endsWith('-01-01') && to == '${from.substring(0, 4)}-12-31'
        ? from.substring(0, 4)
        : formatsOf(context).range(from, to) ?? '',
  );
}

class _Register extends StatelessWidget {
  const _Register(this.desk, this.register, this.answer);

  final TaxDesk desk;
  final TaxRegister register;
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (data, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
    final entries = RegisterEntry.all(data[register.name]);
    final acts = EntryActs(
      context,
      desk,
      register,
      taxTypes: [for (final one in meta['tax_types'] as List? ?? const []) '$one'],
      abroad: (
        on: [for (final one in listOf(meta['taxed_on'])) '$one'],
        taxes: [for (final one in listOf(meta['taxes_on_a_profit'])) '$one'],
      ),
    );
    String said(String key) => strings('legal.taxEntry.$key');
    String own(String key) => strings('legal.taxEntry.${register.name}.$key');
    List<RegisterEntry> those(bool Function(EntryStanding) are) =>
        entries.where((one) => are(one.standing)).toList();
    final inForce = those((one) => one == EntryStanding.carried);
    final waiting = those((one) => one == EntryStanding.proposed);
    final closed = those((one) => one != EntryStanding.carried && one != EntryStanding.proposed);
    final next = _whichLeads(waiting, desk);
    final others = [...waiting.where((one) => one != next)];
    final mayPropose = desk.mayRecord && !desk.rests;
    // Where every entry is of one tax in one place that is said once, and a row is named by its days.
    final whose = {for (final one in entries) _whatAndWhere(strings, one.row)};
    final isOneTax = whose.length == 1;

    Widget row(RegisterEntry entry) => _Entry(
      entry,
      desk: desk,
      register: register,
      acts: acts,
      isNamed: !isOneTax,
      isOpen:
          inForce.length == 1 && entry == inForce.first ||
          _isMyStep(entry, desk) && entry.approval != null,
    );
    Widget propose() => ActRow([acts.propose()], done: (done) => settled(context, done));
    // The list grips in where nobody has to decide anything.
    Widget listed(Cuts? grip) => Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Headline(register == TaxRegister.results ? own('recorded') : said('inForce')),
            ),
            SmallWords([
              if (inForce.isEmpty) own('noneInForce') else said('inForceNote'),
              if (isOneTax) whose.first,
            ]),
            for (final one in inForce) row(one),
            if (closed.isNotEmpty)
              FoldRow(
                name: said('closed'),
                figureText: formatsOf(context).count(closed.length),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final one in closed) row(one)],
                ),
              ),
            if (mayPropose)
              Padding(
                padding: const EdgeInsets.only(top: Space.three),
                child: propose(),
              ),
          ],
        ),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ...gripped(
          context,
          above: (grip) => switch (register) {
            TaxRegister.results => _Losses(
              desk,
              inForce,
              grip: grip,
              act: entries.isEmpty && mayPropose ? propose : null,
            ),
            _ => _Sum(
              register,
              data,
              inForce: inForce,
              waiting: waiting,
              grip: grip,
              act: entries.isEmpty && mayPropose ? propose : null,
            ),
          },
          below: next != null
              ? (grip) => _Waits(next, desk: desk, register: register, acts: acts, grip: grip)
              : entries.isEmpty
              ? null
              : listed,
        ),
        if (others.isNotEmpty)
          RowPanel(title: said('waiting'), children: [for (final one in others) row(one)]),
        if (next != null) listed(null),
        // What a customer held back is read from the documents of the books, which is another right.
        if (register == TaxRegister.credits && desk.auth.may('finance.view_tax'))
          HeldBackAbroad(desk, acts: acts),
        ExplainNotes([
          inLanguage(strings, meta['estimate_note'], meta['estimate_note_ar']),
          inLanguage(strings, meta['eligibility_note'], meta['eligibility_note_ar']),
          inLanguage(strings, meta['result_note'], meta['result_note_ar']),
        ]),
      ],
    );
  }
}

/// What a register comes to, over its entries by their size: whole where one counts, hatched where it
/// waits for a second person. Credits are never one sum, for each reduces its own tax, so how many
/// there are leads in words.
class _Sum extends StatelessWidget {
  const _Sum(
    this.register,
    this.data, {
    required this.inForce,
    required this.waiting,
    required this.grip,
    required this.act,
  });

  final TaxRegister register;
  final Json data;
  final List<RegisterEntry> inForce;
  final List<RegisterEntry> waiting;
  final Cuts? grip;

  /// The first entry, where the register is empty.
  final Widget Function()? act;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String own(String key) => strings('legal.taxEntry.${register.name}.$key');
    final isEmpty = inForce.isEmpty && waiting.isEmpty;
    final counts = mapOf(data['counts']);
    final total = Metric.from(data['carried_total']);
    final drawn = [...inForce, ...waiting]
      ..sort(
        (a, b) =>
            '${mapOf(a.row['period'])['from']}'.compareTo('${mapOf(b.row['period'])['from']}'),
      );
    // Two currencies have no scale in common, and one entry alone nothing to stand beside.
    final hasScale = drawn.length > 1 && {for (final one in drawn) one.figure.currency}.length == 1;
    final first = drawn.firstOrNull?.figure;

    return Tile(
      title: own('lead'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (register == TaxRegister.credits)
              Text(
                isEmpty && data[register.name] is List && listOf(data[register.name]).isEmpty
                    ? own('none')
                    : inForce.isEmpty
                    ? own('noneInForce')
                    : strings.plural('legal.taxEntry.credits.some', inForce.length),
                style: FigureSize.head.words(context),
              )
            else
              Figure(total, size: FigureSize.lead),
            if (hasScale)
              InHue(
                (hues) => hues.sky,
                child: Columns(
                  [
                    for (final one in drawn)
                      Plot(
                        _daysOf(context, one.row),
                        one.figure.decimal,
                        whole: together(strings, [
                          _daysOf(context, one.row),
                          amidLine(
                            strings(
                              'legal.taxEntry.count.'
                              '${one.standing == EntryStanding.carried ? 'inForce' : 'waiting'}',
                            ),
                          ),
                        ]),
                        isNotYet: one.standing != EntryStanding.carried,
                      ),
                  ],
                  says: own('lead'),
                  measure: Measure(
                    currency: first!.currency ?? '',
                    decimals: first.displayDecimals ?? 0,
                  ),
                  high: 104,
                  waitsForFinger: true,
                ),
              ),
            if (register == TaxRegister.provisions && !isEmpty) Basis([(own('lead'), total)]),
            AboveGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  if (!isEmpty)
                    SmallWords([
                      for (final (label, key) in [
                        ('inForce', 'carried'),
                        ('waiting', 'awaiting_decision'),
                        if (register == TaxRegister.credits &&
                            (counted(counts['to_review']).count ?? 0) > 0)
                          ('toReview', 'to_review'),
                      ])
                        '${strings('legal.taxEntry.count.$label')}: '
                            '${isolated(formats.count(counted(counts[key]).count))}',
                    ]),
                  if (register == TaxRegister.credits)
                    SmallWords([
                      if (isEmpty) own('noneWhy') else if (inForce.isNotEmpty) own('someWhy'),
                    ])
                  else ...[
                    if (isEmpty)
                      SmallWords([
                        // Something was, and is closed: the list says that none of it is in force.
                        if (listOf(data[register.name]).isEmpty) own('none'),
                        // That a nought is what is on record and not what is owed is never a fold away.
                        ?total.basisText(strings.isArabic, strings.or, strings('metric.estimate')),
                      ]),
                  ],
                ],
              ),
            ),
            if (act case final act?) act(),
          ],
        ),
      ),
    );
  }
}

/// The entry that waits for a second person, with what the decision rests on and every step that can
/// be taken with it. It stands here and in no list beneath.
class _Waits extends StatelessWidget {
  const _Waits(
    this.entry, {
    required this.desk,
    required this.register,
    required this.acts,
    required this.grip,
  });

  final RegisterEntry entry;
  final TaxDesk desk;
  final TaxRegister register;
  final EntryActs acts;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: _isMyStep(entry, desk) ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Text(strings('legal.taxEntry.waiting'), style: context.type.titleMedium),
            ),
            Figure(entry.figure, size: FigureSize.head),
            Text(
              together(strings, [_whatAndWhere(strings, entry.row), _daysOf(context, entry.row)]),
              style: context.type.titleSmall,
            ),
            _About(entry, desk: desk, register: register, acts: acts, isFirst: true),
            SmallWords([strings('legal.taxEntry.waitingNote')]),
          ],
        ),
      ),
    );
  }
}

/// An entry by its days or by its tax, with its figure. What it rests on, what shows it and what can be
/// done with it opens under it.
class _Entry extends StatelessWidget {
  const _Entry(
    this.entry, {
    required this.desk,
    required this.register,
    required this.acts,
    required this.isNamed,
    required this.isOpen,
  });

  final RegisterEntry entry;
  final TaxDesk desk;
  final TaxRegister register;
  final EntryActs acts;

  /// The entries are of several taxes or places, so each says its own.
  final bool isNamed;
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final standing = entry.standing;
    final days = _daysOf(context, entry.row);
    final isClosed = standing != EntryStanding.carried && standing != EntryStanding.proposed;

    return FoldRow(
      name: isNamed ? _whatAndWhere(strings, entry.row) : days,
      about: together(strings, [
        if (isNamed) days,
        if (entry.approval case {'status': 'pending', 'id': final id})
          strings('legal.shared.waits', {'n': isolated('$id')}),
      ]),
      isAboutKept: entry.approval?['status'] != 'pending',
      state: isClosed
          ? NewsMark(strings('legal.taxEntry.status.${standing.name}'), news: News.calm)
          : register == TaxRegister.credits && entry.row['eligibility'] != 'eligible'
          ? NewsMark(
              strings('legal.taxEntry.credits.may.${entry.row['eligibility']}'),
              news: News.watch,
            )
          : null,
      // Over those in force it is said once that they are estimates.
      figure: Figure(entry.figure, marked: standing != EntryStanding.carried),
      isOpen: isOpen,
      within: (context) => _About(entry, desk: desk, register: register, acts: acts),
    );
  }
}

/// What an entry rests on, what is known of it and what proves it, with the steps that are open.
class _About extends StatelessWidget {
  const _About(
    this.entry, {
    required this.desk,
    required this.register,
    required this.acts,
    this.isFirst = false,
  });

  final RegisterEntry entry;
  final TaxDesk desk;
  final TaxRegister register;
  final EntryActs acts;

  /// It stands on the piece that waits, and its step is the one of the page.
  final bool isFirst;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final row = entry.row;
    final standing = entry.standing;
    final figure = entry.figure;
    final (mayRecord, mayDecide) = desk.rests ? (false, false) : (desk.mayRecord, desk.mayDecide);
    final approval = entry.approval;
    Future<void> done(Object said) => settled(context, said);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (inLanguage(strings, figure.basis, figure.basisAr) case final basis?)
          NameText(basis, style: context.type.bodyLarge),
        SmallWords([
          if (register == TaxRegister.credits) ...[
            strings('legal.taxEntry.credits.mayLine.${row['eligibility']}'),
            ...paidAbroad(strings, row),
            strings('legal.taxEntry.credits.${entry.hasPaper ? 'proven' : 'unproven'}'),
            if (mapOf(row['paper'])['withheld'] == true)
              strings('legal.taxEntry.credits.paperWithheld'),
          ],
          if (row['supersedes_id'] != null && standing != EntryStanding.carried)
            strings('legal.taxEntry.revises'),
          if (row['release_note'] ?? row['decision_note'] case final why?)
            strings('legal.taxEntry.note', {'why': named(why)}),
        ]),
        if (register == TaxRegister.credits) ...proofOf(context, desk, row),
        if (standing == EntryStanding.proposed)
          ApprovalStep(
            auth: desk.auth,
            filters: desk.filters,
            approval: approval,
            may: approval == null ? mayRecord : mayDecide,
            ask: acts.ask(row, primary: isFirst),
            carryOut: acts.approve(row),
            others: [if (mayDecide) acts.reject(row), if (mayRecord) acts.withdraw(row)],
            done: done,
          ),
        if (standing == EntryStanding.carried && approval != null)
          ApprovalStep(
            auth: desk.auth,
            filters: desk.filters,
            approval: approval,
            may: mayDecide,
            ask: acts.askRelease(row),
            carryOut: acts.release(row),
            done: done,
          ),
        if (standing == EntryStanding.carried && approval == null && mayRecord)
          ActRow([acts.revise(row), acts.askRelease(row)], done: done),
      ],
    );
  }
}

/// What is left of the losses of one tax in one place, and how each period used them.
class _Losses extends StatefulWidget {
  const _Losses(this.desk, this.inForce, {required this.grip, required this.act});

  final TaxDesk desk;

  /// The results in force, which the schedule is worked out from.
  final List<RegisterEntry> inForce;
  final Cuts? grip;
  final Widget Function()? act;

  @override
  State<_Losses> createState() => _LossesState();
}

class _LossesState extends State<_Losses> {
  String? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // Every tax and place there is a result in force for. A schedule is about one of them.
    final kept = <String, Json>{
      for (final one in widget.inForce)
        '${one.row['tax_type']} ${mapOf(one.row['jurisdiction'])['id']}': one.row,
    };
    if (kept.isEmpty) {
      return Tile(
        title: strings('legal.taxEntry.results.lead'),
        rank: Rank.lead,
        grip: widget.grip,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Text(strings('legal.taxLoss.none'), style: context.type.headlineSmall),
              AboveGrip(
                widget.grip,
                child: SmallWords([
                  strings('legal.taxEntry.results.${widget.act == null ? 'noneInForce' : 'none'}'),
                ]),
              ),
              if (widget.act case final act?) act(),
            ],
          ),
        ),
      );
    }

    final which = kept.containsKey(_chosen) ? _chosen! : kept.keys.first;
    final row = kept[which]!;
    final name = _whatAndWhere(strings, row);

    return AsyncSection<Json>(
      key: ValueKey(which),
      called: strings('legal.taxLoss.title'),
      panel: true,
      grip: widget.grip,
      load: () => widget.desk.api.losses(
        tax: '${row['tax_type']}',
        place: idOf(mapOf(row['jurisdiction'])['id']),
      ),
      builder: (context, answer) => _Schedule(
        mapOf(answer['data']),
        about: name,
        grip: widget.grip,
        onChoose: kept.length < 2
            ? null
            : () async {
                final chosen = await showChoiceSheet<String>(
                  context,
                  title: strings('legal.taxLoss.which'),
                  value: which,
                  choices: [
                    for (final one in kept.entries)
                      (one.key, _whatAndWhere(strings, one.value), null),
                  ],
                );
                if (chosen != null && mounted) setState(() => _chosen = chosen);
              },
      ),
    );
  }
}

/// The losses still to use, over the way there: each loss, what every later period used of it or let
/// go, and what is left. The figures of each period open under it.
class _Schedule extends StatelessWidget {
  const _Schedule(this.data, {required this.about, required this.grip, required this.onChoose});

  final Json data;

  /// Which tax and place it is about.
  final String about;
  final Cuts? grip;

  /// Another tax or place, where there are results of several.
  final VoidCallback? onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final periods = rowsOf(data['periods']);
    final left = Metric.from(data['closing_balance']);
    String said(String key, [Json? args]) => strings('legal.taxLoss.$key', args);
    final steps = [
      for (final period in periods)
        for (final (key, name) in const [
          ('arising', 'arising'),
          ('utilised', 'used'),
          ('expired', 'expired'),
        ])
          if (figureOf(mapOf(period['movement'])[key])?.decimal case final amount?
              when !amount.isZero)
            Fall(
              '${said(name)} ${_daysOf(context, period)}',
              key == 'arising' ? amount.abs() : -amount.abs(),
              hue: key == 'arising' ? (hues) => hues.sky : null,
            ),
    ];

    return Tile(
      title: strings('legal.taxEntry.results.lead'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (onChoose case final choose?)
              ScopeLine([ScopePick(label: said('which'), value: about, onTap: choose)]),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Figure(left, size: FigureSize.lead),
                SmallWords([
                  if (data['closing_as_at'] case final day?)
                    said('asAt', {'on': isolated(formatsOf(context).date('$day'))}),
                  if (onChoose == null) about,
                ]),
              ],
            ),
            if (steps.isNotEmpty && left.isAvailable)
              Falls(
                [
                  ...steps,
                  Fall(
                    strings('legal.taxEntry.results.lead'),
                    left.decimal,
                    kind: FallKind.net,
                    hue: (hues) => hues.sky,
                  ),
                ],
                says: said('title'),
                measure: Measure(
                  currency: left.currency ?? '',
                  decimals: left.displayDecimals ?? 0,
                ),
              ),
            Basis([(strings('legal.taxEntry.results.lead'), left)]),
            if (periods.isNotEmpty)
              FoldRow(
                name: said('title'),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.four,
                  children: [
                    for (final period in periods)
                      _Period(period, last: identical(period, periods.last)),
                    SmallWords([inLanguage(strings, data['methodology'], data['methodology_ar'])]),
                  ],
                ),
              ),
            AboveGrip(
              grip,
              child: SmallWords([
                if (periods.isNotEmpty) said('notApproved', {'currency': data['currency']}),
              ]),
            ),
          ],
        ),
      ),
    );
  }
}

/// One period of the schedule: what came in, what was used, and what went on to the next.
class _Period extends StatelessWidget {
  const _Period(this.period, {required this.last});

  final Json period;

  /// Only the last says what is still carried: an earlier one has been used since.
  final bool last;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final movement = mapOf(period['movement']);
    final days = mapOf(period['period']);
    final used = figureOf(movement['utilised'])?.decimal?.isZero == false;
    String said(String key, [Json? args]) => strings('legal.taxLoss.$key', args);
    String amount(Object? money) => amountText(strings, money);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          isolated(formats.range('${days['from']}', '${days['to']}') ?? ''),
          style: context.type.titleSmall,
        ),
        for (final (key, money) in [
          ('result', period['result']),
          ('opening', period['opening_balance']),
          ('used', movement['utilised']),
          ('expired', movement['expired']),
          ('closing', period['closing_balance']),
        ])
          if (figureOf(money) case final figure?) EntryRow(name: said(key), figure: Figure(figure)),
        SmallWords([
          if (used && period['ceiling'] != null)
            said('ceiling', {'amount': amount(period['ceiling'])}),
          if (used && period['profit_after_losses'] != null)
            said('taxed', {'amount': amount(period['profit_after_losses'])}),
          if (last)
            for (final one in rowsOf(period['carried']))
              said(one['last_day'] == null ? 'forever' : 'last', {
                'amount': amount(one['left']),
                'period': isolated(formats.date('${mapOf(one['arose_in'])['to']}')),
                if (one['last_day'] case final day?) 'on': isolated(formats.date('$day')),
              }),
          if (mapOrNull(period['carry_back']) case final back?)
            inLanguage(strings, back['note'], back['note_ar']),
        ]),
      ],
    );
  }
}

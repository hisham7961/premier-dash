/// One agreement between related parties: what was agreed, what it came to in a period and how that
/// was worked out, what proves it, and what is withheld when it is paid.
///
/// The figures come from what was recorded here and are an estimate until the books say so. Nothing
/// is posted.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show figureNotes;
import '../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'agreement_acts.dart';
import 'agreements_screen.dart' show agreementParty;
import 'answer_pieces.dart';
import 'compliance_pieces.dart' show RecordName, newsOf;
import 'dated_records.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'pricing_file_screen.dart';
import 'relief_here.dart';

class AgreementScreen extends StatefulWidget {
  const AgreementScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.entity,
    required this.id,
  });

  final AuthController auth;
  final FiltersController filters;
  final int entity;
  final int id;

  @override
  State<AgreementScreen> createState() => _AgreementScreenState();
}

class _AgreementScreenState extends State<AgreementScreen> {
  late final List<FilingPeriod> _periods = FilingPeriod.around(Formats.toBusiness(DateTime.now()));

  /// What it came to is asked for one period, the one chosen anywhere in the center.
  FilingPeriod get _period => widget.filters.legal.periodIn(_periods);

  Future<Json> _load() async {
    final answer = await CrossBorderRepository(
      widget.auth.api,
      widget.entity,
    ).agreement(widget.id, _period.span);

    return {...mapOf(answer['data']), 'meta': answer['meta']};
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.crossBorder.tabs.agreements'),
      load: _load,
      words: () async => true,
      notFound: (
        title: strings('legal.crossBorder.agreement.missingTitle'),
        body: strings('legal.crossBorder.agreement.missingBody'),
      ),
      open: (id) => AgreementScreen(
        auth: widget.auth,
        filters: widget.filters,
        entity: widget.entity,
        id: id,
      ),
      regions: (context, one, _) => _regions(context, one),
    );
  }

  List<Widget> _regions(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final acts = AgreementActs(context, widget.auth, widget.entity);
    final mayWrite = widget.auth.may('legal.manage_obligations');
    // What to hold back from a payment is a tax calculation, and kept as one.
    final mayWorkOut = widget.auth.may('tax.prepare_calculations');
    final entries = rowsOf(one['entries']);
    final lacks = one['status'] != 'documented';
    String said(String key) => strings('legal.crossBorder.agreement.$key');
    Widget? act(bool may, RecordAct Function() what) => may ? ActRow([what()]) : null;

    return [
      ScopeLine([
        ScopePick(
          label: strings('legal.frame.period'),
          value: _period.label(strings),
          onTap: () => _choosePeriod(context),
        ),
      ]),
      HeldTogether(
        above: (grip) => _CameTo(one, grip: grip),
        below: (grip) => HeldPart(
          grip: grip,
          rank: lacks && mayWrite ? Rank.signal : Rank.usual,
          title: said('standing'),
          children: [
            Builder(
              builder: (context) => Text(
                strings('legal.crossBorder.agreement.status.${one['status']}'),
                style: context.type.titleLarge,
              ),
            ),
            for (final reason in rowsOf(one['reasons']))
              if (inLanguage(strings, reason['text'], reason['text_ar']) case final words?)
                Builder(builder: (context) => ProseText(words, style: context.type.bodyMedium)),
            if (mayWrite) ActRow([acts.attach(one, _period, primary: lacks)]),
          ],
        ),
      ),
      RowPanel(
        title: said('agreed'),
        foot: act(mayWrite, () => acts.change(one)),
        children: [
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: Pairs([
              (said('kindLabel'), strings('legal.crossBorder.agreement.kind.${one['kind']}')),
              (said('party'), agreementParty(strings, one)),
              (said('sideLabel'), strings('legal.crossBorder.agreement.side.${one['our_side']}')),
              if (one['covers'] != null) (said('covers'), named(one['covers'])),
              (strings('legal.crossBorder.pricing.period'), periodOf(context, one)),
              for (final term in termsOf(strings, one['terms']))
                (term.label, [term.value, ?term.note].join('\n')),
            ]),
          ),
        ],
      ),
      ?_howReached(context, one),
      if (listOf(one['may_enter']).isNotEmpty)
        RowPanel(
          title: said('entries'),
          foot: act(mayWrite, () => acts.enter(one)),
          children: [
            if (entries.isEmpty) Blank(title: said('noEntries'), room: Room.row),
            for (final entry in entries)
              _Entry(entry, acts: [if (mayWrite) acts.strike(one, entry)]),
          ],
        ),
      _Evidence(one, acts: acts, mayWrite: mayWrite),
      if (paidUnder.contains(one['kind']))
        RowPanel(
          title: strings('legal.crossBorder.withhold.title'),
          foot: act(mayWorkOut, () => acts.withhold(one, _period)),
          children: [
            switch (mapOrNull(one['withholding'])) {
              null => Blank(title: strings('legal.crossBorder.withhold.never'), room: Room.row),
              final answer => _Withheld(answer),
            },
          ],
        ),
      if (one['kind'] != 'dividend')
        RowPanel(
          title: said('workpaper'),
          children: [
            switch (mapOrNull(one['workpaper'])) {
              null => Blank(title: said('noWorkpaper'), room: Room.row),
              final file => EntryRow(
                name: strings('legal.crossBorder.pricing.version', {'n': file['version']}),
                state: NewsMark(
                  strings('legal.crossBorder.pricing.state.${file['state']}'),
                  news: newsOf(pricingSignal(file['state'])),
                ),
                goesOn: true,
                onTap: () => openAndReturn(
                  context,
                  PricingFileScreen(
                    auth: widget.auth,
                    filters: widget.filters,
                    entity: widget.entity,
                    id: idOf(file['id']),
                  ),
                ),
              ),
            },
          ],
        ),
    ];
  }

  Future<void> _choosePeriod(BuildContext context) async {
    final strings = Strings.of(context);
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('legal.frame.period'),
      value: _period.key,
      choices: [for (final one in _periods) (one.key, one.label(strings), null)],
    );
    if (chosen == null || chosen == _period.key || !context.mounted) return;
    widget.filters.legal.choosePeriod(chosen);
    await RecordPage.of(context).again();
  }

  /// How the figure was reached: the stretches of a loan, or what a charge was taken of. Null where there is none.
  Widget? _howReached(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final worked = mapOf(one['worked_out']);
    final total = mapOf(worked['total']);
    String said(String key) => strings('legal.crossBorder.agreement.$key');
    String days(Object? from, Object? to) =>
        from == to ? formats.date('$from') : formats.range('$from', '$to') ?? '';
    final steps = [
      for (final row in rowsOf(worked['stretches']))
        EntryRow(
          name: days(row['from'], row['to']),
          figure: _amount(row['interest']),
          about: inTurn([
            strings.plural('legal.crossBorder.agreement.forDays', (row['days'] as num).toInt()),
            '${said('owed')}: ${amountText(strings, row['balance'])}',
          ]),
        ),
      for (final row in rowsOf(worked['charges']))
        EntryRow(
          name: days(row['period_from'] ?? row['on'], row['period_to'] ?? row['on']),
          figure: _amount(row['charge']),
          about: row['base'] == null
              ? null
              : '${said('base')}: ${amountText(strings, row['base'])}',
        ),
    ];
    if (steps.isEmpty) return null;

    return RowPanel(
      title: said('howReached'),
      about: inLanguage(strings, total['basis'], total['basis_ar']),
      children: [ShortList(steps, first: 4)],
    );
  }
}

Widget? _amount(Object? amount) => switch (figureOf(amount)) {
  final figure? => Figure(figure),
  null => null,
};

/// What it came to in the period, and of a loan how much of it is still owed.
class _CameTo extends StatelessWidget {
  const _CameTo(this.one, {this.grip});

  final Json one;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final worked = mapOf(one['worked_out']);
        final total = Metric.from(mapOf(worked['total']));
        final owed = switch (mapOrNull(worked['outstanding'])) {
          final left? => Metric.from(left),
          null => null,
        };
        final lent = figureOf(mapOf(one['terms'])['principal'])?.decimal;
        final left = owed?.decimal;
        final meta = mapOf(one['meta']);
        final notes = [
          if (one['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
          ?inLanguage(strings, meta['note'], meta['note_ar']),
        ];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            RecordName(
              agreementName(strings, one),
              about: [
                strings('legal.crossBorder.agreement.kind.${one['kind']}'),
                agreementParty(strings, one),
              ],
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(
                  strings('legal.crossBorder.agreement.workedOut'),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                ),
                Text(
                  strings('legal.crossBorder.agreement.total.${one['kind']}'),
                  style: context.type.titleMedium,
                ),
                Figure(total, size: FigureSize.lead),
                for (final note in figureNotes([
                  (strings('legal.crossBorder.agreement.total.${one['kind']}'), total),
                  if (owed != null) (strings('legal.crossBorder.agreement.outstanding'), owed),
                ], strings))
                  ProseText(note.named(strings), style: context.type.bodyMedium),
              ],
            ),
            if (owed != null)
              InHue(
                (hues) => hues.coral,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    EntryRow(
                      name: strings('legal.crossBorder.agreement.outstanding'),
                      figure: Figure(owed),
                    ),
                    if (left != null && lent != null && !lent.isZero)
                      Bullet(value: double.tryParse('$left'), of: double.parse('$lent')),
                  ],
                ),
              ),
            ProseText(
              notes.join(' '),
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
            if (grip != null) AboveGrip(grip),
          ],
        );
      },
    ),
  );
}

/// What proves it, by what it proves. Only this entity's own file counts towards what is missing: a
/// contract the other side holds is the other side's proof. A paper from a side that is not open
/// keeps its place and says nothing.
class _Evidence extends StatelessWidget {
  const _Evidence(this.one, {required this.acts, required this.mayWrite});

  final Json one;
  final AgreementActs acts;
  final bool mayWrite;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final papers = rowsOf(one['evidence']);
    final missing = listOf(one['missing']);
    String said(String key) => strings('legal.crossBorder.agreement.$key');
    List<Json> kept(Object? purpose) => [
      for (final which in ['ours', 'theirs'])
        for (final paper in papers)
          if (paper['purpose'] == purpose && paper['side'] == which) paper,
    ];

    return RowPanel(
      title: said('evidence'),
      about: said('evidenceNote'),
      children: [
        for (final purpose in {...missing, for (final paper in papers) paper['purpose']})
          EntryRow(
            name: strings('legal.crossBorder.agreement.purpose.$purpose'),
            state: missing.contains(purpose) ? NewsMark(said('notOnFile'), news: News.watch) : null,
            beneath: kept(purpose).isEmpty
                ? null
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      for (final paper in kept(purpose))
                        _Paper(paper, acts: [if (mayWrite) acts.detach(one, paper)]),
                    ],
                  ),
          ),
      ],
    );
  }
}

/// A paper that proves it, and in whose file it is.
class _Paper extends StatelessWidget {
  const _Paper(this.paper, {required this.acts});

  final Json paper;
  final List<RecordAct> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final whose = paper['side'] == 'ours'
        ? strings('legal.crossBorder.ledger.ours')
        : strings('legal.crossBorder.ledger.theirs');
    final isWithheld = paper['withheld'] == true;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        ProseText(
          isWithheld
              ? strings('legal.crossBorder.agreement.theirsWithheld')
              : isolated(nameOf(strings, paper) ?? ''),
          style: context.type.bodyMedium,
        ),
        ProseText(
          together(strings, [
            whose,
            if (!isWithheld) ...[
              if (paper['on'] != null) formatsOf(context).date('${paper['on']}'),
              amountText(strings, paper['amount']),
              named(paper['note']),
            ],
          ]),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
        ActRow(acts),
      ],
    );
  }
}

/// What happened under it on one day, and how it was shared.
class _Entry extends StatelessWidget {
  const _Entry(this.entry, {required this.acts});

  final Json entry;
  final List<RecordAct> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final shares = rowsOf(entry['shares']);

    final name = strings('legal.crossBorder.flow.${entry['kind']}');
    final amount = _amount(entry['amount']);
    final about = [
      formats.date('${entry['on']}'),
      if (entry['period_from'] != null)
        '${strings('legal.crossBorder.agreement.forPeriod')}: ${formats.range('${entry['period_from']}', '${entry['period_to']}') ?? ''}',
      if (named(entry['note']) case final note when note.isNotEmpty) note,
    ].join('\n');
    final split = [
      for (final share in shares)
        EntryRow(
          name: strings('legal.crossBorder.agreement.shareLine', {
            'who': share['party'] == null
                ? strings('legal.crossBorder.agreement.oursShare')
                : partyName(strings, share['party']),
            'percent': percentText(share['percent']) ?? '',
          }),
          figure: _amount(share['amount']),
        ),
    ];
    if (acts.isNotEmpty) {
      return FoldRow(
        name: name,
        figure: amount,
        about: about,
        beneath: split.isEmpty ? null : Column(children: split),
        within: (_) => ActRow(acts),
      );
    }

    return EntryRow(
      name: name,
      figure: amount,
      about: about,
      beneath: split.isEmpty ? null : Column(children: split),
    );
  }
}

/// What is withheld from one payment, how it was reached, and what a treaty changed about it. A
/// payment with no approved rule has no figures at all. Of a payment this entity receives, also what
/// its own country gives back.
class _Withheld extends StatelessWidget {
  const _Withheld(this.answer);

  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    final treaty = mapOf(answer['treaty']);
    final residence = mapOrNull(treaty['residence_relief']);
    final here = mapOrNull(residence?['at_home']);
    final relief = Decimal.tryParse(mapOf(answer['relief'])['amount']);
    final relieved = relief != null && !relief.isZero;
    String? rate(Object? percent) => percent == null
        ? null
        : strings('legal.crossBorder.withhold.rate', {'rate': percentText(percent)});
    final amounts = {
      for (final figure in const ['gross', 'withholding', 'relief', 'withheld', 'net'])
        figure: figureOf(answer[figure]),
    };
    double? size(String figure) => double.tryParse('${amounts[figure]?.decimal}');
    final whole = size('gross') ?? 0;
    // Each step hangs where the one before it ended, on the scale of the whole payment.
    Widget step(
      String figure, {
      double from = 0,
      HueStep Function(Spectrum hues)? hue,
      Object? percent,
    }) => EntryRow(
      name: strings('legal.crossBorder.withhold.figure.$figure'),
      about: rate(percent),
      figure: _amount(answer[figure]),
      beneath: whole > 0 && hue != null
          ? InHue(
              hue,
              child: Bullet(value: size(figure), of: whole, from: math.min(from, whole)),
            )
          : null,
    );

    return AnswerRow(
      question: 'withholding',
      answer: answer,
      isBare: true,
      below: [
        for (final (figure, shown, percent, from, hue) in [
          ('gross', true, null, 0.0, (Spectrum hues) => hues.mute),
          (
            'withholding',
            relieved,
            answer['domestic_rate'],
            whole - (size('withholding') ?? 0),
            (Spectrum hues) => hues.coral,
          ),
          (
            'relief',
            relieved,
            null,
            whole - (size('withholding') ?? 0),
            (Spectrum hues) => hues.teal,
          ),
          (
            'withheld',
            true,
            answer['applied_rate'],
            whole - (size('withheld') ?? 0),
            (Spectrum hues) => hues.coral,
          ),
          ('net', true, null, 0.0, (Spectrum hues) => hues.azure),
        ])
          if (shown && amounts[figure] != null)
            step(figure, percent: percent, from: from, hue: hue),
        for (final words in [
          if (answer['figures_withheld'] == true) strings('legal.shared.estimatesWithheld'),
          if (treaty['standing'] == 'applied')
            strings('legal.crossBorder.withhold.treaty.applied', {
              'title': named(titleOf(strings, treaty)),
              'v': named(treaty['version_label']),
              'article': named(treaty['article']),
            })
          else if (treaty['standing'] != null)
            strings('legal.crossBorder.withhold.treaty.${treaty['standing']}'),
          if (residence?['method'] != null)
            strings('legal.crossBorder.withhold.relief.${residence!['method']}', {
              'article': named(residence['article']),
            }),
          strings('legal.crossBorder.withhold.asOf', {
            'on': formatsOf(context).date('${answer['as_of']}'),
          }),
        ])
          ProseText(words, style: small),
        if (here != null) ReliefHere(here),
      ],
    );
  }
}

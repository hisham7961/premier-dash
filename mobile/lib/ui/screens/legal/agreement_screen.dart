/// One agreement between related parties: what was agreed, what it came to in a period and how that
/// was worked out, what proves it, and what is withheld when it is paid.
///
/// The figures come from what was recorded here and are an estimate until the books say so. Nothing
/// is posted.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'agreement_acts.dart';
import 'agreements_screen.dart' show agreementParty;
import 'answer_pieces.dart';
import 'compliance_pieces.dart' show FirstFew, StateChip;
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
    final small = Theme.of(context).textTheme.bodySmall;
    final acts = AgreementActs(context, widget.auth, widget.entity);
    final mayWrite = widget.auth.may('legal.manage_obligations');
    // What to hold back from a payment is a tax calculation, and kept as one.
    final mayWorkOut = widget.auth.may('tax.prepare_calculations');
    final meta = mapOf(one['meta']);
    final entries = rowsOf(one['entries']);
    final withholding = mapOrNull(one['withholding']);
    String said(String key) => strings('legal.crossBorder.agreement.$key');

    return [
      RecordHead(title: agreementName(strings, one)),
      StandingLead(
        label: said('standing'),
        standing: strings('legal.crossBorder.agreement.status.${one['status']}'),
        signal: one['status'] == 'documented' ? Signal.positive : Signal.warning,
        notes: [
          for (final reason in rowsOf(one['reasons']))
            ?inLanguage(strings, reason['text'], reason['text_ar']),
        ],
        facts: [
          Fact(said('kindLabel'), strings('legal.crossBorder.agreement.kind.${one['kind']}')),
          Fact(said('party'), agreementParty(strings, one)),
          Fact(said('sideLabel'), strings('legal.crossBorder.agreement.side.${one['our_side']}')),
          if (one['covers'] != null) Fact(said('covers'), named(one['covers'])),
          Fact(strings('legal.crossBorder.pricing.period'), periodOf(context, one)),
          for (final term in termsOf(strings, one['terms']))
            Fact(term.label, term.value, note: term.note),
          if (mayWrite)
            Padding(padding: const EdgeInsets.only(top: 6), child: ActRow([acts.change(one)])),
        ],
      ),
      ChoiceMenu<String>(
        label: strings('legal.frame.period'),
        value: _period.key,
        choices: [for (final one in _periods) (one.key, one.label(strings))],
        onChanged: (key) {
          if (key == null || key == _period.key) return;
          widget.filters.legal.choosePeriod(key);
          RecordPage.of(context).again();
        },
      ),
      ..._workedOut(context, one),
      for (final line in [
        if (one['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
        inLanguage(strings, meta['note'], meta['note_ar']) ?? '',
      ])
        if (line.isNotEmpty) ProseText(line, style: small),
      _Evidence(one, acts: acts, foot: mayWrite ? ActRow([acts.attach(one, _period)]) : null),
      if (listOf(one['may_enter']).isNotEmpty)
        Panel(
          title: said('entries'),
          rows: [
            if (entries.isEmpty) NothingYet(said('noEntries')),
            for (final entry in entries)
              _Entry(entry, acts: [if (mayWrite) acts.strike(one, entry)]),
          ],
          foot: mayWrite ? ActRow([acts.enter(one)]) : null,
        ),
      if (paidUnder.contains(one['kind']))
        Panel(
          title: strings('legal.crossBorder.withhold.title'),
          rows: [
            if (withholding == null)
              NothingYet(strings('legal.crossBorder.withhold.never'))
            else
              _Withheld(withholding),
          ],
          foot: mayWorkOut ? ActRow([acts.withhold(one, _period)]) : null,
        ),
      if (one['kind'] != 'dividend')
        Panel(
          title: said('workpaper'),
          rows: [
            switch (mapOrNull(one['workpaper'])) {
              null => NothingYet(said('noWorkpaper')),
              final file => RecordRow(
                title: strings('legal.crossBorder.pricing.version', {'n': file['version']}),
                end: StateChip(
                  strings('legal.crossBorder.pricing.state.${file['state']}'),
                  pricingSignal(file['state']),
                ),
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

  /// What it came to, and folded under it how: the stretches of a loan, or what a charge was taken
  /// of.
  List<Widget> _workedOut(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final worked = mapOf(one['worked_out']);
    final total = mapOf(worked['total']);
    final stretches = rowsOf(worked['stretches']);
    final charges = rowsOf(worked['charges']);
    String said(String key) => strings('legal.crossBorder.agreement.$key');
    String days(Object? from, Object? to) =>
        from == to ? formats.date('$from') : formats.range('$from', '$to') ?? '';

    final steps = [
      for (final row in stretches)
        _Step(
          when: days(row['from'], row['to']),
          came: row['interest'],
          of: inTurn([
            strings.plural('legal.crossBorder.agreement.forDays', (row['days'] as num).toInt()),
            '${said('owed')}: ${amountText(strings, row['balance'])}',
          ]),
        ),
      for (final row in charges)
        _Step(
          when: days(row['period_from'] ?? row['on'], row['period_to'] ?? row['on']),
          came: row['charge'],
          of: row['base'] == null ? null : '${said('base')}: ${amountText(strings, row['base'])}',
        ),
    ];

    return [
      FigureStrip(
        title: said('workedOut'),
        figures: [
          StripFigure(
            strings('legal.crossBorder.agreement.total.${one['kind']}'),
            Metric.from(total),
          ),
          if (mapOrNull(worked['outstanding']) case final owed?)
            StripFigure(said('outstanding'), Metric.from(owed)),
        ],
      ),
      if (steps.isNotEmpty)
        FoldedParts([
          (
            title: said('howReached'),
            said: null,
            children: [
              if (inLanguage(strings, total['basis'], total['basis_ar']) case final basis?)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: ProseText(basis, style: Theme.of(context).textTheme.bodyMedium),
                ),
              FirstFew(
                count: steps.length,
                most: 8,
                builder: (context, shown, more) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [...steps.take(shown), ...more],
                ),
              ),
            ],
          ),
        ]),
    ];
  }
}

/// One stretch of days or one charge: what it came to, and what that was worked out from.
class _Step extends StatelessWidget {
  const _Step({required this.when, required this.came, this.of});

  final String when;
  final Object? came;
  final String? of;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FigureRow(
            start: ProseText(when, style: theme.textTheme.bodyMedium),
            end: switch (figureOf(came)) {
              final amount? => MetricText(amount),
              null => const SizedBox.shrink(),
            },
          ),
          if (of case final words?) ProseText(words, style: theme.textTheme.bodySmall),
        ],
      ),
    );
  }
}

/// What proves it, by what it proves. Only this entity's own file counts towards what is missing: a
/// contract the other side holds is the other side's proof. A paper from a side that is not open
/// keeps its place and says nothing.
class _Evidence extends StatelessWidget {
  const _Evidence(this.one, {required this.acts, this.foot});

  final Json one;
  final AgreementActs acts;

  /// Null for somebody who may only read.
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final papers = rowsOf(one['evidence']);
    final missing = listOf(one['missing']);
    String said(String key) => strings('legal.crossBorder.agreement.$key');

    List<Widget> side(Object? purpose, String which) => [
      for (final paper in papers)
        if (paper['purpose'] == purpose && paper['side'] == which)
          _Paper(paper, acts: [if (foot != null) acts.detach(one, paper)]),
    ];

    return Panel(
      title: said('evidence'),
      note: said('evidenceNote'),
      rows: [
        for (final purpose in {...missing, for (final paper in papers) paper['purpose']})
          PanelRow(
            children: [
              FigureRow(
                start: Text(
                  strings('legal.crossBorder.agreement.purpose.$purpose'),
                  style: theme.textTheme.bodyLarge,
                ),
                end: missing.contains(purpose)
                    ? StateChip(said('notOnFile'), Signal.warning)
                    : const SizedBox.shrink(),
              ),
              for (final which in ['ours', 'theirs'])
                if (side(purpose, which) case final kept when kept.isNotEmpty) ...[
                  Text(
                    strings('legal.crossBorder.ledger.$which'),
                    style: theme.textTheme.bodySmall,
                  ),
                  ...kept,
                ],
            ],
          ),
      ],
      foot: foot,
    );
  }
}

class _Paper extends StatelessWidget {
  const _Paper(this.paper, {required this.acts});

  final Json paper;
  final List<RecordAct> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (paper['withheld'] == true)
          ProseText(strings('legal.crossBorder.agreement.theirsWithheld'), style: small)
        else ...[
          ProseText(isolated(nameOf(strings, paper) ?? ''), style: theme.textTheme.bodyMedium),
          for (final line in [
            together(strings, [
              if (paper['on'] != null) formatsOf(context).date('${paper['on']}'),
              amountText(strings, paper['amount']),
            ]),
            named(paper['note']),
          ])
            if (line.isNotEmpty) ProseText(line, style: small),
        ],
        ActRow(acts),
      ],
    );
  }
}

class _Entry extends StatelessWidget {
  const _Entry(this.entry, {required this.acts});

  final Json entry;
  final List<RecordAct> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;

    return RecordRow(
      title: strings('legal.crossBorder.flow.${entry['kind']}'),
      end: switch (figureOf(entry['amount'])) {
        final amount? => MetricText(amount),
        null => null,
      },
      lines: [
        formats.date('${entry['on']}'),
        if (entry['period_from'] != null)
          '${strings('legal.crossBorder.agreement.forPeriod')}: ${formats.range('${entry['period_from']}', '${entry['period_to']}') ?? ''}',
        named(entry['note']),
      ],
      children: [
        for (final share in rowsOf(entry['shares']))
          FigureRow(
            start: ProseText(
              strings('legal.crossBorder.agreement.shareLine', {
                'who': share['party'] == null
                    ? strings('legal.crossBorder.agreement.oursShare')
                    : partyName(strings, share['party']),
                'percent': percentText(share['percent']) ?? '',
              }),
              style: small,
            ),
            end: switch (figureOf(share['amount'])) {
              final amount? => MetricText(amount),
              null => const SizedBox.shrink(),
            },
          ),
        ActRow(acts),
      ],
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
    final small = Theme.of(context).textTheme.bodySmall;
    final treaty = mapOf(answer['treaty']);
    final residence = mapOrNull(treaty['residence_relief']);
    final here = mapOrNull(residence?['at_home']);
    final relief = Decimal.tryParse(mapOf(answer['relief'])['amount']);
    final relieved = relief != null && !relief.isZero;
    String? rate(Object? percent) => percent == null
        ? null
        : strings('legal.crossBorder.withhold.rate', {'rate': percentText(percent)});

    return AnswerRow(
      question: 'withholding',
      answer: answer,
      below: [
        for (final (figure, shown, note) in [
          ('gross', true, null),
          ('withholding', relieved, rate(answer['domestic_rate'])),
          ('relief', relieved, null),
          ('withheld', true, rate(answer['applied_rate'])),
          ('net', true, null),
        ])
          if (figureOf(answer[figure]) case final amount? when shown) ...[
            FigureRow(
              start: Text(
                strings('legal.crossBorder.withhold.figure.$figure'),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
              end: MetricText(amount, strong: figure == 'net'),
            ),
            if (note != null) ProseText(note, style: small),
          ],
        for (final line in [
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
          ProseText(line, style: small),
        if (here != null) ReliefHere(here),
      ],
    );
  }
}

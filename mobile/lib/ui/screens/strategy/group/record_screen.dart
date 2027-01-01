/// One record of several companies. It is there for whoever holds every company in it, and for nobody else. Each of its
/// four kinds leads with its own matter: the companies, the order through the sum, the cash of each, or what each gives
/// and gets. How far it came grips into that, with the next step.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../know/brands_drawn.dart' show leading;
import '../parts/lights.dart' show quietly;
import '../parts/project.dart' show ProjectCash;
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import '../parts/words.dart' show PartsBelow;
import '../strategy_page.dart';
import 'group_forms.dart';
import 'group_frame.dart';
import 'group_words.dart';
import 'laid_options.dart';
import 'record_drawn.dart';
import 'records_screens.dart' show TiedCompanies;

class PortfolioRecordScreen extends StatelessWidget {
  const PortfolioRecordScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.portfolioRecord',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      GroupBody(
        auth: auth,
        filters: filters,
        subject: subject,
        parts: (context, desk) => [
          RecordSection(
            load: desk.heard(() => desk.repository.record(id)),
            builder: (context, answer) => _Record(desk, answer),
          ),
        ],
      ),
    ],
  );
}

/// How far what two begin together comes, step by step. The other kinds have no way to go.
const _way = ['idea', 'under_review', 'agreed', 'running', 'ended'];
const _onward = ['proposed', 'under_review', 'agreed', 'running'];

class _Record extends StatelessWidget {
  const _Record(this.desk, this.answer);

  final GroupDesk desk;
  final Json answer;

  Json get one => mapOf(answer['data']);
  Json get content => mapOf(one['content']);
  Object? get kind => one['kind'];
  List<Json> get companies => rowsOf(one['companies']);

  VoidCallback? _show(BuildContext context) => desk.tap(
    context,
    '/strategy/portfolio?entities=${companies.map((of) => of['id']).join(',')}',
  );

  @override
  Widget build(BuildContext context) {
    final show = _show(context);
    final since = _since(context);
    final versions = AsyncSection<List<Json>>(
      load: () => desk.repository.versions(one['id'] as int),
      rows: 1,
      called: told(context, 'versions.title'),
      builder: (context, rows) =>
          rows.isEmpty ? const SizedBox.shrink() : RowPanel(children: [_versions(context, rows)]),
    );
    // The way to the companies stands whatever becomes of the answer under it.
    final foot = kind == 'selection' || show == null
        ? versions
        : PartsBelow(spacing: Space.two, [
            RowPanel(
              children: [
                EntryRow(
                  lead: const SignMark(Signs.building),
                  name: told(context, 'record.show'),
                  goesOn: true,
                  onTap: show,
                ),
              ],
            ),
            versions,
          ]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Sides([
          leading(
            context,
            (grip) => _lead(context, grip),
            (grip) => since.isEmpty ? _stands(context, grip) : _noLonger(context, since, grip),
          ),
          if (since.isNotEmpty) Aside(_stands(context, null)),
          ...switch (kind) {
            'comparison' => _afterComparison(context),
            'scenario' => [for (final one in _afterScenario(context)) Aside(one)],
            'collaboration' => [for (final one in _afterCollaboration(context)) Aside(one)],
            _ => const <Widget>[],
          },
          // In two columns it stands under the shorter one.
          if (kind == 'scenario') foot else Aside(foot),
        ]),
        InViewLine(desk, also: _how(context)),
      ],
    );
  }

  /// What holds for all figures of the record, said once.
  List<String> _how(BuildContext context) => [
    if (kind == 'scenario') ...sentencesOf(Strings.of(context), one['said']),
    if (one['proposal'] != null) told(context, 'proposal.amongThem'),
  ];

  // ─── What leads ───

  Widget _lead(BuildContext context, Cuts? grip) {
    final formats = formatsOf(context);
    final proposal = mapOrNull(one['proposal']);
    final show = _show(context);
    final day = formats.date(one['written_at'] as String?);
    final by = told(context, 'record.by', {
      'by': isolated('${one['written_by'] ?? notKnown(context)}'),
      'day': day,
    });

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: told(context, 'kinds.$kind'),
      about: kind == 'selection' || proposal != null ? by : null,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Semantics(
              header: true,
              child: NameText(isolated('${one['name']}'), style: FigureSize.high.words(context)),
            ),
            if (typed(content['note']) case final note?) QuoteText(note),
            ...switch (kind) {
              'comparison' => _order(context, proposal),
              'scenario' => _carries(context),
              'collaboration' => _together(context),
              _ => [TiedCompanies(companies)],
            },
            AboveGrip(
              grip,
              child: kind == 'selection' && show != null
                  ? Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: Act(told(context, 'record.show'), kind: ActKind.main, onPressed: show),
                    )
                  : Text(
                      proposal == null
                          // The day stays in one piece where the line breaks.
                          ? by.replaceAll(day, day.replaceAll(' ', '\u00a0'))
                          : told(context, 'proposal.stays'),
                      style: context.type.bodySmall,
                    ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _under(BuildContext context, String words) =>
      Semantics(header: true, child: Text(words, style: context.type.titleSmall));

  /// How far it came, and what may be done about it now. On the signal only where it goes on from here and this reader
  /// may take it there.
  Widget _stands(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final writes = kind == 'selection' ? desk.writes : desk.writesFigures;
    final steps = writes ? stepsOf(context, desk, one) : const <PageAct>[];
    final isWritten = writes && one['may_be_written'] == true;
    final goesOn = writes && listOf(one['next']).any((to) => _onward.contains('$to'));
    final at = _way.indexOf('${one['state']}');
    final acts = [...steps, if (isWritten && kind == 'selection') changeChoice(context, desk, one)];

    return Tile(
      rank: goesOn ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: _under(context, told(context, 'record.stands'))),
            Text(
              sentenceOf(strings, one['state_said']) ?? notKnown(context),
              style: FigureSize.high.words(context),
            ),
            if (at >= 0)
              StageBar(
                steps: [for (final step in _way) told(context, 'phone.stage.$step')],
                at: at,
                isNamedAbove: true,
              ),
            // Where what leads does not name all of them.
            if (kind == 'comparison')
              Pairs([
                (
                  told(context, 'record.companies'),
                  namesOf(context, companies.map((of) => of['id']), calledIn(context, companies)),
                ),
              ]),
            if (kind == 'collaboration')
              for (final said in sentencesOf(strings, one['said']))
                ProseText(said, style: context.type.bodySmall),
            if (acts.isNotEmpty) ActBar(firm: goesOn, first: acts.first, others: acts.sublist(1)),
            if (isWritten && kind != 'selection')
              ProseText(told(context, 'phone.recordsOnTheWeb'), style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  // ─── An order that was kept ───

  /// The proposal as it was made, or the order as it comes out where it was not proposed yet.
  List<Widget> _order(BuildContext context, Json? proposal) {
    final worked = mapOf(one['worked']);
    if (proposal == null) {
      return [
        if (rowsOf(worked['rows']).isEmpty)
          TiedCompanies(companies)
        else ...[
          _under(context, told(context, 'proposal.order')),
          LaidOrder(desk, worked, scope: answer.scope),
        ],
      ];
    }
    final strings = Strings.of(context);
    final called = calledIn(context, [...companies, ...rowsOf(answer.scope['companies'])]);
    final currency = proposal['currency'];
    final sum = Decimal.tryParse('${proposal['available']}');

    return [
      Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _under(context, told(context, 'proposal.title')),
          Text(
            told(context, 'proposal.by', {
              'by': isolated('${proposal['by'] ?? notKnown(context)}'),
              'when': formatsOf(context).dateTime(proposal['at'] as String?),
            }),
            style: context.type.bodySmall,
          ),
        ],
      ),
      if (sum != null)
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(told(context, 'proposal.available'), style: context.type.bodySmall),
            Digits(
              sum,
              currency: '$currency',
              decimals: placesOf(proposal['available']),
              style: FigureSize.lead.style(context),
            ),
          ],
        ),
      RunsOut([
        for (final row in rowsOf(proposal['order']))
          InOrder(
            title: '${row['title']}',
            state: row['state'],
            place: shareOf(row['place']),
            need: double.tryParse('${row['need']}'),
            figure: row['need'] == null
                ? Text(notKnown(context), style: context.type.bodySmall)
                : Digits(
                    Decimal.tryParse('${row['need']}')!,
                    currency: '$currency',
                    decimals: placesOf(row['need']),
                    style: FigureSize.row.style(context),
                  ),
            lines: [
              called(row['company_id']),
              '${told(context, 'laid.score')}: '
                  '${pointsText(strings, row['score']) ?? notKnown(context)}',
            ],
            onTap: desk.tap(context, optionLink(row['option_id'], row['company_id'])),
          ),
      ], available: proposal['available']),
    ];
  }

  /// What is no longer so since it was proposed, sentence by sentence.
  List<String> _since(BuildContext context) {
    final worked = mapOf(one['worked']);
    final proposal = mapOrNull(one['proposal']);
    final order = rowsOf(proposal?['order']);
    // One that was asked for since stands only in the order of now.
    final titles = {
      for (final row in rowsOf(worked['rows']))
        mapOf(row['option'])['id']: mapOf(row['option'])['title'],
      for (final row in order) row['option_id']: row['title'],
    };
    String t(String key, [Map<String, Object?>? args]) => told(context, 'proposal.$key', args);

    return [
      for (final row in rowsOf(proposal?['since']))
        t('since.${row['what']}', {
          'option': isolated('${titles[row['option_id']] ?? told(context, 'laid.elsewhere')}'),
        }),
    ];
  }

  Widget _noLonger(BuildContext context, List<String> since, Cuts? grip) => Tile(
    block: (hues) => hues.amber,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: _under(context, told(context, 'proposal.sinceTitle'))),
          for (final said in since) ProseText(said, style: context.type.titleMedium),
        ],
      ),
    ),
  );

  /// The order as it comes out today, with what belongs to it.
  List<Widget> _afterComparison(BuildContext context) {
    final worked = mapOf(one['worked']);
    final proposal = mapOrNull(one['proposal']);
    String t(String key) => told(context, 'proposal.$key');
    final title = t(proposal == null ? 'order' : 'now');

    return [
      if (rowsOf(worked['rows']).isEmpty)
        Tile(
          title: title,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              Blank(title: told(context, 'capital.nothingToLay'), room: Room.row),
              if (rowsOf(worked['over']) case final over when over.isNotEmpty)
                ProseText(
                  told(context, 'laid.over', {
                    'options': formatsOf(context)
                        .list([for (final it in over) isolated('${it['title']}')]),
                  }),
                ),
            ],
          ),
        )
      else ...[
        if (proposal != null)
          Aside(
            Tile(
              title: title,
              about: t('nowNote'),
              child: LaidOrder(desk, worked, scope: answer.scope),
            ),
          ),
        LaidOptions(desk, worked, scope: answer.scope, isOrderAbove: true),
      ],
    ];
  }

  // ─── What if ───

  bool _isMoved(Json row) =>
      rowsOf(row['options']).isNotEmpty ||
      rowsOf(row['together']).isNotEmpty ||
      listOf(row['left_out_because']).isNotEmpty ||
      (shareOf(row['left_out']) ?? 0) > 0 ||
      row['together_none'] != null;

  /// Whether the cash of each carries what is asked of it. Those it changes come first.
  List<Widget> _carries(BuildContext context) {
    final called = calledIn(context, answer.scope['companies']);
    final all = rowsOf(one['companies_then']);
    final whys = <String, List<Object?>>{};
    for (final row in all) {
      if (CashNow(row).unknown(context) case final why?) {
        (whys[why] ??= []).add(row['company_id']);
      }
    }
    bool isShared(Json row) => (whys[CashNow(row).unknown(context)]?.length ?? 0) > 1;

    return [
      _under(context, told(context, 'scenario.carries')),
      for (final row in [...all.where(_isMoved), ...all.where((row) => !_isMoved(row))])
        CarriesIt(row, name: called(row['company_id']), saysWhy: !isShared(row)),
      // What holds for several is said once, with whom it is about.
      for (final MapEntry(key: why, value: of) in whys.entries)
        if (of.length > 1)
          Text('${namesOf(context, of, called)}\n$why', style: context.type.bodySmall),
    ];
  }

  /// What would be done in each, use by use, and what all of it together does to its cash.
  List<Widget> _afterScenario(BuildContext context) {
    final called = calledIn(context, answer.scope['companies']);

    return [
      for (final row in rowsOf(one['companies_then']).where(_isMoved))
        Tile(
          title: called(row['company_id']),
          about: told(context, 'scenario.done'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.five,
            children: _then(context, row),
          ),
        ),
    ];
  }

  List<Widget> _then(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => told(context, 'scenario.$key', args);

    return [
      for (final it in rowsOf(row['options']))
        if (mapOf(it['option']) case final option)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              EntryRow(
                name: isolated('${option['title']}'),
                about: [
                  formats.facts([
                    // What is over is shown with its state, since nothing of it is in the sum.
                    if (!const {'draft', 'asked'}.contains(option['state']))
                      told(context, 'states.${option['state']}'),
                    told(context, 'project.cases.${it['chosen']}'),
                    if (shareOf(it['later_months']) case final later? when later > 0)
                      toldOf(context, 'scenario.later', later.toInt()),
                  ]),
                ].join('\n'),
                goesOn: desk.tap(context, optionLink(option['id'], row['company_id'])) != null,
                onTap: desk.tap(context, optionLink(option['id'], row['company_id'])),
              ),
              if (mapOrNull(it['figures']) == null)
                ProseText(sentenceOf(strings, it['why_none']) ?? notKnown(context)),
              if (!Metric.from(it['need']).isAvailable)
                ProseText('${t('need')}: ${metricTold(context, it['need'])}'),
              Pairs([
                (t('need'), Figure(Metric.from(it['need']))),
                if (mapOrNull(it['figures']) case final figures?)
                  for (final (key, name, kind) in caseFigures)
                    (
                      told(context, 'project.figures.$name'),
                      Figure(Metric.from(figures[key]), kind: kind),
                    ),
              ]),
              if (!Metric.from(it['need']).isAvailable)
                quietly(context, [metricTold(context, it['need'])]),
              // A figure that is not there says only so: why stands under them, once for all it holds for.
              if (mapOrNull(it['figures']) case final figures?)
                for (final note in figureNotes([
                  for (final (key, name, _) in caseFigures)
                    (told(context, 'project.figures.$name'), Metric.from(figures[key])),
                ], strings))
                  ProseText(
                    note.all ? note.text : '${formats.list(note.labels)}: ${note.text}',
                    style: context.type.bodySmall,
                  ),
            ],
          ),
      for (final all in rowsOf(row['together'])) _all(context, all),
      if (sentencesOf(strings, row['together_none']) case final none when none.isNotEmpty)
        for (final said in none) ProseText(said),
      if (sentencesOf(strings, row['left_out_because']) case final out
          when out.isNotEmpty || (shareOf(row['left_out']) ?? 0) > 0)
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            _under(context, t('leftOut')),
            if (out.isEmpty) Text(formats.count(shareOf(row['left_out']))),
            for (final said in out) ProseText(said),
          ],
        ),
    ];
  }

  /// All of it together in one currency: what is left in the end, and the cash month by month on its way there.
  Widget _all(BuildContext context, Json all) {
    final (need, net) = (Metric.from(all['need']), Metric.from(all['net_cash']));
    final currency = '${all['currency']}';
    final places = need.decimals ?? net.decimals ?? 2;
    String t(String key) => told(context, 'scenario.$key', {'currency': isolated(currency)});
    String amount(Object? value) =>
        value == null ? notKnown(context) : amountTold(context, value, currency, places: places);
    final months = rowsOf(all['months']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        _under(context, t('together')),
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(told(context, 'project.figures.net_cash'), style: context.type.bodySmall),
            Figure(net, size: FigureSize.high),
            quietly(context, [
              for (final note in figureNotes(
                [
                  (told(context, 'project.figures.net_cash'), net),
                  // Why it is missing stands in its own line.
                  if (need.isAvailable) (t('most'), need),
                ],
                Strings.of(context),
                basis: true,
              ))
                note.said(Strings.of(context)),
            ]),
          ],
        ),
        if (!need.isAvailable || months.isEmpty)
          Text('${t('most')}: ${metricTold(context, all['need'])}'),
        if (months.isNotEmpty) ...[
          ProjectCash(
            {
              'currency': currency,
              'cases': {
                'base': {'months': months},
              },
            },
            isWithin: true,
            how: [if (need.isAvailable) '${t('most')}: ${metricTold(context, all['need'])}'],
          ),
          FoldRow(
            name: t('byMonth'),
            figureText: formatsOf(context).count(months.length),
            within: (_) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final month in months)
                  EntryRow(
                    name: monthTold(context, month['month']) ?? t('atStart'),
                    beneath: Pairs([
                      (t('inMonth'), amount(month['cash'])),
                      (t('soFar'), amount(month['cash_so_far'])),
                    ]),
                  ),
              ],
            ),
          ),
        ],
      ],
    );
  }

  // ─── Working together ───

  List<Widget> _together(BuildContext context) {
    final formats = formatsOf(context);
    String t(String key) => told(context, 'together.$key');
    final purpose = typed(content['purpose']);
    final days = [
      for (final key in const ['starts_on', 'review_on', 'ends_on'])
        if (content[key] case final String day) (t(key), formats.date(day) as Object),
    ];

    return [
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          Text(
            '${t('purpose')}: ${told(context, 'about.${content['about']}')}',
            style: context.type.bodySmall,
          ),
          purpose == null
              ? Text(t('notWritten'), style: context.type.bodyMedium)
              : NameText(isolated(purpose), style: context.type.titleMedium),
        ],
      ),
      _under(context, t('sides')),
      GivesAndGets(rowsOf(content['sides']), [
        ...companies,
        ...rowsOf(answer.scope['companies'])
            .where((of) => !companies.any((one) => '${one['id']}' == '${of['id']}')),
      ]),
      if (days.isNotEmpty) Pairs(days),
    ];
  }

  /// What could go wrong, what passes between them, and what the law says of it.
  List<Widget> _afterCollaboration(BuildContext context) {
    final called = calledIn(context, [...companies, ...rowsOf(answer.scope['companies'])]);
    String t(String key, [Map<String, Object?>? args]) => told(context, 'together.$key', args);
    final dealings = rowsOf(content['dealings']);
    final risks = typed(content['risks']);

    return [
      if (risks == null)
        Tile(
          padding: const EdgeInsets.symmetric(horizontal: Space.five, vertical: Space.three),
          child: Text('${t('risks')}: ${t('noRisks')}', style: context.type.bodyMedium),
        )
      else
        Tile(
          block: (hues) => hues.coral,
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                _under(context, t('risks')),
                NameText(isolated(risks), style: context.type.titleMedium),
              ],
            ),
          ),
        ),
      if (dealings.isEmpty)
        Tile(
          padding: const EdgeInsets.symmetric(horizontal: Space.five, vertical: Space.three),
          child: Text('${t('dealings')}: ${t('noDealings')}', style: context.type.bodyMedium),
        )
      else
        RowPanel(
          title: t('dealings'),
          about: t('dealingsNote'),
          children: [
            for (final row in dealings)
              EntryRow(
                lead: const SignMark(Signs.link),
                name: isolated('${row['what']}'),
                about: [
                  t('fromTo', {'from': called(row['from']), 'to': called(row['to'])}),
                  row['amount'] == null
                      ? t('noAmount')
                      : t('each.${row['every']}', {
                          'amount': amountTold(context, row['amount'], row['currency']),
                          'basis': told(context, 'project.bases.${row['basis']}'),
                        }),
                ].join('\n'),
              ),
          ],
        ),
      if (rowsOf(one['between']) case final between when between.isNotEmpty)
        Tile(
          title: t('law'),
          about: t('lawNote'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              for (final row in between)
                LawCard(
                  mapOf(row['standing']),
                  title: t('betweenTwo', {
                    'one': called(row['one']),
                    'other': called(row['other']),
                  }),
                  opens: (link) => desk.tap(context, link),
                ),
            ],
          ),
        ),
    ];
  }

  // ─── How it was before ───

  Widget _versions(BuildContext context, List<Json> rows) {
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => told(context, 'versions.$key', args);

    return FoldRow(
      name: t('title'),
      figureText: formats.count(rows.length),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final row in rows)
            EntryRow(
              name: t('is', {'n': formats.count(shareOf(row['version']))}),
              state: NewsMark(sentenceOf(Strings.of(context), row['state_said']) ?? ''),
              about: [
                if (row['name'] != one['name']) t('called', {'name': isolated('${row['name']}')}),
                row['by'] == null
                    ? formats.dateTime(row['at'] as String?)
                    : t('by', {
                        'by': isolated('${row['by']}'),
                        'when': formats.dateTime(row['at'] as String?),
                      }),
              ].join('\n'),
              beneath: typed(row['because']) == null ? null : QuoteText('${row['because']}'),
            ),
        ],
      ),
    );
  }
}

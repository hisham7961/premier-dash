/// What was written about several companies, and one record of it. A record is there for whoever holds every
/// company in it, and for nobody else.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/compare.dart';
import '../parts/figures.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import '../strategy_page.dart';
import 'group_forms.dart';
import 'group_frame.dart';
import 'group_words.dart';
import 'laid_options.dart';

const _kinds = ['selection', 'comparison', 'scenario', 'collaboration'];

class PortfolioRecordsScreen extends StatefulWidget {
  const PortfolioRecordsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<PortfolioRecordsScreen> createState() => _PortfolioRecordsScreenState();
}

class _PortfolioRecordsScreenState extends State<PortfolioRecordsScreen> {
  /// It opens on those in use, and says so.
  late bool _withAside = widget.at['set_aside'] == '1';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.portfolioRecords',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) => [
      GroupBody(
        auth: widget.auth,
        filters: widget.filters,
        subject: subject,
        current: 'portfolioRecords',
        saysWho: false,
        parts: (context, desk) => [
          CenterList(
            key: ValueKey(_withAside),
            title: '',
            called: told(context, _withAside ? 'records.withAside' : 'records.inUse'),
            scope: [
              Segments<bool>(
                choices: [
                  (false, told(context, 'records.inUse')),
                  (true, told(context, 'records.withAside')),
                ],
                chosen: _withAside,
                onChoose: (withAside) => setState(() => _withAside = withAside),
              ),
            ],
            filters: [
              FormAsk.choice('kind', told(context, 'records.kind'), [
                for (final one in _kinds) (one, told(context, 'kinds.$one'), null),
              ]),
            ],
            start: widget.at,
            ask: (filters, page) => desk.heard(
              () => desk.repository.records({...filters, if (_withAside) 'set_aside': '1'}, page),
            )(),
            opening: _withAside
                ? null
                : Opening.beside(
                    said: told(context, 'records.inUse'),
                    whole: (filters) => desk.heard(
                      () => desk.repository.records({...filters, 'set_aside': '1'}, 1),
                    )(),
                    lead: () => setState(() => _withAside = true),
                  ),
            row: (one) => _row(context, desk, one),
            leads: (context, rows, about) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                ChangedLast(desk, rows.first),
                about.line(above: 1),
                if (rows.length > 1)
                  RowPanel(children: [for (final one in rows.skip(1)) _row(context, desk, one)]),
              ],
            ),
            none: (_, {required isNarrowed}) => told(
              context,
              isNarrowed
                  ? 'records.noneFound'
                  : _withAside
                  ? 'records.none'
                  : 'phone.noneInUse',
            ),
            notes: (_) => [
              told(context, 'records.whoSees'),
              if (desk.writesFigures) told(context, 'phone.recordsOnTheWeb'),
            ],
          ),
          InViewLine(desk),
          if (desk.mayKeepChoice)
            if (keepChoice(context, desk) case final keep)
              RowPanel(
                children: [
                  EntryRow(
                    lead: const SignMark(Signs.bookmark),
                    name: keep.label,
                    goesOn: true,
                    onTap: () => unawaited(keep.form!(context)),
                  ),
                ],
              ),
        ],
      ),
    ],
  );

  /// Its kind under its name, and whose it is only where that is not everybody in view.
  Widget _row(BuildContext context, GroupDesk desk, Json one) {
    final companies = rowsOf(one['companies']);
    final inView = {for (final of in desk.companies) '${of['id']}'};
    final isOfAll =
        inView.length == companies.length &&
        companies.every((of) => inView.contains('${of['id']}'));

    return EntryRow(
      lead: SignMark(signOfKind(one['kind'])),
      name: isolated('${one['name']}'),
      state: NewsMark(sentenceOf(Strings.of(context), one['state_said']) ?? ''),
      about: [
        told(context, 'kinds.${one['kind']}'),
        if (!isOfAll)
          namesOf(context, companies.map((of) => of['id']), calledIn(context, companies)),
      ].join('\n'),
      figureText: formatsOf(context).dayInList(one['changed_at'] as String?),
      goesOn: true,
      onTap: desk.tap(context, '/strategy/portfolio/records/${one['id']}'),
    );
  }
}

/// What a record of several companies is, as a sign.
IconData signOfKind(Object? kind) => switch (kind) {
  'comparison' => Signs.rows,
  'scenario' => Signs.insight,
  'collaboration' => Signs.link,
  _ => Signs.bookmark,
};

/// The record that was changed last: its name, where it stands, and the companies it ties together.
class ChangedLast extends StatelessWidget {
  const ChangedLast(this.desk, this.one, {super.key});

  final GroupDesk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final open = desk.tap(context, '/strategy/portfolio/records/${one['id']}');
    final name = '${one['name']}';

    return Tile(
      rank: Rank.lead,
      title: told(context, 'kinds.${one['kind']}'),
      about: told(context, 'records.changed', {
        'day': formatsOf(context).date(one['changed_at'] as String?),
      }),
      onOpen: open == null ? null : (_) => open(),
      openSays: name,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            NameText(isolated(name), style: FigureSize.high.words(context)),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: NewsMark(sentenceOf(Strings.of(context), one['state_said']) ?? ''),
            ),
            TiedCompanies(rowsOf(one['companies'])),
          ],
        ),
      ),
    );
  }
}

/// The companies of one record on one thread, each by its letter with its name under it.
class TiedCompanies extends StatelessWidget {
  const TiedCompanies(this.companies, {super.key});

  final List<Json> companies;

  @override
  Widget build(BuildContext context) {
    final called = calledIn(context, companies);

    return InHue(
      (hues) => hues.teal,
      child: Builder(
        builder: (context) {
          final hue = InHue.of(context);
          Widget thread({required bool isThere}) => Expanded(
            child: isThere ? Container(height: 3, color: hue.hue) : const SizedBox(height: 3),
          );

          return Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final (index, one) in companies.indexed)
                Expanded(
                  child: Column(
                    spacing: Space.two,
                    children: [
                      Row(
                        children: [
                          thread(isThere: index > 0),
                          ExcludeSemantics(
                            child: WhoseMark(
                              nameOf(Strings.of(context), one) ?? '',
                              colour: hue.hue,
                              size: 48,
                            ),
                          ),
                          thread(isThere: index < companies.length - 1),
                        ],
                      ),
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: Space.one),
                        child: Text(
                          called(one['id']),
                          textAlign: TextAlign.center,
                          style: context.type.bodySmall,
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}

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

class _Record extends StatelessWidget {
  const _Record(this.desk, this.answer);

  final GroupDesk desk;
  final Json answer;

  Json get one => mapOf(answer['data']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final companies = rowsOf(one['companies']);
    final kind = one['kind'];
    final writes = kind == 'selection' ? desk.writes : desk.writesFigures;
    final steps = writes ? stepsOf(context, desk, one) : const <PageAct>[];
    final isWritten = writes && one['may_be_written'] == true;
    final show = desk.tap(
      context,
      '/strategy/portfolio?entities=${companies.map((of) => of['id']).join(',')}',
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              Semantics(
                header: true,
                child: Text(
                  isolated('${one['name']}'),
                  style: Theme.of(context).textTheme.titleLarge,
                ),
              ),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: StandsChip(sentenceOf(strings, one['state_said']) ?? '', one['state']),
              ),
              FactRow(told(context, 'record.kind'), value: told(context, 'kinds.$kind')),
              FactRow(
                told(context, 'record.companies'),
                value: namesOf(
                  context,
                  companies.map((of) => of['id']),
                  calledIn(context, companies),
                ),
              ),
              if (mapOf(one['content'])['note'] case final String note when note.isNotEmpty)
                FactRow(told(context, 'record.note'), value: isolated(note)),
              FactRow(
                told(context, 'record.written'),
                value: told(context, 'record.by', {
                  'by': isolated('${one['written_by'] ?? notKnown(context)}'),
                  'day': formats.date(one['written_at'] as String?),
                }),
              ),
              if (steps.isNotEmpty) ActBar(first: steps.first, others: steps.sublist(1)),
              if (isWritten && kind == 'selection')
                ActBar(firm: false, first: changeChoice(context, desk, one)),
              if (isWritten && kind != 'selection')
                ProseText(
                  told(context, 'phone.recordsOnTheWeb'),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              if (show != null) LinkLine(told(context, 'record.show'), show),
            ],
          ),
        ),
        ...switch (kind) {
          'comparison' => _comparison(context),
          'scenario' => _scenario(context),
          'collaboration' => _collaboration(context),
          _ => const <Widget>[],
        },
        AsyncSection<List<Json>>(
          load: () => desk.repository.versions(one['id'] as int),
          panel: true,
          builder: (context, rows) => _versions(context, rows),
        ),
      ],
    );
  }

  // ─── An order that was kept ───

  /// The proposal as it was made, what is no longer so since, and the order as it comes out now.
  List<Widget> _comparison(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final called = calledIn(context, answer.scope['companies']);
    final (worked, proposal) = (mapOf(one['worked']), mapOrNull(one['proposal']));
    final order = rowsOf(proposal?['order']);
    // One that was asked for since stands only in the order of now.
    final titles = {
      for (final row in rowsOf(worked['rows']))
        mapOf(row['option'])['id']: mapOf(row['option'])['title'],
      for (final row in order) row['option_id']: row['title'],
    };
    String money(Object? value) =>
        value == null ? notKnown(context) : amountTold(context, value, proposal!['currency']);
    String t(String key, [Map<String, Object?>? args]) => told(context, 'proposal.$key', args);
    final since = [
      for (final row in rowsOf(proposal?['since']))
        t('since.${row['what']}', {
          'option': isolated('${titles[row['option_id']] ?? told(context, 'laid.elsewhere')}'),
        }),
    ];

    return [
      if (proposal != null)
        RowsCard(
          title: t('title'),
          note: t('by', {
            'by': isolated('${proposal['by'] ?? notKnown(context)}'),
            'when': formats.dateTime(proposal['at'] as String?),
          }),
          head: [
            if (since.isNotEmpty) SaidLines(since, title: t('sinceTitle'), isInTheWay: true),
            if (proposal['available'] != null)
              FactRow(t('available'), value: money(proposal['available'])),
          ],
          rows: [
            for (final row in order)
              RowTile(
                title: isolated('${row['title']}'),
                company: called(row['company_id']),
                figure: Text(money(row['need'])),
                chips: [
                  StateChip(
                    placeTold(context, row['state'], proposal['available']),
                    signalOfPlace(row['state']),
                  ),
                  if (shareOf(row['place']) case final place?)
                    StatusChip(told(context, 'phone.place', {'n': formats.count(place)})),
                ],
                lines: [
                  '${told(context, 'laid.score')}: '
                      '${pointsText(strings, row['score']) ?? notKnown(context)}',
                ],
                onTap: desk.tap(context, optionLink(row['option_id'], row['company_id'])),
              ),
          ],
          foot: [
            SaidLines([t('stays'), t('amongThem')], isQuiet: true),
          ],
        ),
      GroupPart(
        title: t(proposal == null ? 'order' : 'now'),
        note: proposal == null ? null : t('nowNote'),
        children: [
          if (rowsOf(worked['rows']).isEmpty) ...[
            NothingYet(told(context, 'capital.nothingToLay')),
            SaidLines([
              if (rowsOf(worked['over']) case final over when over.isNotEmpty)
                told(context, 'laid.over', {
                  'options': formats.list([for (final it in over) isolated('${it['title']}')]),
                }),
            ]),
          ] else
            LaidOptions(desk, worked, scope: answer.scope),
        ],
      ),
    ];
  }

  // ─── What if ───

  /// What a choice of options would mean, company by company. Nothing of one is added to another.
  List<Widget> _scenario(BuildContext context) {
    final called = calledIn(context, answer.scope['companies']);

    return [
      SaidLines(one['said']),
      for (final row in rowsOf(one['companies_then']))
        GroupPart(title: called(row['company_id']), children: _then(context, row)),
    ];
  }

  List<Widget> _then(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => told(context, 'scenario.$key', args);
    final now = mapOf(row['cash_now']);
    final cash = now['state'] == 'told' ? mapOrNull(now['figure']) : null;
    final day = mapOf(cash?['days'])['end'];
    final parts = rowsOf(cash?['parts']);
    final options = rowsOf(row['options']);
    final cashOn = day is String ? t('cashOn', {'day': formats.date(day)}) : t('cash');

    return [
      SectionCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 6,
          children: [
            if (cash == null) ...[
              ProseText(t('cash'), style: Theme.of(context).textTheme.bodySmall),
              ProseText(sentenceOf(strings, now['said']) ?? notKnown(context)),
            ] else if (parts.isEmpty)
              CenterFigure(label: cashOn, figure: {'kind': 'money', 'metric': cash['metric']})
            else ...[
              ProseText(cashOn, style: Theme.of(context).textTheme.bodySmall),
              // Two accounts stay two amounts.
              for (final part in parts)
                CenterFigure(
                  label: isolated('${part['name'] ?? ''}'),
                  figure: {'kind': 'money', 'metric': part['metric']},
                ),
            ],
          ],
        ),
      ),
      if (options.isEmpty) NothingYet(t('nothing')),
      if (options.isNotEmpty)
        CompareCards(
          items: [
            for (final it in options)
              Compared(
                title: '${mapOf(it['option'])['title']}',
                subtitle: formats.facts([
                  // What is over is shown with its state, since nothing of it is in the sum.
                  if (!const {'draft', 'asked'}.contains(mapOf(it['option'])['state']))
                    told(context, 'states.${mapOf(it['option'])['state']}'),
                  told(context, 'project.cases.${it['chosen']}'),
                  if (shareOf(it['later_months']) case final later? when later > 0)
                    toldOf(context, 'scenario.later', later.toInt()),
                ]),
                onTap: desk.tap(context, optionLink(mapOf(it['option'])['id'], row['company_id'])),
                lines: [
                  ComparedLine(t('need'), value: MetricText(Metric.from(it['need']), strong: true)),
                  if (mapOrNull(it['figures']) case final figures?)
                    for (final (key, name, kind) in caseFigures)
                      ComparedLine(
                        told(context, 'project.figures.$name'),
                        value: MetricText(Metric.from(figures[key]), kind: kind, strong: true),
                      ),
                ],
                note: SaidLines([
                  if (mapOrNull(it['figures']) == null)
                    sentenceOf(strings, it['why_none']) ?? notKnown(context),
                  if (!Metric.from(it['need']).isAvailable) metricTold(context, it['need']),
                ], isQuiet: true),
              ),
          ],
        ),
      for (final all in rowsOf(row['together'])) _together(context, all),
      SaidLines(row['together_none']),
      SaidLines(row['left_out_because'], title: t('leftOut')),
      if ((shareOf(row['left_out']) ?? 0) > 0 && listOf(row['left_out_because']).isEmpty)
        ProseText('${t('leftOut')}: ${formats.count(shareOf(row['left_out']))}'),
    ];
  }

  Widget _together(BuildContext context, Json all) {
    final (need, net) = (Metric.from(all['need']), Metric.from(all['net_cash']));
    final currency = '${all['currency']}';
    final places = need.decimals ?? net.decimals ?? 2;
    String t(String key) => told(context, 'scenario.$key', {'currency': isolated(currency)});
    String amount(Object? value) =>
        value == null ? notKnown(context) : amountTold(context, value, currency, places: places);

    return SectionCard(
      title: t('together'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          CenterFigure(label: t('most'), figure: {'kind': 'money', 'metric': all['need']}),
          CenterFigure(
            label: told(context, 'project.figures.net_cash'),
            figure: {'kind': 'money', 'metric': all['net_cash']},
          ),
          Folded(
            bare: true,
            title: t('byMonth'),
            children: [
              for (final month in rowsOf(all['months']))
                RowTile(
                  title: monthTold(context, month['month']) ?? t('atStart'),
                  children: [
                    FactRow(t('inMonth'), value: amount(month['cash'])),
                    FactRow(t('soFar'), value: amount(month['cash_so_far'])),
                  ],
                ),
            ],
          ),
        ],
      ),
    );
  }

  // ─── Working together ───

  /// What each gives and gets, the dealings between them, and what the law says between each two.
  List<Widget> _collaboration(BuildContext context) {
    final formats = formatsOf(context);
    final content = mapOf(one['content']);
    final called = calledIn(context, [
      ...rowsOf(answer.scope['companies']),
      ...rowsOf(one['companies']),
    ]);
    String t(String key, [Map<String, Object?>? args]) => told(context, 'together.$key', args);
    String written(Object? words) => typed(words) == null ? t('notWritten') : isolated('$words');
    final dealings = rowsOf(content['dealings']);

    return [
      SectionCard(
        title: t('title'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            SaidLines(one['said'], isQuiet: true),
            FactRow(t('about'), value: told(context, 'about.${content['about']}')),
            FactRow(t('purpose'), value: written(content['purpose'])),
            FactRow(
              t('risks'),
              value: typed(content['risks']) == null
                  ? t('noRisks')
                  : isolated('${content['risks']}'),
            ),
            for (final key in const ['starts_on', 'ends_on', 'review_on'])
              if (content[key] case final String day) FactRow(t(key), value: formats.date(day)),
          ],
        ),
      ),
      GroupPart(
        title: t('sides'),
        children: [
          CompareCards(
            items: [
              for (final side in rowsOf(content['sides']))
                Compared(
                  title: called(side['company_id']),
                  lines: [
                    for (final key in const ['gives', 'gets'])
                      ComparedLine(t(key), value: ProseText(written(side[key]))),
                  ],
                ),
            ],
          ),
        ],
      ),
      RowsCard(
        title: t('dealings'),
        note: dealings.isEmpty ? null : t('dealingsNote'),
        empty: t('noDealings'),
        rows: [
          for (final row in dealings)
            RowTile(
              title: isolated('${row['what']}'),
              lines: [
                t('fromTo', {'from': called(row['from']), 'to': called(row['to'])}),
                row['amount'] == null
                    ? t('noAmount')
                    : t('each.${row['every']}', {
                        'amount': amountTold(context, row['amount'], row['currency']),
                        'basis': told(context, 'project.bases.${row['basis']}'),
                      }),
              ],
            ),
        ],
      ),
      GroupPart(
        title: t('law'),
        note: t('lawNote'),
        children: [
          for (final row in rowsOf(one['between']))
            LawCard(
              mapOf(row['standing']),
              title: t('betweenTwo', {'one': called(row['one']), 'other': called(row['other'])}),
              opens: (link) => desk.tap(context, link),
            ),
        ],
      ),
    ];
  }

  // ─── How it was before ───

  Widget _versions(BuildContext context, List<Json> rows) {
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => told(context, 'versions.$key', args);

    return RowsCard(
      title: t('title'),
      most: 5,
      rows: [
        for (final row in rows)
          RowTile(
            title: t('is', {'n': formats.count(shareOf(row['version']))}),
            chips: [
              StandsChip(sentenceOf(Strings.of(context), row['state_said']) ?? '', row['state']),
            ],
            lines: [
              if (row['name'] != one['name']) t('called', {'name': isolated('${row['name']}')}),
              row['by'] == null
                  ? formats.dateTime(row['at'] as String?)
                  : t('by', {
                      'by': isolated('${row['by']}'),
                      'when': formats.dateTime(row['at'] as String?),
                    }),
            ],
            children: [
              if (row['because'] case final String why when why.isNotEmpty) QuoteText(why),
            ],
          ),
      ],
    );
  }
}

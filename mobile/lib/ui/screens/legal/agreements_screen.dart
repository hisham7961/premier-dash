/// What related parties agreed: loans, shared costs, fees, royalties and dividends, and whether the
/// file behind each is complete.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'agreement_acts.dart';
import 'agreement_screen.dart';
import 'dated_records.dart';
import 'each_company.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show Rights;
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedList;

class AgreementsScreen extends StatelessWidget {
  const AgreementsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.crossBorder,
    page: 'legal.agreements',
    title: Strings.of(context)('legal.crossBorder.tabs.agreements'),
    auth: auth,
    filters: filters,
    entity: true,
    several: true,
    follows: const {ViewPart.form},
    regions: (context, subject) {
      final desk = deskOf(subject, auth, filters);
      final agreements = CrossBorderRepository(auth.api, desk.listed).agreements;

      return [
        AsyncSection<Json>(
          load: () => agreements(subject.view),
          panel: true,
          rows: 5,
          builder: (context, answer) => _Agreements(
            answer,
            desk: desk,
            page: (page) => agreements({...subject.view, 'page': page}),
          ),
        ),
      ];
    },
  );
}

class _Agreements extends StatelessWidget {
  const _Agreements(this.answer, {required this.desk, required this.page});

  final Json answer;
  final Desk desk;

  /// A further page of them, where they are of several companies. One company's come all at once.
  final Future<Json> Function(int page) page;

  AuthController get auth => desk.auth;

  Future<void> _open(BuildContext context, Json one) async {
    await desk.openUnder(
      context,
      one,
      (desk) => AgreementScreen(
        auth: desk.auth,
        filters: desk.filters,
        entity: desk.entityId,
        id: idOf(one['id']),
      ),
      title: Strings.of(context)('legal.crossBorder.tabs.agreements'),
    );
    if (context.mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) => desk.every ? _ofEvery(context) : _ofOne(context);

  Widget _ofEvery(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    String said(String key) => strings('legal.crossBorder.agreement.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        EachCompany(
          meta,
          desk: desk,
          figures: [
            (label: said('lead'), count: (counts) => counts['to_review'], tone: Urgency.warning),
            (label: said('list'), count: (counts) => counts['count'], tone: null),
          ],
        ),
        PagedList(
          title: said('list'),
          first: answer,
          page: page,
          row: (one) => _row(context, one),
          none: said('none'),
          notes: _beside(strings, meta),
        ),
      ],
    );
  }

  Widget _ofOne(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final agreements = rowsOf(answer['data']);
    final mayWrite = auth.may('legal.manage_obligations');
    // The one with most missing is what is put right first.
    final first = agreements
        .where((one) => listOf(one['missing']).isNotEmpty)
        .fold<Json?>(
          null,
          (most, one) =>
              most == null || listOf(one['missing']).length > listOf(most['missing']).length
              ? one
              : most,
        );
    final others = [
      for (final one in agreements)
        if (one != first) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        HeldTogether(
          above: (grip) => _Lacking(
            agreements,
            count: meta['to_review'],
            notes: _beside(strings, meta),
            grip: grip,
            act: mayWrite
                ? AgreementActs(
                    context,
                    auth,
                    desk.entityId,
                  ).record(desk.entity['functional_currency'])
                : null,
          ),
          below: first == null ? null : (grip) => _first(context, first, mayWrite, grip),
        ),
        if (others.isNotEmpty)
          RowPanel(
            title: strings(
              first == null
                  ? 'legal.crossBorder.agreement.list'
                  : 'legal.crossBorder.agreement.others',
            ),
            children: [for (final one in others) _row(context, one)],
          ),
      ],
    );
  }

  /// The one that lacks most, with the way to give it what it lacks.
  Widget _first(BuildContext context, Json one, bool mayWrite, Cuts? grip) {
    final strings = Strings.of(context);
    final periods = FilingPeriod.around(Formats.toBusiness(DateTime.now()));

    return HeldPart(
      grip: grip,
      rank: mayWrite ? Rank.signal : Rank.usual,
      title: strings('legal.crossBorder.agreement.lacksMost'),
      children: [
        _row(context, one),
        if (mayWrite)
          ActRow([
            AgreementActs(
              context,
              auth,
              desk.entityId,
            ).attach(one, desk.filters.legal.periodIn(periods), primary: true),
          ], done: (_) => SectionedPage.refresh(context)),
      ],
    );
  }

  /// What is not shown of them, and what the list stands on.
  static List<String> _beside(Strings strings, Json meta) => [
    if (meta['names_withheld'] == true) strings('legal.shared.namesWithheld'),
    if (meta['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
    ?inLanguage(strings, meta['note'], meta['note_ar']),
  ];

  /// An agreement: with whom and on what terms, and what it lacks.
  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final missing = listOf(one['missing']);
    final terms = [for (final term in termsOf(strings, one['terms']).take(2)) term.value];

    return EntryRow(
      name: agreementName(strings, one),
      about: [
        ?desk.whose(strings, one),
        together(strings, [
          if (one['title_withheld'] != true)
            strings('legal.crossBorder.agreement.kind.${one['kind']}'),
          agreementParty(strings, one),
        ]),
        together(strings, [
          strings('legal.crossBorder.agreement.side.${one['our_side']}'),
          for (final term in terms) amidLine(term),
          amidLine(periodOf(context, one)),
        ]),
      ].join('\n'),
      state: missing.isEmpty && one['status'] == 'documented'
          ? null
          : NewsMark(
              missing.isEmpty
                  ? strings('legal.crossBorder.agreement.status.${one['status']}')
                  : '${strings('legal.crossBorder.agreement.notOnFile')}: ${together(strings, [for (final (index, purpose) in missing.indexed) index == 0 ? _purpose(strings, purpose) : amidLine(_purpose(strings, purpose))])}',
              news: News.watch,
            ),
      goesOn: true,
      onTap: () => _open(context, one),
    );
  }
}

String _purpose(Strings strings, Object? purpose) =>
    strings('legal.crossBorder.agreement.purpose.$purpose');

/// How many of the agreements lack something, and each thing that is lacking by how many lack it.
class _Lacking extends StatelessWidget {
  const _Lacking(
    this.agreements, {
    required this.count,
    required this.notes,
    required this.act,
    this.grip,
  });

  final List<Json> agreements;
  final Object? count;
  final List<String> notes;
  final RecordAct? act;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.agreement.$key');
    final lacking = <String, int>{};
    for (final one in agreements) {
      for (final purpose in listOf(one['missing'])) {
        lacking.update('$purpose', (many) => many + 1, ifAbsent: () => 1);
      }
    }
    final most = lacking.entries.toList()..sort((a, b) => b.value.compareTo(a.value));

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(said('lead')),
            if (agreements.isEmpty)
              Text(
                said('none'),
                style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.four, height: 1.4),
              )
            else ...[
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Figure(counted(count), kind: MetricKind.count, size: FigureSize.lead),
                  ProseText(
                    strings.plural('legal.crossBorder.agreement.outOf', agreements.length),
                    style: context.type.bodyMedium,
                  ),
                ],
              ),
              if (most.isNotEmpty)
                InHue(
                  (hues) => hues.amber,
                  child: Bars(
                    [
                      for (final one in most)
                        Bar(_purpose(strings, one.key), Decimal.tryParse('${one.value}')),
                    ],
                    most: agreements.length.toDouble(),
                    measure: const Measure(decimals: 0),
                  ),
                ),
            ],
            for (final note
                in act == null && notes.isNotEmpty ? notes.take(notes.length - 1) : notes)
              ProseText(note, style: context.type.bodySmall),
            AboveGrip(
              grip,
              child: act == null
                  ? notes.isEmpty
                        ? null
                        : ProseText(notes.last, style: context.type.bodySmall)
                  : ActRow([act], done: (_) => SectionedPage.refresh(context)),
            ),
          ],
        ),
      ),
    );
  }
}

/// Whom it was made with. A cost can be shared among several, and then it is with none of them.
String agreementParty(Strings strings, Json one) => one['party'] == null
    ? strings('legal.crossBorder.agreement.nobody')
    : partyName(strings, one['party']);

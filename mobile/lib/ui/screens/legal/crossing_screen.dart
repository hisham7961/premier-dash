/// One supply, or one kind of supply or transfer: which way it went, drawn as its two ways, the step it waits for, and
/// what the approved rules make of it.
///
/// What the books say and what a person recorded are told apart. A blank is unknown, and the page
/// never fills one in from an address.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/legal_industries.dart' show appliesSignal;
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../record_detail_screens.dart';
import 'act_sheet.dart';
import 'answer_pieces.dart';
import 'area_pieces.dart' show LeadsOn, SmallWords, gripped;
import 'border_gate.dart';
import 'dated_records.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'product_case_parts.dart' show NoneYet;
import 'product_pieces.dart' show newsOfSignal;
import 'supply_acts.dart';

class CrossingScreen extends StatelessWidget {
  const CrossingScreen({
    super.key,
    required this.auth,
    required this.entity,
    required this.about,
    required this.id,
  });

  final AuthController auth;
  final int entity;

  /// `documents`, or `classes` for what repeats without a document of its own.
  final String about;
  final int id;

  CrossBorderRepository get _api => CrossBorderRepository(auth.api, entity);

  Future<Json> _load() async {
    final answer = await _api.crossing(about, id);

    return {...mapOf(answer['data']), 'meta': answer['meta']};
  }

  /// A kind that is corrected gets a new number, and what is known under the old one is history.
  Widget _describe(SupplyActs acts, Json supply) => about == 'documents'
      ? acts.describe(supply)
      : acts.describeClass({
          ...mapOf(supply['description']),
          'transaction_class': supply['title'],
          'record_kind': supply['record_kind'],
        });

  /// The one step it waits for, in the order they have to be taken: say what moved, fill what is missing, check it against
  /// a paper, put the rules to it. Null once none is left.
  ///
  /// What has been checked against a paper may be said while something is still missing.
  ({String says, RecordAct act, String? also, RecordAct? other})? _next(
    BuildContext context,
    Json supply,
  ) {
    final strings = Strings.of(context);
    final acts = SupplyActs(context, auth, entity);
    final description = mapOrNull(supply['description']);
    String said(String key) => strings('legal.crossBorder.supply.$key');

    if (description == null) {
      return (
        says: said('listNote'),
        act: RecordAct.asking(said('describe'), () => _describe(acts, supply), primary: true),
        also: null,
        other: null,
      );
    }
    final isChecked = description['is_confirmed'] == true;
    RecordAct confirm({bool leads = false}) => RecordAct.asking(
      said('confirm'),
      acts.confirm(description, about: _named(strings, supply)).sheet!,
      primary: leads,
      quiet: !leads,
    );
    if (missingText(strings, supply['missing']) case final missing?) {
      return (
        says: missing,
        act: RecordAct.asking(said('correct'), () => _describe(acts, supply), primary: true),
        also: isChecked ? null : said('notConfirmed'),
        other: isChecked ? null : confirm(),
      );
    }
    if (!isChecked) {
      return (
        says: said('notConfirmed'),
        act: confirm(leads: true),
        also: null,
        // Whoever reads it against the document finds it right or puts it right.
        other: _correct(context, supply),
      );
    }

    return listOf(supply['answers']).isEmpty
        ? (
            says: strings('legal.crossBorder.answer.notAsked'),
            act: _ask(context, supply, primary: true),
            also: null,
            other: _correct(context, supply),
          )
        : null;
  }

  RecordAct _correct(BuildContext context, Json supply) => RecordAct.asking(
    Strings.of(context)('legal.crossBorder.supply.correct'),
    () => _describe(SupplyActs(context, auth, entity), supply),
    quiet: true,
  );

  RecordAct _ask(BuildContext context, Json supply, {bool primary = false}) => RecordAct(
    Strings.of(context)(
      listOf(supply['answers']).isEmpty
          ? 'legal.crossBorder.answer.ask'
          : 'legal.crossBorder.answer.askAgain',
    ),
    () async {
      await _api.ask(about, id);

      return true;
    },
    primary: primary,
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.crossBorder.title'),
      load: _load,
      words: () async => true,
      notFound: (
        title: strings('legal.crossBorder.supply.missingTitle'),
        body: strings('legal.crossBorder.supply.missingBody'),
      ),
      open: (id) => CrossingScreen(auth: auth, entity: entity, about: about, id: id),
      hasSides: true,
      regions: (context, supply, _) => _regions(context, supply),
    );
  }

  List<Widget> _regions(BuildContext context, Json supply) {
    final strings = Strings.of(context);
    final mayWrite = auth.may('legal.manage_obligations');
    final acts = SupplyActs(context, auth, entity);
    final description = mapOrNull(supply['description']);
    final answers = rowsOf(supply['answers']);
    final duties = rowsOf(supply['obligations']);
    final next = _next(context, supply);
    String said(String key) => strings('legal.crossBorder.supply.$key');

    return [
      ...gripped(
        context,
        above: (grip) => _lead(context, supply, grip),
        below: next == null
            ? null
            : (grip) => Tile(
                rank: mayWrite ? Rank.signal : Rank.usual,
                grip: grip,
                child: Builder(
                  builder: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      BesideGrip(grip, child: Headline(strings('legal.products.recalls.moveTo'))),
                      ProseText(next.says, style: context.type.titleMedium),
                      if (next.also case final also?) SmallWords([also]),
                      if (mayWrite) ActRow([next.act, next.other], fill: true),
                    ],
                  ),
                ),
              ),
        beneath: [
          // What a model suggested waits for a person, before anything that is only read.
          if (rowsOf(supply['proposals']) case final proposals when proposals.isNotEmpty)
            RowPanel(
              title: said('proposals'),
              about: said('proposalsNote'),
              children: [
                for (final one in proposals)
                  EntryRow(
                    name: _summed(strings, one),
                    about: together(strings, [
                      periodOf(context, one),
                      if (one['source_note'] != null) named(one['source_note']),
                    ]),
                    beneath: mayWrite
                        ? ActRow([
                            acts.confirm(one, proposed: true, about: _named(strings, supply)),
                            acts.refuse(one, about: _named(strings, supply)),
                          ])
                        : null,
                  ),
              ],
            ),
          RowPanel(
            title: said('says'),
            foot: mayWrite && (answers.isNotEmpty || description?['is_confirmed'] != true)
                ? ActRow([_ask(context, supply), if (next == null) _correct(context, supply)])
                : null,
            children: [
              for (final question in listOf(supply['questions']))
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: Space.two),
                  child: AnswerRow(
                    isBare: true,
                    question: '$question',
                    answer: answers.where((one) => one['question'] == question).firstOrNull,
                  ),
                ),
              SmallWords([
                inLanguage(
                  strings,
                  mapOf(supply['meta'])['note'],
                  mapOf(supply['meta'])['note_ar'],
                ),
              ]),
            ],
          ),
          if (duties.isEmpty)
            NoneYet(said('duties'), said('noDuties'))
          else
            RowPanel(
              title: said('duties'),
              children: [for (final duty in duties) _duty(context, duty)],
            ),
          if (rowsOf(supply['products']) case final products when products.isNotEmpty)
            RowPanel(
              title: said('products'),
              children: [
                for (final product in products)
                  _product(context, product, mayWrite ? acts.classify(product) : null),
              ],
            ),
          if (rowsOf(supply['earlier']) case final earlier when earlier.isNotEmpty)
            FoldedParts([
              (
                title: said('earlier'),
                said: recorded(strings, earlier.length),
                children: [
                  for (final one in earlier)
                    EntryRow(
                      name: _summed(strings, one),
                      about: together(strings, [
                        provenanceOf(strings, one).words,
                        amidLine(periodOf(context, one)),
                        if (one['source_note'] != null) named(one['source_note']),
                      ]),
                    ),
                ],
              ),
            ]),
        ],
      ),
    ];
  }

  /// What it is, which way it went, and the two ways themselves: of what moved, and whose it was.
  Widget _lead(BuildContext context, Json supply, Cuts? grip) {
    final strings = Strings.of(context);
    final document = mapOrNull(supply['document']);
    final values = {for (final one in rowsOf(supply['values'])) '${one['field']}': one};
    final isData = supply['record_kind'] == 'data_transfer';
    final isSettled = supply['direction'] != 'undetermined';
    String said(String key) => strings('legal.crossBorder.supply.$key');
    String field(String name) => strings('legal.crossBorder.field.$name');
    bool isByPeople(String name) => mapOf(values[name]?['source'])['table'] == 'cross_border_facts';
    String? value(String name) => recordedText(strings, name, values[name]?['value']);
    WayEnd end(String name) =>
        (place: value(name), role: field(name), isByPeople: isByPeople(name));
    final whose = isData ? null : value('customer_is_a_business');
    final drawn = [
      for (final name in const [
        'dispatch_country',
        'destination_country',
        'supplier_country',
        'customer_country',
        'supply_kind',
        'data_category',
      ])
        if (value(name) != null) isByPeople(name),
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Semantics(
                  header: true,
                  child: NameText(_named(strings, supply), style: context.type.titleMedium),
                ),
                if (document != null)
                  SmallWords([
                    together(strings, [
                      strings('legal.crossBorder.supply.type.${document['type']}'),
                      formatsOf(context).date('${document['date']}'),
                      if (document['amount'] != null) amountText(strings, document['amount']),
                    ]),
                    together(strings, [
                      document['counterparty'] == null
                          ? '${said('party')}: ${amidLine(strings('legal.shared.withheld'))}'
                          : named(document['counterparty']),
                      '${strings('legal.shared.company')}: ${named(mapOf(document['company'])['name'])}',
                    ]),
                  ])
                else
                  SmallWords([
                    together(strings, [
                      strings('legal.crossBorder.supply.kindOf.${supply['record_kind']}'),
                      if (mapOrNull(supply['description']) case final description?)
                        amidLine(periodOf(context, description)),
                    ]),
                  ]),
              ],
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  said('directionLabel'),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
                Text(
                  strings('legal.crossBorder.direction.${supply['direction']}'),
                  style: FigureSize.lead.words(context),
                ),
              ],
            ),
            SupplyWay(
              from: end('dispatch_country'),
              to: end('destination_country'),
              isWhole: isSettled,
              over: value(isData ? 'data_category' : 'supply_kind'),
              isOverByPeople: isByPeople(isData ? 'data_category' : 'supply_kind'),
            ),
            SupplyWay(
              from: end('supplier_country'),
              to: end('customer_country'),
              isWhole: value('supplier_country') != null && value('customer_country') != null,
              hue: (hues) => hues.mute,
            ),
            SmallWords([
              if (value(isData ? 'data_category' : 'supply_kind') == null)
                '${field(isData ? 'data_category' : 'supply_kind')}: ${amidLine(said('notSaid'))}',
              if (!isData)
                '${field('customer_is_a_business')}: ${amidLine(whose ?? said('notSaid'))}',
              '${field('storage_country')}: ${value('storage_country') ?? amidLine(said('notSaid'))}',
            ]),
            if (drawn.isNotEmpty)
              Wrap(
                spacing: Space.four,
                runSpacing: Space.one,
                children: [
                  for (final byPeople in const [true, false])
                    if (drawn.contains(byPeople)) _Source(isByPeople: byPeople),
                ],
              ),
            AboveGrip(
              grip,
              child: document != null && auth.opensPage('invoice')
                  ? LeadsOn(
                      said('inTheBooks'),
                      () => openPage<void>(
                        context,
                        RecordDetailScreen.invoice(
                          auth: auth,
                          id: id,
                          title: '${document['name']}',
                        ),
                      ),
                    )
                  : null,
            ),
          ],
        ),
      ),
    );
  }

  /// One obligation it brought: what it is and by when, and how sure it is that it applies.
  Widget _duty(BuildContext context, Json duty) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return EntryRow(
      name: titleOf(strings, duty) ?? '',
      state: NewsMark(
        strings('legal.industries.applicability.${duty['applicability']}'),
        news: newsOfSignal(appliesSignal(duty['applicability'])),
      ),
      about: together(strings, [
        nameOf(strings, duty['jurisdiction']),
        formats.range('${duty['period_start'] ?? ''}', '${duty['period_end'] ?? ''}'),
        if (duty['due_on'] != null)
          '${amidLine(strings('legal.industries.due'))} ${formats.date('${duty['due_on']}')}',
      ]),
    );
  }

  Widget _product(BuildContext context, Json product, RecordAct? act) {
    final strings = Strings.of(context);
    final held = mapOrNull(product['classification']);

    return EntryRow(
      name: isolated('${product['name']}'),
      about: [
        inTurn([
          if (product['reference'] != null) isolated('${product['reference']}'),
          held == null
              ? strings('legal.crossBorder.supply.notClassified')
              : strings('legal.crossBorder.moves.${held['kind']}'),
        ]),
        if (held?['basis'] case final basis?) named(basis),
      ].join('\n'),
      beneath: act == null ? null : ActRow([act]),
    );
  }
}

/// How a place is marked in the ways, by who says it.
class _Source extends StatelessWidget {
  const _Source({required this.isByPeople});

  final bool isByPeople;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      Container(
        width: 12,
        height: 12,
        decoration: bead(
          context,
          isByPeople ? context.shades.text2 : null,
          edge: context.shades.text2,
          width: 2,
        ),
      ),
      Flexible(
        child: Text(
          Strings.of(context)(
            isByPeople ? 'legal.crossBorder.supply.byPeople' : 'legal.crossBorder.supply.fromBooks',
          ),
          style: context.type.bodySmall,
        ),
      ),
    ],
  );
}

/// What a description says, on one line, for the ones that are not the record itself.
/// The document or the kind, as the page and every window about it call it.
String _named(Strings strings, Json supply) => switch (mapOrNull(supply['document'])) {
  null => isolated('${supply['title']}'),
  final document => strings('legal.crossBorder.supply.titled.documents', {
    'name': named(document['name']),
  }),
};

String _summed(Strings strings, Json description) => together(strings, [
  for (final field in const [
    'supply_kind',
    'data_category',
    'supplier_country',
    'customer_country',
    'storage_country',
    'dispatch_country',
    'destination_country',
  ])
    if (recordedText(strings, field, description[field]) case final value?)
      '${strings('legal.crossBorder.field.$field')}: $value',
]);

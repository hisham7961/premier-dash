/// One supply, or one kind of supply or transfer: what moved, between which countries, who says so,
/// and what the approved rules make of it.
///
/// What the books say and what a person recorded are told apart. A blank is unknown, and the page
/// never fills one in from an address.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../record_detail_screens.dart';
import 'act_sheet.dart';
import 'answer_pieces.dart';
import 'dated_records.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'supply_acts.dart';

/// What the other sort of record is described by. A question about that is not one this leaves open.
const _ofASupply = [
  'supply_kind',
  'customer_is_a_business',
  'supplier_country',
  'customer_country',
];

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

  /// The next thing to do about it: say what it is, stand behind what was said, ask the rules. The
  /// last of them stands with the answers instead once there are some.
  RecordAct? _next(BuildContext context, Json supply) {
    if (!auth.may('legal.manage_obligations')) return null;

    final strings = Strings.of(context);
    final acts = SupplyActs(context, auth, entity);
    final description = mapOrNull(supply['description']);

    return switch (description) {
      null => RecordAct.asking(
        strings('legal.crossBorder.supply.describe'),
        () => _describe(acts, supply),
        primary: true,
      ),
      {'is_confirmed': false} => RecordAct.asking(
        strings('legal.crossBorder.supply.confirm'),
        acts.confirm(description).sheet!,
        primary: true,
      ),
      _ when listOf(supply['answers']).isEmpty => _ask(context, supply, primary: true),
      _ => null,
    };
  }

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
      next: (context, supply, _) => _next(context, supply),
      regions: (context, supply, _) => _regions(context, supply),
    );
  }

  List<Widget> _regions(BuildContext context, Json supply) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final mayWrite = auth.may('legal.manage_obligations');
    final acts = SupplyActs(context, auth, entity);
    final document = mapOrNull(supply['document']);
    final description = mapOrNull(supply['description']);
    final answers = rowsOf(supply['answers']);
    final duties = rowsOf(supply['obligations']);
    String said(String key) => strings('legal.crossBorder.supply.$key');

    return [
      RecordHead(
        title: document == null
            ? '${supply['title']}'
            : strings('legal.crossBorder.supply.titled.documents', {'name': document['name']}),
      ),
      StandingLead(
        label: said('directionLabel'),
        standing: strings('legal.crossBorder.direction.${supply['direction']}'),
        signal: directionSignal(supply['direction']),
        why: routeText(strings, supply['countries']),
        notes: [
          ?missingText(strings, supply['missing']),
          if (description != null && description['is_confirmed'] != true) said('notConfirmed'),
        ],
        facts: [
          if (document != null) ...[
            Fact(
              strings('legal.shared.kind'),
              strings('legal.crossBorder.supply.type.${document['type']}'),
            ),
            Fact(strings('legal.shared.date'), formats.date('${document['date']}')),
            if (document['counterparty'] case final name?)
              Fact(said('party'), named(name))
            else
              Fact(said('party'), strings('legal.shared.withheld'), quiet: true),
            Fact(strings('legal.shared.company'), named(mapOf(document['company'])['name'])),
            if (document['amount'] != null)
              Fact(said('amount'), amountText(strings, document['amount'])),
            if (auth.mayBeside('finance.view'))
              LinkText(
                said('inTheBooks'),
                onTap: () => openPage<void>(
                  context,
                  RecordDetailScreen.invoice(auth: auth, id: id, title: '${document['name']}'),
                ),
              ),
          ],
        ],
      ),
      Panel(
        title: said('says'),
        note: inLanguage(strings, mapOf(supply['meta'])['note'], mapOf(supply['meta'])['note_ar']),
        rows: [
          for (final question in listOf(supply['questions']))
            AnswerRow(
              question: '$question',
              answer: answers.where((one) => one['question'] == question).firstOrNull,
            ),
        ],
        foot: mayWrite && (answers.isNotEmpty || description?['is_confirmed'] != true)
            ? ActRow([_ask(context, supply)])
            : null,
      ),
      _OnRecord(
        supply,
        foot: mayWrite && description != null
            ? ActRow([RecordAct.asking(said('correct'), () => _describe(acts, supply))])
            : null,
      ),
      if (rowsOf(supply['proposals']) case final proposals when proposals.isNotEmpty)
        Panel(
          title: said('proposals'),
          note: said('proposalsNote'),
          rows: [
            for (final one in proposals)
              PanelRow(
                children: [
                  DatedRecord(
                    one,
                    says: _summed(strings, one),
                    note: named(one['source_note']),
                    acts: [
                      if (mayWrite) ...[acts.confirm(one, proposed: true), acts.refuse(one)],
                    ],
                  ),
                ],
              ),
          ],
        ),
      if (rowsOf(supply['products']) case final products when products.isNotEmpty)
        Panel(
          title: said('products'),
          rows: [
            for (final product in products)
              PanelRow(
                children: [
                  ProseText(isolated('${product['name']}'), style: theme.textTheme.bodyLarge),
                  ProseText(
                    inTurn([
                      if (product['reference'] != null) isolated('${product['reference']}'),
                      switch (mapOrNull(product['classification'])) {
                        final held? => strings('legal.crossBorder.moves.${held['kind']}'),
                        null => said('notClassified'),
                      },
                    ]),
                    style: theme.textTheme.bodySmall,
                  ),
                  if (mapOf(product['classification'])['basis'] case final basis?)
                    ProseText(named(basis), style: theme.textTheme.bodySmall),
                  if (mayWrite) ActRow([acts.classify(product)]),
                ],
              ),
          ],
        ),
      Panel(
        title: said('duties'),
        rows: duties.isEmpty ? [NothingYet(said('noDuties'))] : dutyRows(context, duties),
      ),
      if (rowsOf(supply['earlier']) case final earlier when earlier.isNotEmpty)
        FoldedParts([
          (
            title: said('earlier'),
            said: recorded(strings, earlier.length),
            children: [
              for (final one in earlier)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: DatedRecord(
                    one,
                    says: _summed(strings, one),
                    note: named(one['source_note']),
                  ),
                ),
            ],
          ),
        ]),
    ];
  }
}

/// What a description says, on one line, for the ones that are not the record itself.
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

/// What is known about it, by who says so, and then what nobody has said.
class _OnRecord extends StatelessWidget {
  const _OnRecord(this.supply, {this.foot});

  final Json supply;
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final beside = supply['record_kind'] == 'data_transfer' ? _ofASupply : const ['data_category'];
    final values = [
      for (final one in rowsOf(supply['values']))
        if (!beside.contains(one['field'])) one,
    ];
    final open = [
      for (final one in values)
        if (one['value'] == null) strings('legal.crossBorder.field.${one['field']}'),
    ];

    Iterable<Json> known({required bool byPeople}) => values.where(
      (one) =>
          one['value'] != null &&
          byPeople == (mapOf(one['source'])['table'] == 'cross_border_facts'),
    );

    return Panel(
      title: strings('legal.crossBorder.supply.whatIsKnown'),
      rows: [
        for (final (words, group) in [
          (strings('legal.crossBorder.supply.byPeople'), known(byPeople: true)),
          (strings('legal.crossBorder.supply.fromBooks'), known(byPeople: false)),
        ])
          if (group.isNotEmpty)
            PanelRow(
              children: [
                Text(words, style: small),
                for (final one in group)
                  Fact(
                    strings('legal.crossBorder.field.${one['field']}'),
                    recordedText(strings, '${one['field']}', one['value']) ?? '',
                  ),
              ],
            ),
        if (open.isNotEmpty)
          PanelRow(
            children: [
              Fact(
                strings('legal.crossBorder.supply.notSaid'),
                together(strings, open),
                quiet: true,
              ),
            ],
          ),
      ],
      foot: foot,
    );
  }
}

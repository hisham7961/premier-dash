/// What can be recorded about a supply, a transfer of data, or what a product is for tax.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'dated_records.dart';
import 'paper_pieces.dart';

const _countries = [
  'supplier_country',
  'customer_country',
  'storage_country',
  'dispatch_country',
  'destination_country',
];

/// What was recorded about it by people, and never what the books suggest: a form filled in from an
/// address would be saved as if somebody had said it.
Json _heldOf(Json supply) => {
  for (final one in rowsOf(supply['values']))
    if (one['value'] != null && mapOf(one['source'])['table'] == 'cross_border_facts')
      '${one['field']}': one['value'],
};

class SupplyActs {
  SupplyActs(BuildContext context, AuthController auth, int entity)
    : strings = Strings.of(context),
      asking = Asking(context, auth),
      api = CrossBorderRepository(auth.api, entity);

  final Strings strings;
  final Asking asking;
  final CrossBorderRepository api;

  String _field(String name) => strings('legal.crossBorder.field.$name');

  FormAsk _kind(String name, String label, {bool required = false}) => FormAsk.choice(
    name,
    label,
    asking.named(supplyKinds, 'legal.crossBorder.moves'),
    required: required,
  );
  FormAsk _country(String name) => asking.country(name, label: _field(name));
  FormAsk get _isBusiness =>
      yesNoAsk(strings, 'customer_is_a_business', _field('customer_is_a_business'));
  FormAsk get _against => FormAsk.words(
    'checked_against',
    strings('legal.shared.checkedAgainst'),
    hint: strings('legal.industries.form.againstHint'),
  );

  /// The countries of a record, as the questions about them hold them.
  Json _placed(Json record) => {
    for (final MapEntry(key: name, :value) in record.entries)
      name: _countries.contains(name) ? asking.countryHeld(value) : value,
  };

  /// [supply] is the answer about one document.
  Widget describe(Json supply) => AskSheet(
    title: strings(
      supply['description'] == null
          ? 'legal.crossBorder.supply.describe'
          : 'legal.crossBorder.supply.correct',
    ),
    about: switch (mapOrNull(supply['document'])) {
      final document? => together(strings, [
        isolated('${document['name']}'),
        if (document['counterparty'] case final party?) named(party),
      ]),
      null => null,
    },
    body: strings('legal.crossBorder.supply.describeIntro'),
    action: strings('app.save'),
    held: _placed(_heldOf(supply)),
    // What moved, and from where to where, is what settles a direction. The rest the books say something of already.
    mayWait: const {
      'customer_is_a_business',
      'supplier_country',
      'customer_country',
      'storage_country',
    },
    asks: (_) => [
      _kind('supply_kind', _field('supply_kind')),
      _country('dispatch_country'),
      _country('destination_country'),
      _against,
      _isBusiness,
      for (final name in _countries)
        if (name != 'dispatch_country' && name != 'destination_country') _country(name),
    ],
    send: (body) async {
      await api.describe(idOf(supply['id']), body);

      return true;
    },
  );

  /// Something that repeats without a document of its own. [held] is the one it takes the place of.
  Widget describeClass([Json? held]) => AskSheet(
    title: strings('legal.crossBorder.supply.describeClass'),
    about: held?['transaction_class'] == null ? null : named(held!['transaction_class']),
    body: strings('legal.crossBorder.supply.classesNote'),
    action: strings('app.save'),
    held: {'effective_from': today, ..._placed(held ?? const {})},
    // Where it is kept stays in sight: of records about people it is what decides.
    mayWait: const {'supplier_country', 'customer_country', 'customer_is_a_business'},
    asks: (answers) {
      final data = answers['record_kind'] == 'data_transfer';

      return [
        FormAsk.choice(
          'record_kind',
          strings('legal.crossBorder.supply.recordKind'),
          asking.named(const ['data_transfer', 'supply'], 'legal.crossBorder.supply.kindOf'),
          required: true,
        ),
        FormAsk.words(
          'transaction_class',
          strings('legal.crossBorder.supply.name'),
          required: true,
        ),
        if (data)
          FormAsk.choice(
            'data_category',
            _field('data_category'),
            asking.named(dataCategories, 'legal.crossBorder.data'),
          )
        else ...[
          _kind('supply_kind', _field('supply_kind')),
          _country('supplier_country'),
          _country('customer_country'),
          _isBusiness,
        ],
        _country('dispatch_country'),
        _country('destination_country'),
        _country('storage_country'),
        FormAsk.day('effective_from', strings('legal.crossBorder.supply.since'), required: true),
        _against,
      ];
    },
    send: (body) async {
      await api.recordClass({...body, if (held != null) 'replaces_id': held['id']});

      return true;
    },
  );

  Future<Object?> _read(Future<Json> answer) async {
    await answer;

    return true;
  }

  /// [about] names in the window the supply it is of.
  RecordAct confirm(Json record, {bool proposed = false, String? about}) => RecordActs(strings)
      .confirm(
        (body) => _read(api.confirmRecord(idOf(record['id']), body)),
        proposed: proposed,
        about: about,
      );

  RecordAct refuse(Json record, {String? about}) =>
      RecordActs(strings)
          .refuse(record, (body) => _read(api.endRecord(idOf(record['id']), body)), about: about);

  /// [product] is `{product_id, name, classification}`.
  RecordAct classify(Json product) => RecordAct.asking(
    strings('legal.crossBorder.supply.classify'),
    () => AskSheet(
      title: strings('legal.crossBorder.kinds.classifyTitle'),
      about: named(product['name']),
      action: strings('app.save'),
      held: {
        'effective_from': today,
        'kind': mapOf(product['classification'])['kind'],
        'basis': mapOf(product['classification'])['basis'],
      },
      // Today unless somebody says otherwise, and what it was held against.
      usual: const {'effective_from'},
      mayWait: const {'checked_against'},
      asks: (_) => [
        _kind('kind', strings('legal.crossBorder.kinds.forTax'), required: true),
        FormAsk.day('effective_from', strings('legal.crossBorder.supply.since'), required: true),
        FormAsk.words(
          'basis',
          strings('legal.crossBorder.kinds.restsOn'),
          hint: strings('legal.crossBorder.kinds.classifyIntro'),
          lines: 3,
          required: true,
        ),
        asking.acceptedText('legal_source_version_id'),
        _against,
      ],
      send: (body) => _read(api.classify({...body, 'product_id': product['product_id']})),
    ),
  );

  RecordAct confirmKind(Json classification, {String? about}) => RecordActs(strings).confirm(
    (body) => _read(api.confirmClassification(idOf(classification['id']), body)),
    about: about,
  );
}

/// What can be done with a transfer pricing file: draw it up, change its argument, have it
/// approved, and save it as a file. It explains a price, and no act here changes one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show plainDecimal;
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'dated_records.dart' show periodOf;
import 'paper_pieces.dart';
import 'pricing_pieces.dart' show pricingName;

/// What the file is about when it is about no agreement: what the two bought and sold.
const _dealings = 'dealings';

class PricingActs {
  PricingActs(this.context, this.auth, this.filters, this.entity)
    : strings = Strings.of(context),
      asking = Asking(context, auth),
      api = CrossBorderRepository(auth.api, entity);

  final BuildContext context;
  final AuthController auth;
  final FiltersController filters;
  final int entity;
  final Strings strings;
  final Asking asking;
  final CrossBorderRepository api;

  String _said(String key) => strings('legal.crossBorder.pricing.$key');

  Future<Object?> _read(Future<Json> answer) async {
    await answer;

    return true;
  }

  /// Answers with the new file, which is what somebody who drew it up goes on to.
  RecordAct draft(FilingPeriod period, {bool primary = false}) => RecordAct.asking(
    _said('draft'),
    () => ReadySheet<List<Json>>(
      load: () => Future.wait([api.parties(), api.agreements()]),
      builder: (context, known) => AskSheet(
        title: _said('draft'),
        body: _said('draftIntro'),
        action: strings('app.save'),
        held: {
          'about': (_dealings, _said('onDealings'), null),
          'period_from': period.from,
          'period_to': period.to,
        },
        asks: (answers) => [
          pickAsk(
            'about',
            _said('about'),
            choices: [
              (_dealings, _said('onDealings'), null),
              for (final one in rowsOf(known.last['data']))
                if (one['kind'] != 'dividend')
                  (
                    '${one['id']}',
                    named(agreementName(strings, one)),
                    // Two of one kind are told apart by their days where their names are kept back.
                    one['title_withheld'] == true ? periodOf(context, one) : null,
                  ),
            ],
            required: true,
          ),
          if ((answers['about'] as Choice?)?.$1 == _dealings) ...[
            pickAsk(
              'related_party_id',
              strings('legal.crossBorder.party.name'),
              choices: [
                for (final party in rowsOf(known.first['data']))
                  ('${party['id']}', partyName(strings, party), null),
              ],
              required: true,
            ),
            FormAsk.choice(
              'category',
              _said('categoryLabel'),
              asking.named(const ['goods', 'services'], 'legal.crossBorder.pricing.category'),
              required: true,
            ),
          ],
          FormAsk.day('period_from', _said('from'), required: true),
          FormAsk.day('period_to', _said('to'), required: true),
        ],
        send: (body) async => mapOf(
          (await api.draftPricingFile({
            for (final MapEntry(key: name, :value) in body.entries)
              if (name != 'about') name: value,
            if (body['about'] != _dealings) 'intercompany_arrangement_id': body['about'],
          }))['data'],
        ),
      ),
    ),
    primary: primary,
  );

  /// A change to an approved file starts its next version, which is another record.
  RecordAct change(Json file) => RecordAct.asking(
    _said('change'),
    () => AskSheet(
      title: _said('change'),
      about: pricingName(strings, file),
      body: _said('draftIntro'),
      action: strings('app.save'),
      // What was found and what follows from it is asked in sight; what it rests on says what it is set to.
      folds: [
        (name: _said('methodLabel'), asks: const {'method', 'method_reason', 'tested_party'}),
        (
          name: _said('benchmark'),
          asks: const {
            'benchmark_source',
            'benchmark_document_id',
            'range_unit',
            'range_low',
            'range_high',
          },
        ),
      ],
      held: {
        for (final name in const [
          'method',
          'tested_party',
          'method_reason',
          'benchmark_source',
          'range_unit',
          'conclusion',
        ])
          name: file[name],
        for (final name in const ['range_low', 'range_high', 'tested_result'])
          name: plainDecimal(file[name]),
        'benchmark_document_id': asking.paperHeld(file['benchmark_document']),
      },
      asks: (_) => [
        FormAsk.choice(
          'method',
          _said('methodLabel'),
          asking.named(pricingMethods, 'legal.crossBorder.pricing.method'),
        ),
        FormAsk.words('method_reason', _said('methodReason'), lines: 3),
        FormAsk.choice(
          'tested_party',
          _said('testedLabel'),
          asking.named(const ['ours', 'theirs'], 'legal.crossBorder.pricing.tested'),
        ),
        FormAsk.words(
          'benchmark_source',
          _said('benchmark'),
          hint: _said('benchmarkHint'),
          lines: 3,
        ),
        asking.paper(entity, name: 'benchmark_document_id', label: _said('benchmarkPaper')),
        FormAsk.words('range_unit', _said('unit'), hint: _said('unitHint')),
        FormAsk.words('range_low', _said('low'), number: true),
        FormAsk.words('range_high', _said('high'), number: true),
        FormAsk.words('tested_result', _said('result'), number: true),
        FormAsk.words('conclusion', _said('conclusion'), lines: 3),
      ],
      send: (body) async {
        final kept = mapOf((await api.changePricingFile(idOf(file['id']), body))['data']);

        return kept['id'] == file['id'] ? true : {'id': kept['id']};
      },
    ),
  );

  RecordAct ask(Json file) => RecordAct.asking(
    strings('legal.shared.askApproval'),
    () => AskSheet(
      title: strings('legal.shared.askApproval'),
      body: _said('askIntro'),
      action: strings('legal.shared.ask'),
      send: (_) => _read(api.pricingStep(idOf(file['id']), 'approval-request')),
    ),
  );

  RecordAct approve(Json file, {bool primary = true}) => RecordAct.asking(
    _said('approve'),
    () => AskSheet(
      title: _said('approve'),
      body: _said('approveIntro'),
      action: _said('approve'),
      send: (_) => _read(
        api.pricingStep(idOf(file['id']), 'approval', {
          'approval_id': mapOf(file['approval'])['id'],
        }),
      ),
    ),
    primary: primary,
  );

  /// Made by the server from what this reader is shown, and handed to the phone to open or keep.
  RecordAct save(Json file) => RecordAct(_said('file'), () async {
    final made = await showSheet<Object>(
      context,
      AskSheet(
        title: _said('file'),
        body: _said('fileIntro'),
        action: _said('file'),
        held: const {'format': 'xlsx'},
        asks: (_) => [
          FormAsk.choice(
            'format',
            _said('format'),
            asking.named(const ['xlsx', 'csv', 'pdf'], 'legal.crossBorder.pricing.formats'),
            required: true,
          ),
        ],
        send: (body) async =>
            mapOf((await api.pricingStep(idOf(file['id']), 'export', body))['data']),
      ),
    );
    if (made is! Json || !context.mounted) return null;

    return shareFile(
      context,
      Desk(auth: auth, filters: filters, entity: {'id': entity}),
      '/exports/download/${Uri.parse('${made['download_url']}').pathSegments.lastOrNull}',
      'transfer-pricing-${file['id']}.${made['format']}',
    );
  });
}

/// What can be done with a treaty: record it, enter a version from its text, have the version
/// checked, put it in force on somebody else's approval, and withdraw it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show plainDecimal;
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'paper_pieces.dart';

class TreatyActs {
  TreatyActs(BuildContext context, AuthController auth)
    : strings = Strings.of(context),
      asking = Asking(context, auth),
      api = TreatiesRepository(auth.api);

  final Strings strings;
  final Asking asking;
  final TreatiesRepository api;

  String _said(String key) => strings('legal.crossBorder.treaty.$key');

  /// Which treaty a sheet is about, and which version of it.
  String _about(Json treaty, [Json? version]) => together(strings, [
    named(titleOf(strings, treaty)),
    if (version != null) named(version['version_label']),
  ]);

  Future<Object?> _read(Future<Json> answer) async {
    await answer;

    return true;
  }

  RecordAct record() => RecordAct.asking(
    _said('record'),
    () => ReadySheet<List<Choice>>(
      load: () async => countriesOnRecord(strings, await asking.choices.places()),
      builder: (context, countries) => AskSheet(
        title: _said('record'),
        body: _said('recordIntro'),
        action: strings('app.save'),
        asks: (_) => [
          for (final ask in inBoth(strings, 'title', _said('name')))
            FormAsk.words(ask.name, ask.label, required: true),
          FormAsk.words('code', _said('code'), hint: _said('codeHint'), required: true),
          severalAsk('jurisdiction_ids', _said('countries'), countries, required: true),
        ],
        send: (body) => _read(api.record(body)),
      ),
    ),
  );

  RecordAct draft(Json treaty) => RecordAct.asking(
    _said('addVersion'),
    () => _version(
      _said('addVersion'),
      about: _about(treaty),
      held: {'effective_from': today},
      send: (body) => api.draft(idOf(treaty['id']), body),
    ),
  );

  RecordAct change(Json treaty, Json version) => RecordAct.asking(_said('changeVersion'), () {
    final source = mapOrNull(version['source']);

    return _version(
      _said('changeVersion'),
      about: _about(treaty, version),
      held: {
        for (final name in const [
          'version_label',
          'effective_from',
          'effective_to',
          'relief_method',
          'relief_article',
          'notes',
        ])
          name: version[name],
        if (source != null)
          'legal_source_version_id': (
            '${source['legal_source_version_id']}',
            named(source['name']),
            null,
          ),
        'rates': [
          for (final rate in rowsOf(version['rates']))
            {
              for (final MapEntry(key: name, :value) in rate.entries)
                if (value != null) name: name.endsWith('_percent') ? plainDecimal(value) : value,
            },
        ],
      },
      send: (body) => api.change(idOf(treaty['id']), idOf(version['id']), body),
    );
  });

  /// What decides comes first: the version, its text, its days and its rates. The relief and a note are asked
  /// for seldom and say in their line what they are set to.
  Widget _version(
    String title, {
    required String about,
    required Json held,
    required Future<Json> Function(Json) send,
  }) {
    final kinds = asking.named(paymentKinds, 'legal.crossBorder.payment');

    return AskSheet(
      title: title,
      about: about,
      body: _said('versionIntro'),
      folds: [
        (name: _said('reliefAndNote'), asks: const {'relief_method', 'relief_article', 'notes'}),
      ],
      action: strings('app.save'),
      held: held,
      asks: (_) => [
        FormAsk.words('version_label', _said('label'), required: true),
        asking.acceptedText('legal_source_version_id', label: _said('source')),
        FormAsk.day('effective_from', _said('from'), required: true),
        FormAsk.day('effective_to', _said('until')),
        linesAsk(
          'rates',
          _said('rates'),
          add: _said('addRate'),
          asks: (_) => [
            FormAsk.choice('payment_kind', _said('payment'), kinds, required: true),
            FormAsk.words('article', _said('article'), required: true),
            FormAsk.words('rate_percent', '${_said('rate')} (%)', number: true, required: true),
            FormAsk.words('minimum_shareholding_percent', '${_said('holding')} (%)', number: true),
            yesNoAsk(strings, 'requires_beneficial_owner', _said('owner')),
            FormAsk.words('condition_note', _said('condition')),
          ],
          said: (rate) => (
            strings('legal.crossBorder.payment.${rate['payment_kind']}'),
            together(strings, [
              percentText(rate['rate_percent']),
              strings('legal.crossBorder.treaty.rateLine', {'article': named(rate['article'])}),
            ]),
          ),
        ),
        FormAsk.choice(
          'relief_method',
          _said('reliefMethod'),
          asking.named(reliefMethods, 'legal.crossBorder.treaty.relief'),
        ),
        FormAsk.words('relief_article', _said('reliefArticle')),
        FormAsk.words('notes', strings('legal.shared.note'), lines: 3),
      ],
      // A version with no rate yet is a version whose text gives none so far, and says so.
      send: (body) => _read(send({...body, 'rates': body['rates'] ?? const <Json>[]})),
    );
  }

  RecordAct verify(Json treaty, Json version) =>
      _step(treaty, version, 'verification', name: _said('verify'), why: _said('verifyIntro'));

  RecordAct ask(Json treaty, Json version) => _step(
    treaty,
    version,
    'activation-request',
    name: strings('legal.shared.askApproval'),
    why: _said('askIntro'),
    action: strings('legal.shared.ask'),
  );

  RecordAct activate(Json treaty, Json version) => _step(
    treaty,
    version,
    'activation',
    name: _said('activate'),
    why: _said('activateIntro'),
    also: {'approval_id': mapOf(version['approval'])['id']},
    primary: true,
  );

  RecordAct withdraw(Json treaty, Json version) => _step(
    treaty,
    version,
    'withdrawal',
    name: _said('withdraw'),
    why: _said('withdrawIntro'),
    asks: [FormAsk.words('because', _said('because'), lines: 2, required: true)],
    danger: true,
  );

  RecordAct _step(
    Json treaty,
    Json version,
    String step, {
    required String name,
    required String why,
    String? action,
    List<FormAsk> asks = const [],
    Json also = const {},
    bool primary = false,
    bool danger = false,
  }) => RecordAct.asking(
    name,
    () => AskSheet(
      title: name,
      about: _about(treaty, version),
      body: why,
      action: action ?? name,
      danger: danger,
      asks: (_) => asks,
      send: (body) =>
          _read(api.step(idOf(treaty['id']), idOf(version['id']), step, {...body, ...also})),
    ),
    primary: primary,
    quiet: danger,
  );
}

/// Only a country signs a treaty. The parts of one that have rules of their own are left out.
List<Choice> countriesOnRecord(Strings strings, List<Json> places) => [
  for (final place in places)
    if (place['level'] == 'country') ('${place['id']}', nameOf(strings, place) ?? '', null),
]..sort((a, b) => a.$2.compareTo(b.$2));

/// What can be recorded in one market file, each as the sheet that asks for it.
///
/// A verdict and an import limit are what a rule says, so the rule is chosen and the rest follows
/// from it: the server refuses one that says something else.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show paperName;
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'product_case_parts.dart' show workSheet;
import 'product_markets_screen.dart' show rolesOf;

const _research = ['not_researched', 'researched', 'no_registration_required'];
const _papers = ['market_registration', 'health_licence', 'conformity_certificate'];
const _paperStates = [
  'not_submitted',
  'submitted',
  'approved',
  'suspended',
  'expired',
  'withdrawn',
];
const _safety = [
  'safety_assessment',
  'safety_data_sheet',
  'stability_report',
  'challenge_test',
  'clinical_evidence',
  'hazard_and_warning_data',
  'product_information_file',
];
const _elements = [
  'product_name',
  'manufacturer',
  'importer',
  'authorised_representative',
  'country_of_origin',
  'ingredients',
  'net_quantity',
  'batch_number',
  'production_date',
  'expiry_date',
  'directions_for_use',
  'warnings',
  'storage_conditions',
  'registration_number',
  'conformity_mark',
  'nutrition_facts',
  'allergens',
  'age_limit',
  'contact_details',
];

class ProductFileActs {
  ProductFileActs(this.context, this.auth, this.file)
    : strings = Strings.of(context),
      asking = Asking(context, auth);

  final BuildContext context;
  final AuthController auth;
  final Json file;
  final Strings strings;
  final Asking asking;

  int get _id => idOf(file['id']);
  int get _entity => idOf(file['legal_entity_id']);
  ProductFilesRepository get _api => ProductFilesRepository(auth.api);
  List<Json> get _rules => rowsOf(mapOf(file['requirements'])['rows']);
  int get _edition => (mapOf(file['label'])['edition'] as num?)?.toInt() ?? 0;

  bool get mayWrite => auth.may('legal.manage_documents');
  bool get mayDecide => auth.may('legal.approve_actions');
  bool get mayAssign => auth.may('legal.manage_obligations');

  // A limit and a verdict each need a rule in force that says so.
  bool get importRules => _rules.any((rule) => rule['subject'] == 'import');
  bool get claimRules => _rules.any((rule) => rule['subject'] == 'claim');

  String _said(String key) => strings('legal.products.file.$key');
  String _shared(String key) => strings('legal.shared.$key');

  Future<Object?> Function(Json body) _add(String what) =>
      (body) => _api.add(_id, what, body);

  /// Somebody is asked to do something about this file. [held] is what is proposed.
  Widget assign([Json held = const {}]) => workSheet(
    context,
    auth,
    kind: 'product_file_action',
    record: file,
    held: held,
    send: _add('tasks'),
  );

  /// The next one of something that ends, by that day. A day that has gone by is no target.
  Widget renew(Json end, [Object? number]) => assign({
    'title': strings(
      'legal.products.file.${end['what'] == 'safety_document' ? 'reviewAgain' : 'renewIt'}',
      {
        'paper': [paperName(strings, end), ?number].join(' '),
      },
    ),
    if ('${end['on']}'.compareTo(today) >= 0) 'target_on': end['on'],
  });

  /// The approved rules in force here about one thing, each with what it says.
  List<Choice> _rulesAbout(String subject, String words) => [
    for (final rule in _rules)
      if (rule['subject'] == subject)
        (
          '${rule['rule_version_id']}',
          inLanguage(strings, rule['title'], rule['title_ar']) ?? '',
          _said('$words.${rule['requirement']}'),
        ),
  ];

  Object? _saidBy(Object? rule) =>
      _rules.where((row) => '${row['rule_version_id']}' == '$rule').firstOrNull?['requirement'];

  FormAsk _day(String name, String label, {bool required = false}) =>
      FormAsk.day(name, label, required: required);

  Choice? _chosen(List<Choice> all, Object? key) =>
      all.where((one) => one.$1 == '$key').firstOrNull;

  Widget research() {
    final states = asking.named(_research, 'legal.products.file.researchState');
    final known = mapOf(file['research']);

    return AskSheet(
      title: _said('updateResearch'),
      action: strings('app.save'),
      held: {
        'research_state': _chosen(states, known['state']),
        'notes': known['note'],
        'notes_ar': known['note_ar'],
      },
      asks: (_) => [
        pickAsk('research_state', _said('research'), choices: states, required: true),
        ...inBoth(strings, 'notes', _said('whereRead'), lines: 2),
      ],
      send: (body) => _api.update(_id, body),
    );
  }

  // ─── How the market classes it ───

  /// What a class is made of. The schemes the rules here name are offered, or one letter off would
  /// leave a rule open.
  List<FormAsk> _classAsks() {
    final schemes = <String, String>{};
    for (final scheme in [
      ...listOf(file['schemes_asked_for']),
      for (final row in rowsOf(file['classifications'])) row['scheme'],
    ]) {
      schemes.putIfAbsent('$scheme'.toLowerCase(), () => '$scheme');
    }

    return [
      FormAsk.words(
        'scheme',
        _said('scheme'),
        offers: [for (final scheme in schemes.values) (scheme, scheme)],
        required: true,
      ),
      FormAsk.words('code', _said('code'), required: true),
      asking.acceptedText('source_version_id', label: _said('source'), required: true),
      FormAsk.day('effective_from', _shared('from'), hint: _said('dayNotKnown')),
      _day('effective_to', _shared('until')),
    ];
  }

  Widget addClass() => AskSheet(
    title: _said('addClass'),
    body: _said('addClassIntro'),
    action: strings('app.save'),
    asks: (_) => _classAsks(),
    send: _add('classifications'),
  );

  /// A class recorded by mistake: another took its place all along, or there never was one.
  Widget correctClass(Json held) {
    final another = ('another', _said('anotherClass'), null);

    return AskSheet(
      title: _said('correctClass'),
      body: _said('correctClassIntro'),
      action: strings('app.save'),
      held: {
        for (final name in ['scheme', 'code', 'effective_from', 'effective_to']) name: held[name],
        'right': another,
        'source_version_id': ('${held['source_version_id']}', '${held['source'] ?? ''}', null),
      },
      asks: (answers) => [
        pickAsk(
          'right',
          _said('whatIsRight'),
          choices: [another, ('none', _said('noClass'), null)],
          required: true,
        ),
        if ((answers['right'] as Choice?)?.$1 == 'none')
          FormAsk.words('taken_back_because', _shared('why'), lines: 3, required: true)
        else
          ..._classAsks(),
      ],
      send: (body) => body.remove('right') == 'none'
          ? _api.change(_id, 'classifications', idOf(held['id']), body)
          : _add('classifications')({...body, 'replaces': held['id']}),
    );
  }

  Widget endClass(Json held) => AskSheet(
    title: _said('endClass'),
    body: _shared('endIntro'),
    action: _shared('end'),
    held: {'effective_to': today},
    asks: (_) => [_day('effective_to', _shared('lastDay'), required: true)],
    send: (body) => _api.change(_id, 'classifications', idOf(held['id']), body),
  );

  // ─── Registrations and certificates ───

  Future<(List<Choice>, FormAsk)> _paperChoices() async {
    final [product as Json, authority as FormAsk] = await Future.wait<Object?>([
      _api.product(idOf(file['product_id'])),
      asking.authority(idOf(mapOf(file['market'])['id'])),
    ]);

    return (_versions(product), authority);
  }

  List<Choice> _versions(Json product) => [
    for (final version in rowsOf(product['formulations']))
      ('${version['id']}', strings('legal.shared.version', {'v': version['version']}), null),
  ];

  List<Choice> get _editions => [
    for (var n = 1; n <= _edition; n++)
      ('$n', strings('legal.products.file.edition', {'n': n}), null),
  ];

  List<FormAsk> _paperAsks(
    (List<Choice>, FormAsk) known,
    Json answers, {
    required bool standard,
  }) => [
    FormAsk.words('number', _said('number')),
    known.$2,
    FormAsk.words('holder_name', _said('holder')),
    if (standard) FormAsk.words('standard_reference', _said('standard'), required: true),
    _day('submitted_on', _said('submittedOn')),
    _day('decided_on', _said('decidedOn')),
    _day('effective_from', _said('effectiveFrom')),
    _day('expires_on', _said('expiresOn')),
    if (known.$1.isNotEmpty)
      pickAsk('granted_for_formulation_id', _said('forComposition'), choices: known.$1),
    if (_edition > 0) pickAsk('granted_for_label_version', _said('forLabel'), choices: _editions),
    asking.paper(_entity),
  ];

  Widget addPaper() {
    final kinds = asking.named(_papers, 'legal.products.file.paperKind');
    final states = asking.named(_paperStates, 'legal.products.file.paperStatus');

    return ReadySheet<(List<Choice>, FormAsk)>(
      load: _paperChoices,
      builder: (context, known) => AskSheet(
        title: _said('addPaper'),
        action: strings('app.save'),
        asks: (answers) => [
          pickAsk('kind', _shared('kind'), choices: kinds, required: true),
          pickAsk('status', _shared('status'), choices: states, required: true),
          ..._paperAsks(
            known,
            answers,
            standard: (answers['kind'] as Choice?)?.$1 == 'conformity_certificate',
          ),
        ],
        send: _add('documents'),
      ),
    );
  }

  Widget changePaper(Json row) {
    final states = asking.named(_paperStates, 'legal.products.file.paperStatus');

    return ReadySheet<(List<Choice>, FormAsk)>(
      load: _paperChoices,
      builder: (context, known) => AskSheet(
        title: strings('legal.products.file.paperKind.${row['kind']}'),
        body: _said('changePaperIntro'),
        action: strings('app.save'),
        held: {
          for (final name in [
            'number',
            'standard_reference',
            'submitted_on',
            'decided_on',
            'effective_from',
            'expires_on',
          ])
            name: row[name],
          // A name this reader may not see is not one to send back.
          'holder_name': file['parties_withheld'] == true ? null : row['holder_name'],
          'status': _chosen(states, row['status']),
          'authority_id': row['authority_id'] == null
              ? null
              : (
                  '${row['authority_id']}',
                  inLanguage(strings, row['authority'], row['authority_ar']) ?? '',
                  null,
                ),
          'granted_for_formulation_id': _chosen(known.$1, row['granted_for_formulation_id']),
          'granted_for_label_version': _chosen(_editions, row['granted_for_label_version']),
          'legal_document_id': asking.paperHeld(row['document']),
        },
        asks: (answers) => [
          pickAsk('status', _shared('status'), choices: states, required: true),
          ..._paperAsks(known, answers, standard: row['kind'] == 'conformity_certificate'),
        ],
        send: (body) => _api.change(_id, 'documents', idOf(row['id']), body),
      ),
    );
  }

  // ─── Who answers for it ───

  /// Parties on this entity's record, and each of their sites, found by name.
  Future<List<Choice>> _partiesNamed(String words) async {
    final answer = await _api.parties({
      'legal_entity_id': _entity,
      if (words.isNotEmpty) 'search': words,
      'per_page': 20,
    });
    String name(Json thing) =>
        thing['withheld'] == true ? _shared('withheld') : isolated('${thing['name']}');

    return [
      for (final party in rowsOf(answer['data'])) ...[
        ('${party['id']}', name(party), countryName(strings, party['country_code'])),
        for (final site in rowsOf(party['sites']))
          (
            '${party['id']}:${site['id']}',
            together(strings, [name(party), name(site)]),
            countryName(strings, site['country_code']),
          ),
      ],
    ];
  }

  Widget addParty() => AskSheet(
    title: _said('addParty'),
    action: strings('app.save'),
    asks: (_) => [
      pickAsk(
        'role',
        strings('legal.products.roleLabel'),
        choices: rolesOf(asking),
        required: true,
      ),
      pickAsk(
        'who',
        _said('party'),
        hint: _said('partyHint'),
        search: _partiesNamed,
        required: true,
      ),
      _day('effective_from', _shared('from')),
      _day('effective_to', _shared('until')),
      asking.paper(_entity),
    ],
    send: (body) {
      final [party, ...site] = '${body.remove('who')}'.split(':');

      return _add('parties')({
        ...body,
        'product_party_id': int.parse(party),
        if (site.isNotEmpty) 'product_site_id': int.parse(site.single),
      });
    },
  );

  Widget endRole(Json held) => AskSheet(
    title: _said('endRole'),
    body: _shared('endIntro'),
    action: _shared('end'),
    held: {'effective_to': today},
    asks: (_) => [_day('effective_to', _shared('lastDay'), required: true)],
    send: (body) => _api.change(_id, 'parties', idOf(held['id']), body),
  );

  /// Certificates of the sites it is made at which nobody has read for it here yet.
  Future<List<Choice>> _uncovered() async {
    final sites = {
      for (final held in rowsOf(file['parties']))
        if (held['in_force'] == true && held['site'] != null) mapOf(held['site'])['id'],
    };
    final covered = {
      for (final row in rowsOf(mapOf(file['site_certification'])['certificates'])) row['id'],
    };
    final answer = await _api.parties({'legal_entity_id': _entity, 'per_page': 100});

    return [
      for (final party in rowsOf(answer['data']))
        for (final site in rowsOf(party['sites']))
          if (sites.contains(site['id']))
            for (final row in rowsOf(site['certificates']))
              if (!covered.contains(row['id']))
                (
                  '${row['id']}',
                  '${row['standard_reference'] ?? strings('legal.products.parties.kind.${row['kind']}')}',
                  row['number'] as String?,
                ),
    ];
  }

  Widget cover() => ReadySheet<List<Choice>>(
    load: _uncovered,
    builder: (context, certificates) => certificates.isEmpty
        ? NothingToAsk(title: _said('coverCertificate'), why: _said('coverNone'))
        : AskSheet(
            title: _said('coverCertificate'),
            body: _said('coverCertificateIntro'),
            action: strings('app.save'),
            asks: (_) => [
              pickAsk(
                'product_site_certificate_id',
                _said('certificate'),
                choices: certificates,
                required: true,
              ),
              FormAsk.words('note', _said('whatWasRead'), lines: 2),
            ],
            send: _add('site-certificates'),
          ),
  );

  // ─── Label, safety, limits ───

  Widget addLabel() => ReadySheet<List<Choice>>(
    load: () async => _versions(await _api.product(idOf(file['product_id']))),
    builder: (context, versions) {
      final editions = [
        ('$_edition', strings('legal.products.file.labelSame', {'n': _edition}), null),
        ('${_edition + 1}', strings('legal.products.file.labelNext', {'n': _edition + 1}), null),
      ];

      return AskSheet(
        title: _said('addLabel'),
        body: _said('addLabelIntro'),
        action: strings('app.save'),
        held: {
          if (_edition > 0) 'version': editions.first,
          'product_formulation_id': _chosen(versions, mapOf(file['formulation'])['id']),
        },
        asks: (_) => [
          if (_edition > 0)
            pickAsk('version', _said('labelEdition'), choices: editions, required: true),
          asking.language('language', _said('language')),
          severalAsk('elements', _said('shows'), asking.named(_elements, 'legal.products.element')),
          FormAsk.words('text', _said('words'), lines: 3),
          if (versions.isNotEmpty)
            pickAsk('product_formulation_id', _said('labelComposition'), choices: versions),
          asking.paper(_entity),
        ],
        send: _add('labels'),
      );
    },
  );

  Widget addSafety() => AskSheet(
    title: _said('addSafety'),
    body: _said('addSafetyIntro'),
    action: strings('app.save'),
    asks: (_) => [
      pickAsk(
        'kind',
        _shared('kind'),
        choices: asking.named(_safety, 'legal.products.file.safetyKind'),
        required: true,
      ),
      FormAsk.words('title', _said('docTitle'), required: true),
      FormAsk.words('reviewed_by', _said('reviewedBy'), required: true),
      _day('reviewed_on', _said('reviewedOn'), required: true),
      _day('review_due_on', _said('reviewDue')),
      FormAsk.words('summary', _said('summary'), lines: 2),
      asking.paper(_entity),
    ],
    send: _add('safety-documents'),
  );

  Widget addLimit() {
    final rules = _rulesAbout('import', 'limitKind');

    return AskSheet(
      title: _said('addLimit'),
      body: _said('ruleHint'),
      action: strings('app.save'),
      held: {'effective_from': today},
      oneOf: const [
        {'summary', 'summary_ar'},
      ],
      asks: (answers) => [
        pickAsk('legal_rule_version_id', _shared('rule'), choices: rules, required: true),
        ...inBoth(strings, 'summary', _said('limitSays')),
        if (_saidBy((answers['legal_rule_version_id'] as Choice?)?.$1) == 'quota') ...[
          FormAsk.words('quota_quantity', _said('quota'), number: true),
          FormAsk.words('quota_unit', _said('quotaUnit')),
        ],
        _day('effective_from', _shared('from'), required: true),
        _day('effective_to', _shared('until')),
      ],
      send: (body) =>
          _add('import-restrictions')({...body, 'kind': _saidBy(body['legal_rule_version_id'])}),
    );
  }

  // ─── What a market makes of a claim ───

  Widget propose(Json claim) => AskSheet(
    title: _said('suggest'),
    body: _said('suggestIntro'),
    action: strings('app.save'),
    asks: (_) => [
      pickAsk(
        'legal_rule_version_id',
        _said('verdictRule'),
        choices: _rulesAbout('claim', 'verdict'),
        required: true,
      ),
      FormAsk.words('reasoning', _said('reasoning'), lines: 3),
      asking.paper(_entity),
    ],
    send: (body) => _api.suggestVerdict(_id, idOf(claim['claim_id']), {
      ...body,
      'verdict': _saidBy(body['legal_rule_version_id']),
    }),
  );

  RecordAct askVerdict(Json one) => RecordAct.asking(
    _shared('askApproval'),
    () => AskSheet(
      title: _shared('askApproval'),
      body: _shared('askIntro'),
      action: _shared('ask'),
      // It answers with the request and not with the file, which is read again.
      send: (_) async {
        await _api.verdict(_id, idOf(one['id']), 'decision-request');

        return true;
      },
    ),
  );

  RecordAct approveVerdict(Json one) => RecordAct.asking(
    _said('approve'),
    () => AskSheet(
      title: _said('approve'),
      body: _said('approveIntro'),
      action: _said('approve'),
      send: (_) => _api.verdict(_id, idOf(one['id']), 'approve', {
        'approval_id': mapOf(one['approval'])['id'],
      }),
    ),
    primary: true,
  );

  RecordAct rejectVerdict(Json one) => RecordAct.asking(
    _said('reject'),
    () => AskSheet(
      title: _said('rejectTitle'),
      action: _said('reject'),
      danger: true,
      asks: (_) => [FormAsk.words('note', _shared('why'), lines: 2, required: true)],
      send: (body) => _api.verdict(_id, idOf(one['id']), 'reject', body),
    ),
    quiet: true,
  );
}

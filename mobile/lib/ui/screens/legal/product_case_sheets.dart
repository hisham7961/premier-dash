/// The two sheets that begin a case: the report that a product hurt somebody, and the recall, from nothing, from a
/// product or from such a report.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'searched_list.dart' show bothOf;

const sourcesOfReport = [
  'consumer',
  'healthcare_professional',
  'distributor',
  'authority',
  'other',
];
const severitiesOfReport = ['not_known', 'not_serious', 'serious', 'life_threatening', 'fatal'];
const _kindsOfRecall = ['recall', 'field_corrective_action'];

/// A product somebody already has in front of them: its number and its name.
typedef Known = (int, String);

String productWord(AuthController auth, Strings strings) =>
    auth.terminology.term('product', strings('legal.products.product'), arabic: strings.isArabic);

// ─── Recording one ───

FormAsk _productAsk(Strings strings, ProductFilesRepository api) => pickAsk(
  'product_id',
  strings('legal.products.about'),
  required: true,
  search: (words) async => [
    for (final row in rowsOf(
      (await api.products({if (words.isNotEmpty) 'search': words, 'per_page': 20}))['data'],
    ))
      ('${row['id']}', '${row['name']}', row['reference'] as String?),
  ],
);

Json _held(Known? product, List<Choice> holders) => {
  ...Asking.onlyHolder(holders),
  if (product != null) 'product_id': ('${product.$1}', product.$2, null),
};

/// Records that a product hurt somebody, and answers with the report.
Widget reportSheet(BuildContext context, AuthController auth, {Known? product}) {
  final strings = Strings.of(context);
  final asking = Asking(context, auth);
  final api = ProductFilesRepository(auth.api);
  String said(String key) => strings('legal.products.reports.$key');

  return ReadySheet<(List<Choice>, List<Choice>)>(
    load: () => bothOf(asking.holders(), asking.places()),
    builder: (context, known) => AskSheet(
      title: said('add'),
      body: said('addIntro'),
      action: strings('app.save'),
      held: {..._held(product, known.$1), 'reported_on': today},
      // What decides is asked first; who it was and when it happened may be added on the report's own page.
      mayWait: const {'occurred_on', 'patient_description', 'reporter_name', 'reporter_contact'},
      asks: (_) => [
        asking.holder(known.$1),
        _productAsk(strings, api),
        pickAsk(
          'jurisdiction_id',
          strings('legal.products.market'),
          choices: known.$2,
          required: true,
        ),
        pickAsk(
          'severity',
          said('severity'),
          choices: asking.named(severitiesOfReport, 'legal.products.reports.howSerious'),
          required: true,
        ),
        FormAsk.day('reported_on', said('reported'), required: true),
        FormAsk.day('occurred_on', said('occurred')),
        pickAsk(
          'source',
          said('source'),
          choices: asking.named(sourcesOfReport, 'legal.products.reports.kindOfSource'),
          required: true,
        ),
        FormAsk.words('batch', strings('legal.products.one.batch')),
        FormAsk.words('narrative', said('narrative'), lines: 3, required: true),
        FormAsk.words('patient_description', said('patient'), lines: 2),
        FormAsk.words('reporter_name', said('reporterName')),
        FormAsk.words('reporter_contact', said('reporterContact')),
      ],
      send: (body) => api.recordReport(heldBy(body)),
    ),
  );
}

/// Opens a case, from nothing, from a product or from a [report], and answers with it.
Widget recallSheet(BuildContext context, AuthController auth, {Known? product, Json? report}) {
  final strings = Strings.of(context);
  final asking = Asking(context, auth);
  final api = ProductFilesRepository(auth.api);
  String said(String key) => strings('legal.products.recalls.$key');

  return ReadySheet<(List<Choice>, List<Choice>)>(
    load: () => bothOf(asking.holders(), asking.places()),
    builder: (context, known) => AskSheet(
      title: said('add'),
      body: said('addIntro'),
      action: said('addDo'),
      held: {
        ..._held(product, known.$1),
        if (report?['batch'] case final String batch) 'batches': [batch],
      },
      asks: (_) => [
        asking.holder(known.$1),
        _productAsk(strings, api),
        pickAsk(
          'kind',
          strings('legal.shared.kind'),
          choices: asking.named(_kindsOfRecall, 'legal.products.recalls.kind'),
          required: true,
        ),
        FormAsk.words('title', said('title'), required: true),
        FormAsk.words('reason', said('reason'), lines: 3, required: true),
        severalAsk('jurisdiction_ids', said('markets'), known.$2),
        wordsAsk('batches', said('batches')),
      ],
      send: (body) => api.openRecall({
        ...heldBy(body),
        if (report != null) 'product_adverse_event_id': idOf(report['id']),
      }),
    ),
  );
}

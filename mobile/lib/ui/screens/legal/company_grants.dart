/// A permission somebody was given for named companies: its line in a list, and the form that takes it
/// back. It reads the same on a person's own permissions and on the page of who closes each company's
/// books.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart' show UserAdminRepository;
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'market_pieces.dart' show RecordRow;
import 'paper_pieces.dart';

/// Whether it no longer counts, and never will again.
bool grantIsOver(Json grant) => grant['state'] == 'ran_out' || grant['state'] == 'taken_back';

String _said(Strings strings, String key, [Json? args]) =>
    strings('legal.closing.people.$key', args);

class CompanyGrantRow extends StatelessWidget {
  const CompanyGrantRow(this.grant, {super.key, this.whose, this.taking, this.done});

  final Json grant;

  /// Who holds it, where the list is of more than one person.
  final String? whose;

  /// Taking it back, for whoever administers people.
  final RecordAct? taking;
  final Future<void> Function(Object answer)? done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, [Json? args]) => _said(strings, key, args);
    String day(Object? on) => isolated(formatsOf(context).date('${on ?? ''}'));
    String label(Json row) => named(inLanguage(strings, row['label'], row['label_ar']));
    final needs = rowsOf(grant['needs']);
    final ended = mapOrNull(grant['ended']);
    final what = said('what', {
      'what': label(mapOf(grant['permission'])),
      'company': named(mapOf(grant['company'])['name']),
    });

    return RecordRow(
      title: whose ?? what,
      end: StateChip(said('state.${grant['state']}'), switch (grant['state']) {
        'counts' => Signal.positive,
        'begins_later' => Signal.info,
        _ => Signal.none,
      }),
      lines: [
        if (whose != null) what,
        grant['until'] == null
            ? said('noEnd', {'from': day(grant['from'])})
            : said('days', {'from': day(grant['from']), 'until': day(grant['until'])}),
        said('by', {'name': named(grant['given_by']), 'date': day(grant['given_at'])}),
        if (!grantIsOver(grant) && needs.isNotEmpty)
          said('inert', {
            'what': together(strings, [for (final need in needs) label(need)]),
          }),
        if (ended != null)
          grant['state'] == 'taken_back' && ended['by'] != null
              ? said('endedBy', {'name': named(ended['by']), 'date': day(ended['at'])})
              : said('ranOut', {'date': day(ended['at'])}),
        inLanguage(strings, ended?['reason'], ended?['reason_ar']),
      ],
      children: [
        if (grant['purpose'] case final why? when '$why'.trim().isNotEmpty) QuoteText('$why'),
        if (taking case final act?) ActRow([act], done: done),
      ],
    );
  }
}

/// Takes [grant] back from [person], who is named by `{id, name}`.
RecordAct takingBack(Strings strings, AuthController auth, Json grant, Json person) {
  String said(String key, [Json? args]) => _said(strings, key, args);

  return RecordAct.asking(
    said('takeBack'),
    () => FormSheet(
      title: said('takeBack'),
      action: said('takeBack'),
      body: said('takeBackBody', {
        'name': named(person['name']),
        'company': named(mapOf(grant['company'])['name']),
      }),
      danger: true,
      asks: (_) => [FormAsk.words('reason', said('why'), required: true, lines: 3)],
      send: (answers) => UserAdminRepository(auth.api)
          .takeBackForCompany(idOf(person['id']), idOf(grant['id']), '${answers['reason']}'.trim()),
    ),
  );
}

/// A permission somebody was given for named companies: its line in a list, and the form that takes it
/// back. It reads the same on a person's own permissions and on the page of who closes each company's
/// books.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart' show UserAdminRepository;
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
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
    final part = label(mapOf(grant['permission']));
    final company = '${mapOf(grant['company'])['name']}';

    final quiet = context.type.bodySmall;
    final isOver = grantIsOver(grant);
    final purpose = '${grant['purpose'] ?? ''}'.trim();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Headline(
          whose ?? part,
          // What counts now is the usual state, and its lane shows it.
          beside: grant['state'] == 'counts' ? null : NewsMark(said('state.${grant['state']}')),
        ),
        // A company has a line of its own under what is given, so that its name is not broken in the middle.
        if (whose == null)
          NameText(company, style: context.type.bodyMedium)
        else
          ProseText(
            said('what', {'what': part, 'company': named(company)}),
            style: context.type.bodyMedium,
          ),
        ?_lane(context),
        ProseText(
          [
            grant['until'] == null
                ? said('noEnd', {'from': day(grant['from'])})
                : said('days', {'from': day(grant['from']), 'until': day(grant['until'])}),
            said('by', {'name': named(grant['given_by']), 'date': day(grant['given_at'])}),
            if (ended != null)
              grant['state'] == 'taken_back' && ended['by'] != null
                  ? said('endedBy', {'name': named(ended['by']), 'date': day(ended['at'])})
                  : said('ranOut', {'date': day(ended['at'])}),
            ?inLanguage(strings, ended?['reason'], ended?['reason_ar']),
          ].join('\n'),
          style: quiet,
        ),
        if (!isOver && needs.isNotEmpty)
          SaidText((
            text: said('inert', {
              'what': together(strings, [for (final need in needs) label(need)]),
            }),
            tone: Urgency.warning,
          )),
        if (purpose.isNotEmpty) QuoteText(purpose),
        if (taking case final act?) ActRow([act], done: done),
      ],
    );
  }

  /// Its days as a lane up to today and on to its end. One that was taken back ends on that day and not on the last it was
  /// given for. Nothing where a day cannot be read.
  Widget? _lane(BuildContext context) {
    final from = DateTime.tryParse('${grant['from']}');
    final until =
        DateTime.tryParse('${mapOf(grant['ended'])['at']}') ??
        DateTime.tryParse('${grant['until']}');
    final now = Formats.toBusiness(DateTime.now());
    if (from == null || until == null) return null;
    final begins = from.isBefore(now) ? from : now;
    final ends = until.isAfter(now) ? until : now;
    final whole = ends.difference(begins).inHours;
    if (whole <= 0) return null;
    double at(DateTime day) => day.difference(begins).inHours / whole;

    return ExcludeSemantics(
      child: InHue(
        (hues) => hues.orchid,
        child: HoldLane(
          at(from),
          at(until),
          today: at(now),
          how: switch (grant['state']) {
            'counts' => Holding.stands,
            'begins_later' => Holding.ahead,
            _ => Holding.over,
          },
        ),
      ),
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

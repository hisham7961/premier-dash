/// How one tax was worked out for one set of books and one period, step by step, and the workings
/// somebody chose to keep. One that is kept stays as it was after the books and the rules move on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/records.dart' show Company;
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'tax_pieces.dart';
import 'tax_working_pieces.dart';
import 'tax_working_screen.dart';

class TaxWorkingsScreen extends StatelessWidget {
  const TaxWorkingsScreen({super.key, required this.auth, required this.filters, this.now});

  final AuthController auth;
  final FiltersController filters;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxPosition,
    title: Strings.of(context)('legal.taxWork.tabs.working'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    now: now,
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return [
        ...ofTheBooks(context, desk, (book) => [_Working(desk, book, key: ValueKey(book.id))]),
        AsyncSection<Json>(
          title: Strings.of(context)('legal.taxWork.working.kept'),
          load: desk.api.kept,
          builder: (context, answer) => _Kept(desk, rowsOf(answer['data'])),
        ),
      ];
    },
  );
}

/// One of the taxes, worked out as the rules and the books stand now.
class _Working extends StatefulWidget {
  const _Working(this.desk, this.book, {super.key});

  final TaxDesk desk;
  final Company book;

  @override
  State<_Working> createState() => _WorkingState();
}

class _WorkingState extends State<_Working> {
  String _kind = workingKinds.first;

  Json get _about => {'kind': _kind, ...widget.desk.about};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        ChoiceMenu<String>(
          value: _kind,
          label: strings('legal.taxWork.working.which'),
          choices: [for (final kind in workingKinds) (kind, strings('legal.taxWork.kind.$kind'))],
          onChanged: (kind) => setState(() => _kind = kind ?? _kind),
        ),
        AsyncSection<Json>(
          key: ValueKey(_kind),
          rows: 6,
          panel: true,
          load: () => widget.desk.api.working(_about),
          builder: (context, answer) => _shown(context, mapOf(answer['data'])),
        ),
      ],
    );
  }

  Widget _shown(BuildContext context, Json working) {
    final strings = Strings.of(context);
    final scope = coveredBy(context, widget.desk);
    String said(String key) => strings('legal.taxWork.working.$key');
    // It cannot be worked out, or it is not owed here at all. Neither is a tax of nought.
    Widget standing(String key, Object? why, Signal signal) => StandingLead(
      label: strings('legal.taxWork.kind.$_kind'),
      standing: said(key),
      signal: signal,
      why: sentenceOf(strings, why),
      facts: scope,
    );

    if (working['refused'] case final why?) return standing('refused', why, Signal.warning);
    if (working['not_applicable'] case final why?) {
      return standing('notApplicable', why, Signal.none);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        LeadFigure(
          label: said('lead'),
          metric: resultOf(working),
          scope: scope,
          answer: [
            ActRow([_keep(strings)], done: (what) => settled(context, what)),
          ],
        ),
        WorkingBody(
          working: working,
          company: widget.book.displayName,
          rules: rowsOf(working['rules']),
        ),
      ],
    );
  }

  RecordAct _keep(Strings strings) {
    String said(String key) => strings('legal.taxWork.working.$key');

    return RecordAct.asking(
      said('keep'),
      () => AskSheet(
        title: said('keep'),
        body: said('keepBody'),
        action: said('keep'),
        send: (_) async {
          await widget.desk.api.keep(_about);

          return said('keepSaid');
        },
      ),
    );
  }
}

class _Kept extends StatelessWidget {
  const _Kept(this.desk, this.workings);

  final TaxDesk desk;
  final List<Json> workings;

  @override
  Widget build(BuildContext context) => workings.isEmpty
      ? const SizedBox.shrink()
      : Panel(
          title: Strings.of(context)('legal.taxWork.working.kept'),
          rows: [
            for (final one in workings)
              RecordRow(
                title: keptName(context, one),
                lines: [keptBy(context, one)],
                onTap: () => openPage<void>(
                  context,
                  TaxWorkingScreen(auth: desk.auth, filters: desk.filters, id: idOf(one['id'])),
                ),
              ),
          ],
        );
}

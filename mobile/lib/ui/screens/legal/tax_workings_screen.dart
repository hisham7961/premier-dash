/// How one tax was worked out for one set of books and one period, step by step, and the workings
/// somebody chose to keep. One that is kept stays as it was after the books and the rules move on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'filing_pieces.dart' show Book;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'tax_pieces.dart';
import 'tax_working_pieces.dart';
import 'tax_working_screen.dart';

class TaxWorkingsScreen extends StatelessWidget {
  const TaxWorkingsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.kind,
    this.place,
    this.now,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The tax and the place abroad it opens on, where the tax position leads here.
  final String? kind;
  final int? place;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxPosition,
    page: 'legal.taxWorkings',
    title: Strings.of(context)('legal.taxWork.tabs.working'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    now: now,
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return [
        ...ofTheBooks(
          context,
          desk,
          (book) => [
            _Working(desk, book, kind: kind, place: place, key: ValueKey((book.key, desk.entity))),
          ],
        ),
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
  const _Working(this.desk, this.book, {super.key, this.kind, this.place});

  final TaxDesk desk;
  final Book book;
  final String? kind;
  final int? place;

  @override
  State<_Working> createState() => _WorkingState();
}

class _WorkingState extends State<_Working> {
  late String _kind = workingKinds.contains(widget.kind) ? widget.kind! : workingKinds.first;

  /// The entity's own country among the places to choose from. No place has this number.
  static const _home = 0;

  /// A registration abroad, or null for the entity's own country.
  late int? _place = widget.place;

  /// Where else it is registered for this tax in these days, as the last answer said.
  List<Json> _places = const [];

  Json get _about => {'kind': _kind, ...widget.desk.about, 'place': ?_place};

  Future<Json> _ask() async {
    final asked = (_kind, _place);
    final answer = await widget.desk.api.working(_about);
    if (mounted && asked == (_kind, _place)) {
      setState(() => _places = rowsOf(mapOf(answer['data'])['places']));
    }

    return answer;
  }

  @override
  void didUpdateWidget(_Working old) {
    super.didUpdateWidget(old);
    // Another period may have other registrations, so it begins at home.
    if (old.desk.period.from != widget.desk.period.from) _place = null;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ChoiceMenu<String>(
          value: _kind,
          label: strings('legal.taxWork.working.which'),
          choices: [for (final kind in workingKinds) (kind, strings('legal.taxWork.kind.$kind'))],
          onChanged: (kind) => setState(() {
            _kind = kind ?? _kind;
            _place = null;
          }),
        ),
        if (_places.isNotEmpty)
          ChoiceMenu<int>(
            value: _place ?? _home,
            label: strings('legal.taxWork.working.where'),
            choices: [
              (_home, strings('legal.taxWork.working.home')),
              for (final one in _places) (idOf(one['id']), nameOf(strings, one) ?? ''),
            ],
            onChanged: (place) => setState(() => _place = place == _home ? null : place),
          ),
        AsyncSection<Json>(
          key: ValueKey((_kind, _place)),
          rows: 6,
          panel: true,
          load: _ask,
          builder: (context, answer) => _shown(context, mapOf(answer['data'])),
        ),
      ],
    );
  }

  Widget _shown(BuildContext context, Json working) {
    final strings = Strings.of(context);
    final scope = [
      ...coveredBy(context, widget.desk),
      if (nameOf(strings, working['place']) case final place?)
        Fact(strings('legal.taxWork.working.where'), named(place)),
    ];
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
      spacing: Space.two,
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
          company: widget.book.called(strings),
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

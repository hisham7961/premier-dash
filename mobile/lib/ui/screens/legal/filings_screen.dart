/// What one entity files with each authority, or every one the reader may open: the next one to hand
/// in, then every filing with where it stands and what was heard back.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/filings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show DateDue, StateChip;
import 'each_company.dart';
import 'filing_acts.dart';
import 'filing_adjustments_screen.dart';
import 'filing_reports_screen.dart';
import 'filing_screen.dart';
import 'form_asks.dart' show sheetOf;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'main_button.dart';
import 'market_pieces.dart' show RecordRow, Rights, WaysOn;
import 'paper_pieces.dart';
import 'register_at_rest.dart' show StillTakes;
import 'report_line.dart';
import 'searched_list.dart' show FoundList, PagedRows;
import 'signing_pieces.dart' show daysAway;

class FilingsScreen extends StatefulWidget {
  const FilingsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<FilingsScreen> createState() => _FilingsScreenState();
}

class _FilingsScreenState extends State<FilingsScreen> {
  final _register = GlobalKey<_RegisterState>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final auth = widget.auth;

    return LegalPage(
      module: LegalModule.filings,
      title: strings('legal.filing.title'),
      auth: auth,
      filters: widget.filters,
      entity: true,
      several: true,
      follows: const {ViewPart.place, ViewPart.form},
      stillTakes: StillTakes.filed,
      floatingAction: auth.may('tax.prepare_returns')
          ? MainButton(strings('legal.filing.open.title'), () => _register.currentState?.open)
          : null,
      regions: (context, subject) {
        final desk = deskOf(subject, auth, widget.filters);

        return [
          AsyncSection<Json>(
            load: () => desk.filings.list(desk.listed, subject.view),
            panel: true,
            rows: 5,
            builder: (context, answer) =>
                _Register(key: _register, desk: desk, view: subject.view, first: answer),
          ),
          WaysOn([
            if (auth.may('reports.view'))
              (
                title: strings('legal.filing.tabs.reports'),
                figure: null,
                signal: Signal.none,
                page: () => FilingReportsScreen(auth: auth, filters: widget.filters),
              ),
            // They are read with the taxes, which an engagement opens apart from the returns.
            if (auth.may('legal.view_financial_exposure') &&
                auth.may('tax.view_exposure') &&
                desk.opens('tax') &&
                desk.opensWhole('tax_position'))
              (
                title: strings('legal.filing.tabs.adjustments'),
                figure: null,
                signal: Signal.none,
                page: () => FilingAdjustmentsScreen(auth: auth, filters: widget.filters),
              ),
          ]),
          if (!desk.fromOutside)
            ProseText(strings('legal.filing.atDesk'), style: Theme.of(context).textTheme.bodySmall),
          // The last line stays clear of the button that floats over the page.
          if (auth.may('tax.prepare_returns')) const SizedBox(height: 50),
        ];
      },
    );
  }
}

class _Register extends StatefulWidget {
  const _Register({super.key, required this.desk, required this.view, required this.first});

  final Desk desk;
  final Map<String, String> view;

  /// The first page of every filing of the entity, the one due next on top.
  final Json first;

  @override
  State<_Register> createState() => _RegisterState();
}

class _RegisterState extends State<_Register> with Acts {
  String _stage = '';

  Future<void> _read(Json filing) async {
    await widget.desk.openUnder(
      context,
      filing,
      (desk) => FilingScreen(desk: desk, id: idOf(filing['id'])),
      title: Strings.of(context)('legal.filing.title'),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> open() async {
    final (strings, formats) = (Strings.of(context), formatsOf(context));
    Object? made;
    final asked = await act(() async {
      made = await sheetOf(
        context,
        () => widget.desk.filings.options(widget.desk.entityId),
        (options) => openFilingSheet(strings, formats, widget.desk, options),
      );
    });
    if (!mounted) return;
    if (!asked) return sayDone(context, refusals.first);
    if (made case {'id': final Object id}) await _read({'id': id});
  }

  Future<Json> _ask(int page) => widget.desk.filings.list(widget.desk.listed, {
    ...widget.view,
    if (_stage.isNotEmpty) 'status': _stage,
    'page': page,
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(widget.first['meta']);
    final disclaimer = mapOf(meta['disclaimer']);
    String said(String key, [Json? args]) => strings('legal.filing.$key', args);

    // What is left out of the answer, for the one company or for each of them. Filings are kept with
    // the books: some of an entity's may be there and not be this reader's.
    final every = widget.desk.every;
    final answers = every
        ? [for (final company in rowsOf(meta['companies'])) mapOf(company['counts'])]
        : [meta];
    final closed = answers.any((one) => (one['books_closed'] as num? ?? 0) > 0);
    final others = [for (final one in answers) ...listOf(one['books_not_shown'])];
    final each = EachCompany(
      meta,
      desk: widget.desk,
      figures: [
        (label: said('toHandIn'), count: (counts) => counts['to_hand_in'], tone: null),
        (label: said('onRecord'), count: (counts) => counts['total'], tone: null),
      ],
    );

    if (listOf(widget.first['data']).isEmpty) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (every) each,
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: StateBlock(
              state: LoadState.empty,
              title: said('title'),
              body: widget.view.isEmpty || closed
                  ? closed
                        ? said('notOpen')
                        : widget.desk.fromOutside
                        ? strings('legal.portal.assigned.none')
                        : said('none')
                  : strings('legal.view.nothing'),
            ),
          ),
        ],
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        _lead(context, strings, mapOrNull(meta['next'])),
        if (every) each,
        ChoiceMenu<String>(
          value: _stage,
          label: said('stage'),
          choices: [
            ('', said('anyStage')),
            for (final row in rowsOf(meta['statuses']))
              ('${row['key']}', inLanguage(strings, row['label'], row['label_ar']) ?? ''),
          ],
          onChanged: (stage) => setState(() => _stage = stage ?? ''),
        ),
        FoundList(
          title: said('register'),
          all: strings('legal.frame.clearFilters'),
          onAll: null,
          child: AsyncSection<Json>(
            key: ValueKey(_stage),
            initial: _stage.isEmpty ? widget.first : null,
            load: () => _ask(1),
            rows: 4,
            builder: (context, answer) {
              final several =
                  {for (final row in rowsOf(answer['data'])) row['company_id']}.length > 1;

              return PagedRows(
                first: answer,
                page: _ask,
                row: (row) => _filing(context, strings, row, several),
                empty: StateBlock(state: LoadState.empty, body: said('noneLike')),
              );
            },
          ),
        ),
        if (others.isNotEmpty)
          ProseText(
            said('notShown', {
              'names': formatsOf(context).list([for (final name in others) isolated('$name')]),
            }),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        if (closed) ProseText(said('notOpen'), style: Theme.of(context).textTheme.bodySmall),
        ?reportLine(
          context,
          'legal_filings',
          auth: widget.desk.auth,
          filters: widget.desk.filters,
          of: widget.desk.entity,
          every: every,
        ),
        ProseText(
          inLanguage(strings, disclaimer['en'], disclaimer['ar']) ?? '',
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }

  /// The next one to hand in, whatever is chosen below.
  Widget _lead(BuildContext context, Strings strings, Json? next) {
    String said(String key) => strings('legal.filing.$key');

    if (next == null) {
      return LeadFigure(label: said('next'), statement: said('nothingNext'));
    }

    final due = dueOf(next);
    final name = isolated(inLanguage(strings, next['obligation'], next['obligation_ar']) ?? '');

    return LeadFigure(
      label: said('next'),
      day: due == null ? null : isolated(formatsOf(context).date(due)),
      statement: due == null ? name : null,
      answer: [
        if (due == null)
          Text(said('noDate'), style: Theme.of(context).textTheme.bodySmall)
        else
          SaidText(daysAway(strings, due)),
        LinkText(due == null ? said('see') : name, onTap: () => _read(next)),
      ],
      scope: [
        if (widget.desk.whose(strings, next) case final whose?)
          Fact(strings('legal.frame.company'), whose),
        Fact(
          said('period'),
          isolated(inLanguage(strings, next['period'], next['period_ar']) ?? ''),
        ),
        Fact(
          said('authority'),
          isolated(inLanguage(strings, next['authority'], next['authority_ar']) ?? ''),
        ),
        Fact(
          said('stage'),
          inLanguage(strings, next['status_label'], next['status_label_ar']) ?? '',
        ),
      ],
    );
  }

  Widget _filing(BuildContext context, Strings strings, Json row, bool several) {
    final due = dueOf(row);
    final open = !const ['submitted', 'accepted', 'rejected'].contains(row['status']);
    final version = (row['version'] as num?)?.toInt() ?? 1;

    return RecordRow(
      title: isolated(inLanguage(strings, row['obligation'], row['obligation_ar']) ?? ''),
      end: StateChip(
        inLanguage(strings, row['status_label'], row['status_label_ar']) ?? '',
        statusSignal(row['status']),
      ),
      company: widget.desk.whose(strings, row),
      lines: [
        together(strings, [
          isolated(inLanguage(strings, row['period'], row['period_ar']) ?? ''),
          if (version > 1) strings('legal.filing.versionOf', {'n': isolated('$version')}),
        ]),
        isolated(inLanguage(strings, row['authority'], row['authority_ar']) ?? ''),
        if (several && !widget.desk.every)
          isolated(inLanguage(strings, row['company'], row['company_ar']) ?? ''),
        if (due == null) strings('legal.filing.${version > 1 ? 'amendmentUndated' : 'noDate'}'),
      ],
      children: [
        if (due != null) DateDue(due, what: strings('legal.filing.dueOn'), settled: !open),
      ],
      onTap: () => _read(row),
    );
  }
}

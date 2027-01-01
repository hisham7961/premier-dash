/// Contracts being written by one legal entity: the drafts, and the templates they are made from.
///
/// The drafts lead by how far they have come, with the one this reader can go on with gripping into them; the
/// templates are a quieter list beneath. What was signed or put aside is over, and is shown when somebody asks for it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show ProseText;
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'contract_beginning.dart';
import 'contract_pieces.dart';
import 'contract_text_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'main_button.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show HiddenByOpening, PagedRows, hiddenIn, withWhatIsHidden;

class ContractTextsScreen extends StatefulWidget {
  const ContractTextsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ContractTextsScreen> createState() => _ContractTextsScreenState();
}

class _ContractTextsScreenState extends State<ContractTextsScreen> {
  static const _kinds = ['draft', 'template'];

  final _lists = <(int, String), GlobalKey<AsyncSectionState<Json>>>{};

  /// The kinds of which the ended ones are shown as well.
  final _over = <String>{};
  Desk? _desk;

  bool get _mayWrite => widget.auth.user?.can('legal.manage_documents') ?? false;

  /// A list belongs to the company it was asked of. One key for all of them would carry the rows of
  /// the company read before under the name of the next.
  GlobalKey<AsyncSectionState<Json>> _listOf(Desk desk, String kind) =>
      _lists.putIfAbsent((desk.entityId, kind), GlobalKey.new);

  /// Asked again afterwards, both of them: a template approved there is what a draft can begin from.
  Future<void> _open(Desk desk, Json text) async {
    await openPage<void>(context, ContractTextScreen(desk: desk, id: idOf(text['id'])));
    await Future.wait([for (final kind in _kinds) ?_listOf(desk, kind).currentState?.refresh()]);
  }

  Future<void> _begin(Widget Function(Strings strings, Desk desk) sheet) async {
    final desk = _desk;
    if (desk == null) return;

    final made = await showSheet<Json>(context, sheet(Strings.of(context), desk));
    if (made != null && mounted) await _open(desk, made);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.documents,
      page: 'legal.contractTexts',
      title: strings('legal.contractText.title'),
      auth: widget.auth,
      filters: widget.filters,
      entity: true,
      // No engagement opens the drafts of a business to an adviser.
      mainAct: _mayWrite
          ? MainButton(
              strings('legal.contractText.begin.draft'),
              () => _desk == null ? null : () => _begin(draftSheet),
            )
          : null,
      regions: (context, subject) {
        final desk = _desk = Desk(
          auth: widget.auth,
          filters: widget.filters,
          entity: subject.entity,
        );

        return [
          for (final kind in _kinds)
            AsyncSection<Json>(
              key: _listOf(desk, kind),
              load: () => _ask(desk, kind),
              rows: kind == 'draft' ? 5 : 3,
              builder: (context, first) => kind == 'draft'
                  ? _drafts(context, desk, first)
                  : _templates(context, desk, first),
            ),
          // Clear of the button that floats over the last row.
          if (_mayWrite) const SizedBox(height: 50),
        ];
      },
    );
  }

  Future<Json> _ask(Desk desk, String kind, [int page = 1]) async {
    Future<Json> read({required bool withEnded}) =>
        desk.papers.contractTexts({'kind': kind, if (withEnded) 'include_ended': '1'}, page: page);
    final over = _over.contains(kind);
    final answer = await read(withEnded: over);

    return over ? answer : withWhatIsHidden(answer, () => read(withEnded: true));
  }

  Future<void> _turn(Desk desk, String kind) async {
    _over.contains(kind) ? _over.remove(kind) : _over.add(kind);
    await _listOf(desk, kind).currentState?.refresh();
  }

  /// The way to those that are over, and back.
  RecordAct _overOf(Strings strings, Desk desk, String kind) => RecordAct(
    strings('legal.contractText.list.${_over.contains(kind) ? 'hideOver' : 'showOver'}'),
    () async {
      await _turn(desk, kind);

      return null;
    },
    quiet: true,
  );

  /// The drafts by how far they have come. What somebody can go on with now, or what waits for another person, grips
  /// into them and is no row of theirs.
  Widget _drafts(BuildContext context, Desk desk, Json first) {
    final rows = rowsOf(first['data']);
    if (rows.isEmpty) return _none(context, desk, first);

    // Sent back before still being written: somebody has said already what is wrong with it.
    final mine = !_mayWrite
        ? null
        : (rows.where((row) => row['state'] == 'refused').firstOrNull ??
              rows.where((row) => row['state'] == 'in_work').firstOrNull);
    final waiting = mine != null
        ? const <Json>[]
        : [
            for (final row in rows)
              if (row['state'] == 'awaiting_approval') row,
          ];
    final told = {if (mine != null) idOf(mine['id']), for (final row in waiting) idOf(row['id'])};
    final isWhole = ((mapOf(first['meta'])['last_page'] as num?) ?? 1) <= 1;

    return HeldTogether(
      above: (grip) => _OnTheirWay(
        rows,
        count: mapOf(first['meta'])['total'] as num?,
        isWhole: isWhole,
        grip: grip,
        over: _overOf(Strings.of(context), desk, 'draft'),
        others: (agreed) => told.length == rows.length && isWhole
            ? null
            : PagedRows(
                first: first,
                page: (page) => _ask(desk, 'draft', page),
                row: (row) => told.contains(idOf(row['id']))
                    ? const SizedBox.shrink()
                    : ContractRow(row, agreed: agreed, onTap: () => _open(desk, row)),
              ),
      ),
      below: mine != null
          ? (grip) => _GoOn(mine, grip: grip, onOpen: () => _open(desk, mine))
          : waiting.isEmpty
          ? null
          : (grip) => HeldPart(
              grip: grip,
              title: Strings.of(context)('legal.adviser.waitsForApproval'),
              children: [
                for (final row in waiting)
                  ContractRow(row, isStateTold: true, onTap: () => _open(desk, row)),
              ],
            ),
    );
  }

  /// No draft: that none is written, or that there is nothing yet to begin one from.
  Widget _none(BuildContext context, Desk desk, Json first) {
    final strings = Strings.of(context);
    final begin = mapOrNull(mapOf(first['meta'])['begin']);
    // A draft needs a template in use, and whoever writes none is told only that there is no draft.
    final waitsForOne = begin != null && rowsOf(begin['templates']).isEmpty;

    return LeadWords(
      strings('legal.contractText.none.${waitsForOne ? 'templateInUse' : 'draft'}'),
      name: strings('legal.contractText.list.draft'),
      below: hiddenIn(first) > 0
          ? HiddenByOpening(
              hiddenIn(first),
              opensWith: strings('legal.view.notEnded'),
              onAll: () => _turn(desk, 'draft'),
            )
          : null,
    );
  }

  Widget _templates(BuildContext context, Desk desk, Json first) {
    final strings = Strings.of(context);
    String w(String key) => strings('legal.contractText.$key');
    final agreed = agreedOf(context, rowsOf(first['data']));

    return RowPanel(
      title: w('list.template'),
      about: w('list.templateAbout'),
      foot: ActRow([
        if (_mayWrite)
          // Without a single one nothing on this page can begin but this.
          RecordAct(w('begin.template'), () async {
            await _begin(templateSheet);

            return null;
          }, primary: rowsOf(first['data']).isEmpty && hiddenIn(first) == 0),
        _overOf(strings, desk, 'template'),
      ], done: (_) async {}),
      children: [
        if (rowsOf(first['data']).isNotEmpty)
          PagedRows(
            first: first,
            page: (page) => _ask(desk, 'template', page),
            row: (row) => ContractRow(row, agreed: agreed, onTap: () => _open(desk, row)),
          )
        else if (hiddenIn(first) > 0)
          HiddenByOpening(
            hiddenIn(first),
            opensWith: strings('legal.view.notEnded'),
            onAll: () => _turn(desk, 'template'),
          )
        else
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.three),
            child: ProseText(w('none.template'), style: context.type.bodyMedium),
          ),
        if (agreed.isNotEmpty) _Agreed(agreed),
      ],
    );
  }
}

/// What all rows over it are.
class _Agreed extends StatelessWidget {
  const _Agreed(this.lines);

  final List<String> lines;

  @override
  Widget build(BuildContext context) => ProseText(
    lines.join('\n'),
    style: context.type.bodySmall?.copyWith(color: context.shades.text3),
  );
}

/// The drafts on their way of three stretches: how many stand on each, and beneath it every draft on the same three.
class _OnTheirWay extends StatelessWidget {
  const _OnTheirWay(
    this.rows, {
    required this.count,
    required this.isWhole,
    required this.over,
    required this.others,
    this.grip,
  });

  final List<Json> rows;
  final num? count;

  /// False where there are more than are here. How many stand on each stretch is then not known.
  final bool isWhole;
  final RecordAct over;

  /// The rows, given what all of them are. Null where every one of them is told beside.
  final Widget? Function(List<String> agreed) others;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);
        final agreed = agreedOf(context, rows);
        int on(Set<String> states) => rows.where((row) => states.contains(row['state'])).length;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(
              strings('legal.contractText.list.draft'),
              about: strings('legal.contractText.list.draftAbout'),
              beside: isWhole
                  ? null
                  : Text(formats.count(count), style: FigureSize.head.style(context)),
            ),
            if (isWhole)
              // As far apart as the stretches of the ways beneath, so that each count stands over its own.
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 3,
                children: [
                  for (final (name, count) in [
                    ('writing', on(const {'in_work'})),
                    ('approving', on(const {'awaiting_approval', 'refused'})),
                    ('signing', on(const {'approved'})),
                  ])
                    Expanded(
                      child: MergeSemantics(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: Space.one,
                          children: [
                            Text(
                              formats.count(count),
                              style: FigureSize.lead
                                  .style(context)
                                  .copyWith(color: count == 0 ? context.shades.text3 : null),
                            ),
                            Text(
                              strings('legal.contractText.at.$name'),
                              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              ),
            ?others(agreed),
            if (agreed.isNotEmpty) _Agreed(agreed),
            AboveGrip(grip, child: ActRow([over], done: (_) async {})),
          ],
        );
      },
    ),
  );
}

/// The draft this reader can go on with now, and what is still open in it.
class _GoOn extends StatelessWidget {
  const _GoOn(this.text, {required this.onOpen, this.grip});

  final Json text;
  final Future<void> Function() onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return HeldPart(
      grip: grip,
      rank: Rank.signal,
      title: nameOf(strings, text['state_label']) ?? '',
      children: [
        Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              NameText(
                named(titleOf(strings, text) ?? strings('legal.document.nameWithheld')),
                style: context.type.headlineMedium,
              ),
              ProseText(
                [
                  together(strings, stillOpenIn(strings, text)),
                  versionLine(context, text),
                ].where((line) => line.isNotEmpty).join('\n'),
                style: context.type.bodyMedium,
              ),
              Act(
                strings('legal.contractText.goOn'),
                kind: ActKind.main,
                isWide: true,
                onPressed: onOpen,
              ),
            ],
          ),
        ),
      ],
    );
  }
}

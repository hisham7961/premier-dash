/// Contracts being written by one legal entity: the drafts, and the templates they are made from.
///
/// Two lists that are read one after the other. What was signed or put aside is over, and is shown
/// when somebody asks for it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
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
      floatingAction: _mayWrite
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
              builder: (context, first) => _list(context, desk, kind, first),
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

  Widget _list(BuildContext context, Desk desk, String kind, Json first) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String w(String key) => strings('legal.contractText.$key');

    final begin = mapOrNull(mapOf(first['meta'])['begin']);
    // A draft needs a template in use, and whoever writes none is told only that there is no draft.
    final waitsForOne = kind == 'draft' && begin != null && rowsOf(begin['templates']).isEmpty;
    final over = _over.contains(kind);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 3,
              children: [
                Semantics(
                  header: true,
                  child: Text(w('list.$kind'), style: theme.textTheme.titleMedium),
                ),
                ProseText(w('list.${kind}About'), style: theme.textTheme.bodySmall),
              ],
            ),
          ),
          PagedRows(
            first: first,
            page: (page) => _ask(desk, kind, page),
            row: (row) => ContractRow(row, onTap: () => _open(desk, row)),
            empty: hiddenIn(first) > 0
                ? HiddenByOpening(
                    hiddenIn(first),
                    opensWith: strings('legal.view.notEnded'),
                    onAll: () => _turn(desk, kind),
                  )
                : ProseText(
                    w('none.${waitsForOne ? 'templateInUse' : kind}'),
                    style: theme.textTheme.bodyMedium,
                  ),
          ),
          const Divider(),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
            child: ActRow([
              if (kind == 'template' && _mayWrite)
                RecordAct(w('begin.template'), () async {
                  await _begin(templateSheet);

                  return null;
                }),
              RecordAct(w(over ? 'list.hideOver' : 'list.showOver'), () async {
                await _turn(desk, kind);

                return null;
              }, quiet: true),
            ], done: (_) async {}),
          ),
        ],
      ),
    );
  }
}

/// The views of the center somebody kept for themselves: a page, the company, and what it is narrowed to,
/// under a name of their own. Opening one goes to its address, which asks for its rights again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/strategy/strategy_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import 'strategy_links.dart';
import 'strategy_modules.dart';

class SavedViews extends StatefulWidget {
  const SavedViews({
    super.key,
    required this.module,
    required this.auth,
    required this.filters,
    required this.company,
    required this.several,
  });

  final StrategyModule module;
  final AuthController auth;
  final FiltersController filters;
  final int company;

  /// Several companies are in view, and a view belongs to one.
  final bool several;

  @override
  State<SavedViews> createState() => _SavedViewsState();
}

class _SavedViewsState extends State<SavedViews> with Acts {
  final _list = GlobalKey<AsyncSectionState<List<Map<String, dynamic>>>>();

  /// What is typed, and how often something was kept: the field begins anew after that.
  String _name = '';
  int _kept = 0;

  late final _repository = StrategyViewRepository(
    StrategyDesk.ofCompany(widget.auth.api, widget.company),
  );

  /// The page of one record is no list that somebody narrowed.
  bool get _mayKeep => !widget.several && !widget.module.address.contains(':');

  Future<void> _done(Future<void> Function() work, String said) async {
    final words = Strings.of(context)(said);
    if (!await act(work) || !mounted) return;
    sayDone(context, words);
    await _list.currentState?.refresh();
  }

  Future<void> _keep() => _done(() async {
    await _repository.keep(
      name: _name.trim(),
      page: widget.module.page,
      view: widget.filters.strategy.inAddress(widget.module.takes),
    );
    _name = '';
    _kept++;
  }, 'strategy.web.saved.kept');

  /// Where a view leads, or null where this app has no such page or it is not the reader's now.
  Future<void> Function()? _to(BuildContext context, Map<String, dynamic> view) {
    final module = strategyModule('${view['page']}');
    if (module == null) return null;

    return strategyLink(
      context,
      '${Uri(
        path: module.address,
        queryParameters: {
          'entity': '${widget.company}',
          for (final MapEntry(:key, :value) in mapOf(view['view']).entries) key: '$value',
        },
      )}',
      auth: widget.auth,
      filters: widget.filters,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('strategy.web.saved.$key', args);

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.88),
      child: ListView(
        shrinkWrap: true,
        padding: EdgeInsets.fromLTRB(20, 0, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
        children: [
          Text(t('title'), style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 8),
          AsyncSection<List<Map<String, dynamic>>>(
            key: _list,
            load: _repository.views,
            rows: 2,
            builder: (context, views) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (views.isEmpty) ProseText(t('none')),
                for (final view in views) _row(context, strings, view),
              ],
            ),
          ),
          if (_mayKeep) ...[
            const SizedBox(height: 12),
            WordsField(
              key: ValueKey(_kept),
              label: t('name'),
              hint: t('nameHint'),
              onChanged: (words) => _name = words,
            ),
            const SizedBox(height: 12),
            FilledButton(onPressed: busy ? null : _keep, child: Text(t('keep'))),
          ],
          if (refusals.isNotEmpty) ...[const SizedBox(height: 12), RefusalNote(refusals)],
          const SizedBox(height: 12),
          ProseText(
            t(widget.several ? 'notHere' : 'note'),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, Strings strings, Map<String, dynamic> view) {
    final module = strategyModule('${view['page']}');
    final to = _to(context, view);
    final name = isolated('${view['name']}');

    return ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text(name),
      subtitle: Text(
        module == null || to == null ? strings('strategy.web.saved.gone') : strings(module.label),
      ),
      onTap: to == null
          ? null
          : () {
              Navigator.of(context).pop();
              to();
            },
      trailing: IconButton(
        icon: const Icon(Icons.close_rounded),
        tooltip: strings('strategy.web.saved.drop', {'name': name}),
        onPressed: busy
            ? null
            : () => _done(() => _repository.drop(idOf(view['id'])), 'strategy.web.saved.dropped'),
      ),
    );
  }
}

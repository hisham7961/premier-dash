/// The views of a center somebody kept for themselves: a page, whose records it is about, and what it is
/// narrowed to, under a name of their own. Opening one goes to its address, which asks for its rights again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';

class KeptViews extends StatefulWidget {
  const KeptViews({
    super.key,
    required this.words,
    required this.load,
    required this.drop,
    required this.nameOf,
    required this.to,
    required this.note,
    this.keep,
  });

  /// What stands before `title`, `none`, `keep` and the others in the keys of what this says.
  final String words;
  final Future<List<Map<String, dynamic>>> Function() load;
  final Future<void> Function(int id) drop;

  /// The key of the name of a page by its id, or null where this app has no such page.
  final String? Function(String page) nameOf;

  /// Where a view leads, or null where this app has no such page or it is not the reader's now.
  final Future<void> Function()? Function(BuildContext context, Map<String, dynamic> view) to;

  /// The key after [words] of what a view keeps, or of why none is kept here.
  final String note;

  /// Keeps what is in view under a name. Null on a page nobody narrows, as that of one record.
  final Future<void> Function(String name)? keep;

  @override
  State<KeptViews> createState() => _KeptViewsState();
}

class _KeptViewsState extends State<KeptViews> with Acts {
  final _list = GlobalKey<AsyncSectionState<List<Map<String, dynamic>>>>();

  /// What is typed, and how often something was kept: the field begins anew after that.
  String _name = '';
  int _kept = 0;

  Future<void> _done(Future<void> Function() work, String said) async {
    final words = Strings.of(context)('${widget.words}.$said');
    if (!await act(work) || !mounted) return;
    sayDone(context, words);
    await _list.currentState?.refresh();
  }

  Future<void> _keep() => _done(() async {
    await widget.keep!(_name.trim());
    _name = '';
    _kept++;
  }, 'kept');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('${widget.words}.$key', args);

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
            load: widget.load,
            rows: 2,
            builder: (context, views) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (views.isEmpty) ProseText(t('none')),
                for (final view in views) _row(context, strings, view),
              ],
            ),
          ),
          if (widget.keep != null) ...[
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
          ProseText(t(widget.note), style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, Strings strings, Map<String, dynamic> view) {
    final page = widget.nameOf('${view['page']}');
    final to = widget.to(context, view);
    final name = isolated('${view['name']}');

    return ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text(name),
      subtitle: Text(page == null || to == null ? strings('${widget.words}.gone') : strings(page)),
      onTap: to == null
          ? null
          : () {
              Navigator.of(context).pop();
              to();
            },
      trailing: IconButton(
        icon: const Icon(Signs.close),
        tooltip: strings('${widget.words}.drop', {'name': name}),
        onPressed: busy ? null : () => _done(() => widget.drop(idOf(view['id'])), 'dropped'),
      ),
    );
  }
}

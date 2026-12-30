/// One record that was opened: asked for by its number, or not there. Another company's reads the same as
/// one that was removed.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart' show Json;
import '../../../widgets/states.dart';

class RecordSection extends StatelessWidget {
  const RecordSection({
    super.key,
    required this.load,
    required this.builder,
    this.missing,
    this.shape,
  });

  /// What it looks like while it comes, where the page has a shape of its own.
  final Widget? shape;

  final Future<Json> Function() load;
  final Widget Function(BuildContext context, Json one) builder;

  /// Said where it is not here, in words of its own.
  final String? missing;

  @override
  Widget build(BuildContext context) => AsyncSection<Json?>(
    rows: 6,
    panel: true,
    shape: shape,
    load: () async {
      try {
        return await load();
      } catch (thrown) {
        // Asked for together with what stands beside it, several can end at once.
        if (refusalIn(thrown)?.status == 404) return null;
        rethrow;
      }
    },
    builder: (context, one) => one == null
        ? StateBlock(
            state: LoadState.empty,
            title: missing ?? Strings.of(context)('strategy.parts.missing.title'),
            body: Strings.of(context)('strategy.parts.missing.body'),
          )
        : builder(context, one),
  );
}

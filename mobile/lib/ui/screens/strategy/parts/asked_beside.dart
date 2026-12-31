/// What a page reads besides its record. The record stands whole without it: its place is kept while it is on
/// its way, says so with "again" where it failed, and is not there for a reader to whom it is closed.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart' show Json;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';

/// How such an answer stands: here, on its way, failed, or closed to this reader.
class Beside {
  const Beside._({this.said, this.isClosed = false, this.isOffline = false, this.again});

  /// Null until it is here.
  final Json? said;
  final bool isClosed;
  final bool isOffline;

  /// Asks once more. Null unless it failed.
  final VoidCallback? again;

  /// What stands in its place until it is here: the shape of it, or that it failed. Null where it is here, and
  /// where the reader may not have it.
  Widget? place(BuildContext context, {double height = 64}) {
    if (said != null || isClosed) return null;
    if (again == null) {
      return ExcludeSemantics(
        child: Shape(height: height, radius: Corner.inner),
      );
    }
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        ProseText(strings(isOffline ? 'state.offlineBody' : 'state.errorBody')),
        WordLink(strings('app.retry'), onPressed: again!, sign: Signs.sync),
      ],
    );
  }
}

class AskedBeside extends StatefulWidget {
  const AskedBeside({super.key, required this.load, required this.record, required this.builder});

  final Future<Json> Function() load;

  /// The record it stands beside. With another one it is asked for again, and what was here stays until then.
  final Object? record;
  final Widget Function(BuildContext context, Beside answer) builder;

  @override
  State<AskedBeside> createState() => _AskedBesideState();
}

class _AskedBesideState extends State<AskedBeside> {
  Beside _answer = const Beside._();
  int _asked = 0;

  @override
  void initState() {
    super.initState();
    _ask();
  }

  @override
  void didUpdateWidget(AskedBeside old) {
    super.didUpdateWidget(old);
    if (!identical(old.record, widget.record)) _ask();
  }

  Future<void> _ask() async {
    final own = ++_asked;
    void put(Beside answer) {
      if (mounted && own == _asked) setState(() => _answer = answer);
    }

    try {
      put(Beside._(said: await widget.load()));
    } on Exception catch (thrown) {
      final refusal = refusalIn(thrown);
      put(
        refusal?.isForbidden ?? false
            ? const Beside._(isClosed: true)
            : Beside._(isOffline: refusal?.isOffline ?? false, again: _again),
      );
    }
  }

  void _again() {
    setState(() => _answer = const Beside._());
    _ask();
  }

  @override
  Widget build(BuildContext context) => widget.builder(context, _answer);
}

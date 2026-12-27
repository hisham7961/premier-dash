/// One request of the center, for whoever is asked: what it is about in words, and the answer given in the same sheet as
/// everywhere.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/tower_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/paper_pieces.dart' show Desk;
import '../../legal/waiting_changes.dart';
import '../enterprise_page.dart';

class RequestScreen extends StatefulWidget {
  const RequestScreen(this.request, {super.key, required this.auth, required this.filters});

  final int request;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<RequestScreen> createState() => _RequestScreenState();
}

class _RequestScreenState extends State<RequestScreen> {
  /// How often it was read: an answer that was given is read again.
  int _read = 0;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.request',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final repository = TowerRepository(subject.desk);

      return [
        AsyncSection<List<Json>>(
          key: ValueKey('${subject.desk}${widget.request} $_read'),
          rows: 4,
          load: () => repository.waiting(widget.request),
          builder: (context, waiting) => waiting.isNotEmpty
              ? WaitingChanges(
                  waiting,
                  at: repository.requests,
                  desk: Desk(auth: widget.auth, filters: widget.filters, entity: const {}),
                  onDecided: () async => setState(() => _read++),
                )
              : ProseText(Strings.of(context)('enterprise.tower.answered')),
        ),
      ];
    },
  );
}

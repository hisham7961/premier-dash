/// The frame every page of a center stands in: its title, the center's navigation, and what is said in
/// place of the page while it is not its reader's.
library;

import 'package:material_ui/material_ui.dart';

import '../../../state/app_state.dart';
import '../../kit/head.dart';
import '../../kit/panes.dart' show pageRoom;
import '../../widgets/own_page.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'title_of_whom.dart';

class CenterFrame extends StatelessWidget {
  const CenterFrame({
    super.key,
    required this.title,
    required this.auth,
    required this.page,
    required this.nav,
    required this.body,
    this.actions = const [],
    this.whose,
    this.scope,
    this.floatingAction,
    this.foot,
    this.hasSides = false,
  });

  final String title;

  /// Whose records the page reads, under its name in the head: in words, and the press that changes it.
  final HeadChoice? whose;
  final AuthController auth;

  /// The id the server knows the page by.
  final String page;
  final Widget nav;

  /// The page, built only while it is the reader's.
  final WidgetBuilder body;
  final List<Widget> actions;

  /// Whose records are read, in the bar over the page.
  final Widget? scope;
  final Widget? floatingAction;

  /// What stays in reach under the page while it is read.
  final Widget? foot;

  /// It stands in two columns where the window has room for them, and is as wide as those want.
  final bool hasSides;

  @override
  Widget build(BuildContext context) {
    // Asked here as well as by the navigation, because a page is also opened from an alert, a task or
    // a search hit, and a role can be taken away while the page is on the screen. What is turned off
    // for everything this reader can open is still reached by an alert or a link, and says so.
    final isOpen = auth.user?.opens(page) ?? false;

    return Scaffold(
      appBar: HeadBar(
        title: isOpen && whose != null ? TitleOfWhom(title, whose!) : ScreenTitle(title),
        actions: [if (isOpen) ...actions, ?scope],
      ),
      floatingActionButton: isOpen ? floatingAction : null,
      bottomNavigationBar: isOpen ? foot : null,
      body: SectionedPage(
        padding: hasSides ? pageRoom(context, hasSides: true) : null,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            nav,
            if (isOpen)
              body(context)
            else
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 28),
                child: ClosedPage(auth: auth, page: page),
              ),
          ],
        ),
      ),
    );
  }
}

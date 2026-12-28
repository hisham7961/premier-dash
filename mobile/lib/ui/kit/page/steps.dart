/// A form that asks one thing at a time: a question to a page, the way on under the thumb and over the keyboard, and
/// everything that was said once more before it is sent.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart' show ProseText, ScreenTitle;
import '../act.dart';
import '../head.dart';
import '../panes.dart';
import '../rows.dart';
import '../signs.dart';
import '../tile.dart';
import '../touch.dart';

/// One question of a [StepForm], or a few that are answered together.
class FormStep {
  const FormStep(this.asks, {this.about, required this.builder, this.wrong, this.said});

  /// The question.
  final String asks;
  final String? about;
  final WidgetBuilder builder;

  /// Why it cannot go on from here, in words. Null when it can.
  final String? Function()? wrong;

  /// What was answered, by name, for the last look before it is sent.
  final List<(String, String)> Function()? said;
}

class StepForm extends StatefulWidget {
  const StepForm({
    super.key,
    required this.title,
    required this.steps,
    required this.sends,
    required this.onSend,
    this.checkSays,
    this.head,
    this.isChanged = false,
    this.harms = false,
    this.start = 0,
  });

  final String title;
  final List<FormStep> steps;

  /// The words of the act that sends it, a verb and what: "Record the invoice".
  final String sends;

  /// Sends it. What it says is why it was refused, and the form stays. Null is done, and the form closes with true.
  final Future<String?> Function() onSend;

  /// The name of the last look. Left out where no step says what was answered.
  final String? checkSays;

  /// Over every step: the words or the record the form is about.
  final Widget? head;

  /// Something was written here that leaving would lose.
  final bool isChanged;
  final bool harms;
  final int start;

  @override
  State<StepForm> createState() => _StepFormState();
}

class _StepFormState extends State<StepForm> {
  late int _at = widget.start;
  bool _isBack = false;
  bool _isUnderWay = false;
  String? _wrong;

  bool get _hasCheck => widget.steps.any((one) => one.said != null);
  int get _count => widget.steps.length + (_hasCheck ? 1 : 0);
  bool get _isLast => _at == _count - 1;

  void _to(int at) {
    FocusManager.instance.primaryFocus?.unfocus();
    Feel.choose();
    setState(() {
      _isBack = at < _at;
      _at = at;
      _wrong = null;
    });
  }

  Future<void> _on() async {
    if (_at < widget.steps.length) {
      final wrong = widget.steps[_at].wrong?.call();
      if (wrong != null) {
        Feel.refuse();
        setState(() => _wrong = wrong);
        return;
      }
    }
    if (!_isLast) return _to(_at + 1);

    setState(() {
      _isUnderWay = true;
      _wrong = null;
    });
    final refused = await widget.onSend();
    if (!mounted) return;
    setState(() {
      _isUnderWay = false;
      _wrong = refused;
    });
    if (refused != null) {
      Feel.refuse();
    } else {
      Feel.confirm();
      Navigator.of(context).pop(true);
    }
  }

  /// The way back of the phone goes one question back, and leaves the form only from the first.
  Future<void> _back() => _at > 0 ? Future.sync(() => _to(_at - 1)) : _leave();

  Future<void> _leave() async {
    if (!widget.isChanged) return Navigator.of(context).pop();
    final strings = Strings.of(context);
    final leaves = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        content: Text(strings('legal.letter.write.leave')),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(false),
            child: Text(strings('app.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(true),
            child: Text(strings('legal.letter.write.discard')),
          ),
        ],
      ),
    );
    if (leaves == true && mounted) Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isCheck = _at == widget.steps.length;
    final step = isCheck ? null : widget.steps[_at];
    final still = MediaQuery.disableAnimationsOf(context);
    final way = Directionality.of(context) == TextDirection.rtl ? -1.0 : 1.0;
    final room = pageRoom(context, above: Space.two);
    final asks = step?.asks ?? widget.checkSays ?? strings('kit.check');

    return PopScope<Object>(
      canPop: _at == 0 && !widget.isChanged && !_isUnderWay,
      onPopInvokedWithResult: (gone, _) {
        if (!gone && !_isUnderWay) _back();
      },
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(widget.title),
          leading: IconButton(
            icon: const Icon(Signs.close),
            tooltip: strings('app.close'),
            onPressed: _isUnderWay ? null : _leave,
          ),
        ),
        body: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_count > 1)
              Padding(
                padding: EdgeInsets.fromLTRB(room.left + 6, Space.one, room.right + 6, Space.two),
                child: _Way(at: _at, count: _count),
              ),
            Expanded(
              child: AnimatedSwitcher(
                duration: still ? Duration.zero : Time.base,
                switchInCurve: spring,
                switchOutCurve: spring,
                transitionBuilder: (child, coming) {
                  final isComing = child.key == ValueKey(_at);
                  final from = (isComing == _isBack ? -0.12 : 0.12) * way;

                  return FadeTransition(
                    opacity: coming,
                    child: SlideTransition(
                      position: Tween(begin: Offset(from, 0), end: Offset.zero).animate(coming),
                      child: child,
                    ),
                  );
                },
                child: ListView(
                  key: ValueKey(_at),
                  padding: EdgeInsets.fromLTRB(room.left, Space.two, room.right, Space.five),
                  children: [
                    if (widget.head case final head?) ...[head, const SizedBox(height: Space.four)],
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 6),
                      child: Semantics(
                        header: true,
                        liveRegion: true,
                        child: ProseText(asks, style: context.type.headlineSmall),
                      ),
                    ),
                    if (step?.about case final about?)
                      Padding(
                        padding: const EdgeInsets.fromLTRB(6, Space.one, 6, 0),
                        child: ProseText(
                          about,
                          style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                        ),
                      ),
                    const SizedBox(height: Space.four),
                    if (step != null)
                      Builder(builder: step.builder)
                    else
                      RowSheet(
                        children: [
                          for (final (index, one) in widget.steps.indexed)
                            for (final (name, said)
                                in one.said?.call() ?? const <(String, String)>[])
                              EntryRow(
                                name: said,
                                about: name,
                                goesOn: true,
                                onTap: () => _to(index),
                              ),
                        ],
                      ),
                  ],
                ),
              ),
            ),
            SafeArea(
              top: false,
              child: Padding(
                padding: EdgeInsets.fromLTRB(room.left, Space.two, room.right, Space.three),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    if (_wrong case final wrong?)
                      Semantics(
                        liveRegion: true,
                        child: Ground(
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            spacing: Space.two,
                            children: [
                              Icon(Signs.alert, size: 18, color: context.shades.critical),
                              Expanded(
                                child: ProseText(
                                  wrong,
                                  style: context.type.bodyMedium?.copyWith(
                                    color: context.shades.critical,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    Row(
                      spacing: Space.two,
                      children: [
                        if (_at > 0)
                          RoundAct(
                            Signs.goBack,
                            says: strings('kit.back'),
                            size: 50,
                            onPressed: _isUnderWay ? null : () => _to(_at - 1),
                          ),
                        Expanded(
                          child: Act(
                            _isLast ? widget.sends : strings('kit.next'),
                            kind: _isLast && !widget.harms ? ActKind.main : ActKind.bone,
                            harms: _isLast && widget.harms,
                            isWide: true,
                            isUnderWay: _isUnderWay,
                            onPressed: _isUnderWay ? null : _on,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// How far the form is: a piece of a line for each step.
class _Way extends StatelessWidget {
  const _Way({required this.at, required this.count});

  final int at;
  final int count;

  @override
  Widget build(BuildContext context) => Semantics(
    label: Strings.of(context)('kit.step', {'at': at + 1, 'all': count}),
    child: Row(
      spacing: Space.one,
      children: [
        for (var index = 0; index < count; index++)
          Expanded(
            child: AnimatedContainer(
              duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.base,
              curve: spring,
              height: 4,
              decoration: BoxDecoration(
                color: index <= at ? context.shades.bone : context.shades.edge,
                borderRadius: BorderRadius.circular(Corner.pill),
              ),
            ),
          ),
      ],
    ),
  );
}

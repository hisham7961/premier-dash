/// What a full floor costs: sixty people drawn anew each frame while somebody walks, and nothing at all while
/// nobody does. The time is that of the drawing commands on this machine without a graphics card, in the slow mode of
/// tests, so a phone is faster; `OFFICE_FRAMES=1 flutter test test/office_frames_test.dart` writes it.
library;

import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/office/picture.dart';
import 'package:premier_dashboard/models/office/plan.dart';
import 'package:premier_dashboard/ui/office/floor_drawing.dart';
import 'package:premier_dashboard/ui/office/office_kit.dart';
import 'package:premier_dashboard/ui/office/office_life.dart';

import 'office_people.dart';
import 'workforce_kept.dart';

void main() {
  testWidgets(
    'a floor with sixty people is drawn within a part of a frame, and rests when nobody walks',
    (tester) async {
      final told = <String>[];
      await tester.runAsync(() async {
        final kit = await OfficeKit.load(rootBundle);
        final picture = OfficePicture(
          mapOf(
            peopled(mapOf(kept('houses')['group']), kit.furniture, many: 62, floor: 'f1')['data'],
          ),
        );
        final house = HousePlan(picture.layout!, kit.furniture);
        final floor = house.floors.first;
        final life = OfficeLife(house, kit, tester)..show(picture);
        final people = life.on('f1');
        // Whoever is off duty is not in the picture.
        expect(people, hasLength(60));
        expect(life.isAnybodyWalking, isFalse);
        expect(
          tester.binding.hasScheduledFrame,
          isFalse,
          reason: 'nothing is drawn while nobody walks',
        );

        final watch = Stopwatch()..start();
        await kit.bring('floor', people.map((one) => one.wears));
        told.add('pictures of everybody read in ${watch.elapsedMilliseconds} ms');
        watch.reset();
        final drawing = FloorDrawing(kit, floor, 'floor');
        await drawing.become(FloorState(works: life.works, meets: const {}, isEvening: true));
        told.add(
          'walls, furniture and light of the evening once in ${watch.elapsedMilliseconds} ms',
        );

        final (commands, pixels) = (<int>[], <int>[]);
        for (var frame = 0; frame < 160; frame++) {
          final recorder = ui.PictureRecorder();
          final canvas = ui.Canvas(recorder)
            ..scale(1170 / drawing.bounds.width)
            ..translate(-drawing.bounds.left, -drawing.bounds.top);
          watch.reset();
          drawing.paint(canvas, people);
          if (frame >= 40) commands.add(watch.elapsedMicroseconds);
          final drawn = recorder.endRecording();
          if (frame % 20 == 0) {
            watch.reset();
            (await drawn.toImage(
              1170,
              (drawing.bounds.height * 1170 / drawing.bounds.width).round(),
            )).dispose();
            pixels.add(watch.elapsedMilliseconds);
          }
          drawn.dispose();
        }
        commands.sort();
        pixels.sort();
        told.add(
          'one frame of 60 people: commands ${commands[60]} us (the slowest of 120: ${commands.last}), '
          'pixels at 1170 wide by the processor alone ${pixels[pixels.length ~/ 2]} ms',
        );
        expect(commands[60], lessThan(8000), reason: told.join('\n'));
        life.dispose();
        drawing.dispose();
      });
      if (Platform.environment['OFFICE_FRAMES'] == '1') stdout.writeln(told.join('\n'));
    },
  );
}

/// How a file gets from this phone into a request: chosen from its files, or photographed.
///
/// One way for every screen that takes a file. What the server accepts is the list a chooser offers;
/// it decides again from the bytes whatever is chosen.
library;

import 'dart:io';

import 'package:file_selector/file_selector.dart';
import 'package:image_picker/image_picker.dart';

class ChosenFile {
  const ChosenFile({
    required this.path,
    required this.name,
    required this.bytes,
    this.photographed = false,
  });

  final String path;
  final String name;
  final int bytes;

  /// Taken here a moment ago, so the copy on this phone is the only one there is of it.
  final bool photographed;

  /// Removes the picture once it is filed. A photograph of a paper is as private as the paper, and
  /// the app's own folder is not where the company keeps its papers.
  Future<void> forget() async {
    if (!photographed) return;

    try {
      await File(path).delete();
    } on FileSystemException {
      // The system clears that folder itself when it wants the room.
    }
  }
}

class FileSource {
  const FileSource();

  /// Replaced by a test, which has no files to choose from and no camera.
  static FileSource instance = const FileSource();

  /// What iOS calls each kind. Its chooser takes no extensions, and throws at a group that names
  /// nothing else.
  static const _uniformTypes = {
    'pdf': 'com.adobe.pdf',
    'docx': 'org.openxmlformats.wordprocessingml.document',
    'xlsx': 'org.openxmlformats.spreadsheetml.sheet',
    'ods': 'org.oasis-open.opendocument.spreadsheet',
    'csv': 'public.comma-separated-values-text',
    'tsv': 'public.tab-separated-values-text',
    'txt': 'public.plain-text',
    'md': 'net.daringfireball.markdown',
    'json': 'public.json',
    'png': 'public.png',
    'jpg': 'public.jpeg',
    'jpeg': 'public.jpeg',
    'gif': 'com.compuserve.gif',
    'webp': 'org.webmproject.webp',
    'heic': 'public.heic',
    'tif': 'public.tiff',
    'tiff': 'public.tiff',
    'bmp': 'com.microsoft.bmp',
  };

  /// The kinds a chooser offers, said the way each platform reads them.
  static XTypeGroup kindsOf(List<String> extensions) => XTypeGroup(
    label: 'Premier',
    extensions: extensions,
    // A kind this list does not know offers every file: the server still turns down what it does
    // not take, and a file that cannot be chosen at all is a refusal nobody explains.
    uniformTypeIdentifiers: {
      for (final extension in extensions) _uniformTypes[extension] ?? 'public.data',
    }.toList(),
  );

  /// Null when the reader thinks better of it.
  Future<ChosenFile?> choose(List<String> extensions) async {
    final picked = await openFile(acceptedTypeGroups: [kindsOf(extensions)]);

    return picked == null
        ? null
        : ChosenFile(path: picked.path, name: picked.name, bytes: await picked.length());
  }

  bool get hasCamera => ImagePicker().supportsImageSource(ImageSource.camera);

  /// A page as a picture: sharp enough to read small print, and within what the server takes.
  Future<ChosenFile?> photograph() async {
    final taken = await ImagePicker().pickImage(
      source: ImageSource.camera,
      maxWidth: 3200,
      maxHeight: 3200,
      imageQuality: 85,
      requestFullMetadata: false,
    );

    return taken == null
        ? null
        : ChosenFile(
            path: taken.path,
            name: taken.name,
            bytes: await taken.length(),
            photographed: true,
          );
  }
}

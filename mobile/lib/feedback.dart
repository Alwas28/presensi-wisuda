import 'dart:async';

import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/services.dart';

enum ScanSound { success, select, error }

/// Sound and vibration, so officers know the result without looking at the screen.
class ScanFeedback {
  final Map<ScanSound, AudioPlayer> _players = {};

  Future<void> play(ScanSound sound) async {
    unawaited(
      sound == ScanSound.error
          ? HapticFeedback.vibrate()
          : HapticFeedback.mediumImpact(),
    );

    try {
      final player = _players[sound] ??= AudioPlayer();
      await player.stop();
      await player.play(AssetSource('sounds/${sound.name}.wav'));
    } on Exception {
      // Sound is optional; the colored result is always shown.
    }
  }

  void dispose() {
    for (final player in _players.values) {
      unawaited(player.dispose());
    }
  }
}

import 'dart:convert';

import 'package:crypto/crypto.dart';

import 'models.dart';

/// What an officer scanned or typed: a QR link, a bare token, or the printed 8-character code.
class Credential {
  Credential._(this.tokenHash, this.code);

  factory Credential.parse(String raw) {
    var value = raw.trim();
    final link = RegExp(r'/i/([A-Za-z0-9]+)').firstMatch(value);

    if (link != null) {
      value = link.group(1)!;
    }

    return Credential._(
      sha256.convert(utf8.encode(value)).toString(),
      RegExp(r'^[A-Za-z0-9]{8}$').hasMatch(value) ? value.toUpperCase() : null,
    );
  }

  final String tokenHash;
  final String? code;
}

class ScanDecision {
  const ScanDecision.allowed(this.eligible) : title = null, message = null;

  const ScanDecision.blocked(this.title, this.message) : eligible = const [];

  final List<Attendee> eligible;
  final String? title;
  final String? message;

  bool get isAllowed => eligible.isNotEmpty;
}

/// Offset of the server's time zone. Phones may be set to another zone, yet every
/// officer and the web dashboard must read the same clock.
Duration? venueUtcOffset;

DateTime toVenueTime(DateTime time) =>
    venueUtcOffset == null ? time.toLocal() : time.toUtc().add(venueUtcOffset!);

String formatClock(DateTime time) {
  final local = toVenueTime(time);

  return '${local.hour.toString().padLeft(2, '0')}:${local.minute.toString().padLeft(2, '0')}';
}

/// Whether one person may be recorded for this action.
bool isEligible(Attendee attendee, ScanAction action, EventInfo event) =>
    switch (action) {
      ScanAction.checkIn =>
        attendee.presence == Presence.notArrived ||
            (event.allowReentry && attendee.presence == Presence.outside),
      ScanAction.checkOut => attendee.presence == Presence.inside,
      ScanAction.consumption => attendee.consumptionTakenAt == null,
    };

/// Packages this invitation may still take.
int remainingPackages(Invitation invitation, EventInfo event) =>
    event.maxConsumption -
    invitation.attendees.where((a) => a.consumptionTakenAt != null).length;

/// "2 paket diambil pukul 08:10" for events that do not record names.
String _countSummary(List<DateTime> times, String unit, String verb) {
  if (times.isEmpty) {
    return '';
  }

  times.sort();
  final first = formatClock(times.first);
  final last = formatClock(times.last);

  return '${times.length} $unit $verb pukul ${first == last ? first : '$first dan $last'}';
}

/// Decide on the phone, without network, following the same rules as the web scanner.
ScanDecision decide(
  Invitation invitation,
  ScanAction action,
  EventInfo event,
  DateTime now,
) {
  if (invitation.status == 'revoked') {
    return const ScanDecision.blocked(
      'Undangan dicabut',
      'Arahkan tamu ke panitia.',
    );
  }

  if (invitation.expiresAt != null && invitation.expiresAt!.isBefore(now)) {
    return const ScanDecision.blocked(
      'Undangan kedaluwarsa',
      'Minta verifikasi panitia.',
    );
  }

  final eligible = [
    for (final attendee in invitation.attendees)
      if (isEligible(attendee, action, event)) attendee,
  ];

  if (action == ScanAction.consumption) {
    if (eligible.isEmpty || remainingPackages(invitation, event) <= 0) {
      if (!event.namedAttendees) {
        return ScanDecision.blocked(
          'Konsumsi sudah diambil',
          _countSummary(
            [
              for (final a in invitation.attendees)
                if (a.consumptionTakenAt != null) a.consumptionTakenAt!,
            ],
            'paket',
            'diambil',
          ),
        );
      }

      final taken = [
        for (final a in invitation.attendees)
          if (a.consumptionTakenAt != null)
            '${a.name} pukul ${formatClock(a.consumptionTakenAt!)}',
      ];

      return ScanDecision.blocked('Konsumsi sudah diambil', taken.join('\n'));
    }

    return ScanDecision.allowed(eligible);
  }

  if (eligible.isNotEmpty) {
    return ScanDecision.allowed(eligible);
  }

  if (action == ScanAction.checkOut) {
    return const ScanDecision.blocked(
      'Tidak ada yang di dalam',
      'Belum ada anggota undangan ini yang tercatat masuk.',
    );
  }

  if (invitation.attendees.any((a) => a.presence == Presence.outside)) {
    return const ScanDecision.blocked(
      'Tidak boleh masuk ulang',
      'Event ini tidak mengizinkan tamu masuk kembali.',
    );
  }

  if (!event.namedAttendees) {
    return ScanDecision.blocked(
      'Sudah masuk',
      _countSummary(
        [
          for (final a in invitation.attendees)
            ?(a.lastMovementAt ?? a.firstCheckedInAt),
        ],
        'orang',
        'masuk',
      ),
    );
  }

  return ScanDecision.blocked(
    'Sudah masuk',
    [
      for (final a in invitation.attendees)
        a.firstCheckedInAt == null
            ? a.name
            : '${a.name} pukul ${formatClock(a.lastMovementAt ?? a.firstCheckedInAt!)}',
    ].join('\n'),
  );
}

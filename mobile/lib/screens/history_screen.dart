import 'package:material_ui/material_ui.dart';

import '../app_controller.dart';
import '../models.dart';
import '../scan_rules.dart';

class HistoryScreen extends StatelessWidget {
  const HistoryScreen({super.key, required this.controller});

  final AppController controller;

  @override
  Widget build(BuildContext context) => FutureBuilder<List<ScanRecord>>(
    // The parent rebuilds on every change, which reloads this short list.
    future: controller.store.history(),
    builder: (context, snapshot) {
      final records = snapshot.data;

      if (records == null) {
        return const SizedBox.shrink();
      }

      if (records.isEmpty) {
        return const Center(child: Text('Belum ada scan di HP ini.'));
      }

      return ListView.separated(
        padding: const EdgeInsets.only(bottom: 48),
        itemCount: records.length,
        separatorBuilder: (_, _) => const Divider(height: 1),
        itemBuilder: (context, index) => _HistoryTile(record: records[index]),
      );
    },
  );
}

class _HistoryTile extends StatelessWidget {
  const _HistoryTile({required this.record});

  final ScanRecord record;

  @override
  Widget build(BuildContext context) {
    final (icon, color, label) = switch (record.status) {
      'pending' => (Icons.schedule, const Color(0xFFB45309), 'Belum terkirim'),
      'accepted' when record.needsAttention => (
        Icons.warning_amber,
        const Color(0xFFB91C1C),
        record.message ?? 'Sebagian ganda',
      ),
      'accepted' => (Icons.check_circle, const Color(0xFF15803D), 'Terkirim'),
      _ => (
        Icons.warning_amber,
        const Color(0xFFB91C1C),
        record.message ?? 'Scan ganda',
      ),
    };

    return ListTile(
      tileColor: record.needsAttention ? const Color(0xFFFEF2F2) : Colors.white,
      leading: Icon(icon, color: color),
      title: Text(
        describePeople(
          record.guestName,
          record.attendeeNames,
          unit: record.action == ScanAction.consumption ? 'paket' : 'orang',
        ),
      ),
      subtitle: Text(
        '${record.action.label} · $label',
        style: TextStyle(color: color),
      ),
      trailing: Text(formatClock(record.scannedAt)),
    );
  }
}

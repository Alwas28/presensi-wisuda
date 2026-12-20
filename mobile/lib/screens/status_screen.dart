import 'package:material_ui/material_ui.dart';

import '../api_client.dart';
import '../app_controller.dart';
import '../scan_rules.dart';
import 'assignment_screen.dart';

class StatusScreen extends StatelessWidget {
  const StatusScreen({super.key, required this.controller});

  final AppController controller;

  String _time(DateTime? time) {
    if (time == null) {
      return 'Belum pernah';
    }

    final local = toVenueTime(time);

    return '${local.day}/${local.month} ${formatClock(time)}';
  }

  Future<void> _logout(BuildContext context) async {
    final messenger = ScaffoldMessenger.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Keluar dari akun?'),
        content: const Text(
          'Data tamu di HP ini dihapus. Untuk scan lagi, Anda perlu jaringan untuk login dan mengunduh ulang.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Batal'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Keluar'),
          ),
        ],
      ),
    );

    if (confirmed != true) {
      return;
    }

    try {
      await controller.logout();
    } on ApiException catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final stats = controller.stats;
    final rows = [
      ('Belum terkirim', '${stats.pending} scan'),
      ('Sinkron terakhir', _time(controller.lastSyncAt)),
      ('Data tamu diunduh', _time(controller.lastDownloadAt)),
      ('Undangan di HP', '${stats.invitations} (${stats.people} orang)'),
      ('Hadir', '${stats.present} orang'),
      ('Konsumsi diambil', '${stats.consumption} paket'),
      ('Petugas', controller.userName),
      ('Nama HP', controller.deviceName),
      ('Server', controller.serverAddress),
    ];

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 56),
      children: [
        Card(
          color: Colors.white,
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              children: [
                for (final (label, value) in rows)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 7),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(child: Text(label)),
                        const SizedBox(width: 12),
                        Flexible(
                          child: Text(
                            value,
                            textAlign: TextAlign.end,
                            style: const TextStyle(fontWeight: FontWeight.w600),
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ),
        if (controller.problem != null)
          Padding(
            padding: const EdgeInsets.all(8),
            child: Text(
              controller.problem!,
              style: const TextStyle(color: Color(0xFFB45309)),
            ),
          ),
        const SizedBox(height: 12),
        FilledButton.icon(
          onPressed: controller.syncing || !controller.hasSession
              ? null
              : () => controller.syncNow(download: true),
          icon: const Icon(Icons.sync),
          label: Text(
            controller.syncing ? 'Menyinkronkan…' : 'Sinkronkan sekarang',
          ),
        ),
        const SizedBox(height: 12),
        OutlinedButton(
          style: OutlinedButton.styleFrom(
            minimumSize: const Size.fromHeight(48),
          ),
          onPressed: () => Navigator.of(context).push(
            MaterialPageRoute<void>(
              builder: (_) => AssignmentScreen(controller: controller),
            ),
          ),
          child: const Text('Ganti event atau tugas'),
        ),
        const SizedBox(height: 4),
        TextButton(
          onPressed: () => _logout(context),
          child: const Text('Keluar dari akun'),
        ),
      ],
    );
  }
}

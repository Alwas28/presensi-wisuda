import 'package:material_ui/material_ui.dart';

import '../api_client.dart';
import '../app_controller.dart';
import '../models.dart';

/// Choose the event and what this phone does there. Needs the network.
class AssignmentScreen extends StatefulWidget {
  const AssignmentScreen({super.key, required this.controller});

  final AppController controller;

  @override
  State<AssignmentScreen> createState() => _AssignmentScreenState();
}

class _AssignmentScreenState extends State<AssignmentScreen> {
  List<EventInfo>? _events;
  EventInfo? _event;
  late ScanTask _task = widget.controller.task ?? ScanTask.arrival;
  int? _gateId;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _events = null;
      _error = null;
    });

    try {
      final events = await widget.controller.fetchEvents();
      final active = events.where((e) => e.isActive).toList();
      final current = widget.controller.event?.id;

      _events = events;
      _event =
          active.where((e) => e.id == current).firstOrNull ??
          (active.length == 1 ? active.first : null);
      _selectDefaultGate();
    } on Exception catch (error) {
      _error = '$error';
    }

    if (mounted) {
      setState(() {});
    }
  }

  void _selectDefaultGate() {
    final gates = _event?.gates ?? const <Gate>[];
    final current = widget.controller.gate?.id;
    _gateId = gates.any((g) => g.id == current)
        ? current
        : gates.firstOrNull?.id;
  }

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      final gate = _task == ScanTask.arrival
          ? _event!.gates.where((g) => g.id == _gateId).firstOrNull
          : null;
      await widget.controller.assign(_event!, _task, gate);

      if (mounted && Navigator.of(context).canPop()) {
        Navigator.of(context).pop();
      }
    } on Exception catch (error) {
      _error = '$error';
    }

    if (mounted) {
      setState(() => _busy = false);
    }
  }

  Future<void> _logout() async {
    try {
      await widget.controller.logout();
    } on ApiException catch (error) {
      setState(() => _error = error.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final events = _events;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Pilih event dan tugas'),
        actions: [
          IconButton(
            tooltip: 'Muat ulang',
            onPressed: _load,
            icon: const Icon(Icons.refresh),
          ),
          if (widget.controller.event == null)
            IconButton(
              tooltip: 'Keluar akun',
              onPressed: _logout,
              icon: const Icon(Icons.logout),
            ),
        ],
      ),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            Text('Event', style: theme.textTheme.titleMedium),
            const SizedBox(height: 8),
            if (events == null && _error == null)
              const Padding(
                padding: EdgeInsets.all(32),
                child: Center(child: CircularProgressIndicator()),
              ),
            if (events != null && events.isEmpty)
              const Text(
                'Belum ada event untuk akun ini. Minta admin menugaskan Anda.',
              ),
            for (final event in events ?? const <EventInfo>[])
              _Choice(
                title: event.name,
                subtitle: event.isActive
                    ? '${event.invitationsCount} undangan${event.venue == null ? '' : ' · ${event.venue}'}'
                    : 'Belum aktif. Admin harus mengaktifkannya di web.',
                selected: _event?.id == event.id,
                onTap: event.isActive
                    ? () => setState(() {
                        _event = event;
                        _selectDefaultGate();
                      })
                    : null,
              ),
            const SizedBox(height: 20),
            Text('Tugas HP ini', style: theme.textTheme.titleMedium),
            const SizedBox(height: 8),
            _Choice(
              title: 'Kedatangan',
              subtitle: 'Catat tamu masuk dan izin keluar.',
              selected: _task == ScanTask.arrival,
              onTap: () => setState(() => _task = ScanTask.arrival),
            ),
            _Choice(
              title: 'Konsumsi',
              subtitle: 'Catat paket konsumsi. Hanya satu HP per event.',
              selected: _task == ScanTask.consumption,
              onTap: () => setState(() => _task = ScanTask.consumption),
            ),
            if (_task == ScanTask.arrival &&
                (_event?.gates.isNotEmpty ?? false)) ...[
              const SizedBox(height: 20),
              Text('Pintu', style: theme.textTheme.titleMedium),
              const SizedBox(height: 8),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final gate in _event!.gates)
                    ChoiceChip(
                      label: Text(gate.name),
                      selected: _gateId == gate.id,
                      onSelected: (_) => setState(() => _gateId = gate.id),
                    ),
                ],
              ),
            ],
            if (_error != null) ...[
              const SizedBox(height: 20),
              Text(_error!, style: TextStyle(color: theme.colorScheme.error)),
            ],
            const SizedBox(height: 28),
            FilledButton(
              onPressed: _event == null || _busy ? null : _submit,
              child: Text(_busy ? 'Menyimpan…' : 'Mulai dan unduh data tamu'),
            ),
          ],
        ),
      ),
    );
  }
}

class _Choice extends StatelessWidget {
  const _Choice({
    required this.title,
    required this.subtitle,
    required this.selected,
    required this.onTap,
  });

  final String title;
  final String subtitle;
  final bool selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;

    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        enabled: onTap != null,
        onTap: onTap,
        selected: selected,
        tileColor: Colors.white,
        selectedTileColor: colors.primaryContainer.withValues(alpha: 0.4),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(12),
          side: BorderSide(
            color: selected ? colors.primary : colors.outlineVariant,
            width: selected ? 2 : 1,
          ),
        ),
        leading: Icon(
          selected ? Icons.radio_button_checked : Icons.radio_button_off,
        ),
        title: Text(title, style: const TextStyle(fontWeight: FontWeight.w600)),
        subtitle: Text(subtitle),
      ),
    );
  }
}

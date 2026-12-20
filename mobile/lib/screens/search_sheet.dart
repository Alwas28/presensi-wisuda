import 'package:material_ui/material_ui.dart';

import '../local_store.dart';
import '../models.dart';

/// Find a guest without a QR. Searches the guest list on the phone, so it works offline.
class SearchSheet extends StatefulWidget {
  const SearchSheet({super.key, required this.store});

  final LocalStore store;

  @override
  State<SearchSheet> createState() => _SearchSheetState();
}

class _SearchSheetState extends State<SearchSheet> {
  List<Invitation> _results = const [];
  String _text = '';

  Future<void> _search(String text) async {
    _text = text;
    final results = text.trim().length < 2
        ? const <Invitation>[]
        : await widget.store.search(text);

    // A slower answer for older text must not replace the newest one.
    if (mounted && text == _text) {
      setState(() => _results = results);
    }
  }

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
    child: SizedBox(
      height: MediaQuery.sizeOf(context).height * 0.75,
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.all(16),
            child: TextField(
              autofocus: true,
              onChanged: _search,
              decoration: const InputDecoration(
                labelText: 'Nama, NIM, atau kode undangan',
                prefixIcon: Icon(Icons.search),
              ),
            ),
          ),
          Expanded(
            child: _results.isEmpty
                ? Center(
                    child: Text(
                      _text.trim().length < 2
                          ? 'Ketik minimal 2 huruf atau angka.'
                          : 'Tidak ditemukan.',
                    ),
                  )
                : ListView(
                    children: [
                      for (final invitation in _results)
                        ListTile(
                          title: Text(invitation.name),
                          subtitle: Text(
                            '${invitation.idLabel} · ${describePeople(invitation.name, [for (final a in invitation.attendees) a.name], withGuest: false)}',
                          ),
                          onTap: () => Navigator.pop(context, invitation),
                        ),
                    ],
                  ),
          ),
        ],
      ),
    ),
  );
}

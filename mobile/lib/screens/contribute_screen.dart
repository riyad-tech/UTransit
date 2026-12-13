import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../services/api_client.dart';
import '../services/gps_contributor_service.dart';
import 'login_screen.dart';

class ContributeScreen extends StatefulWidget {
  final UTransitApiClient api;

  const ContributeScreen({super.key, required this.api});

  @override
  State<ContributeScreen> createState() => _ContributeScreenState();
}

class _ContributeScreenState extends State<ContributeScreen> {
  List<dynamic> _buses = [];
  int? _selectedBusId;
  bool _confirmedOnBus = false;
  bool _privacyAccepted = false;

  @override
  void initState() {
    super.initState();
    widget.api.fetchActiveBuses().then((list) {
      if (!mounted) return;
      setState(() {
        _buses = list;
        if (list.isNotEmpty) {
          _selectedBusId = list.first['id'] as int;
        }
      });
    });
  }

  @override
  Widget build(BuildContext context) {
    final gps = context.watch<GpsContributorService>();

    return Scaffold(
      appBar: AppBar(
        title: const Text('Share My Bus Location'),
        actions: [
          IconButton(
            icon: const Icon(Icons.logout),
            onPressed: () async {
              await gps.stopSharing();
              await widget.api.clearToken();
              if (!context.mounted) return;
              Navigator.of(context).pushReplacement(
                MaterialPageRoute(builder: (_) => LoginScreen(api: widget.api)),
              );
            },
          )
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: const [
                  Text('Privacy Notice', style: TextStyle(fontWeight: FontWeight.bold)),
                  SizedBox(height: 6),
                  Text(
                    'Your personal GPS coordinates are never displayed to other students. '
                    'Only verified aggregate bus-level location is published. '
                    'You can stop sharing at any time.',
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 16),
          if (gps.errorMessage != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Text(gps.errorMessage!, style: const TextStyle(color: Colors.red)),
            ),
          if (!gps.isSharing) ...[
            DropdownButtonFormField<int>(
              value: _selectedBusId,
              decoration: const InputDecoration(labelText: 'Select Active DIU Bus', border: OutlineInputBorder()),
              items: _buses
                  .map((b) => DropdownMenuItem<int>(
                        value: b['id'] as int,
                        child: Text('${b['bus_number']} ${b['name'] ?? ''}'),
                      ))
                  .toList(),
              onChanged: (v) => setState(() => _selectedBusId = v),
            ),
            const SizedBox(height: 12),
            CheckboxListTile(
              value: _confirmedOnBus,
              onChanged: (v) => setState(() => _confirmedOnBus = v ?? false),
              title: const Text('I confirm I am currently travelling on this DIU bus.'),
            ),
            CheckboxListTile(
              value: _privacyAccepted,
              onChanged: (v) => setState(() => _privacyAccepted = v ?? false),
              title: const Text('I grant explicit location permission for this trip only.'),
            ),
            const SizedBox(height: 16),
            FilledButton.icon(
              icon: const Icon(Icons.podcasts),
              label: const Text('Start Sharing Bus Location'),
              onPressed: (_selectedBusId != null && _confirmedOnBus && _privacyAccepted)
                  ? () => gps.startSharing(_selectedBusId!)
                  : null,
            ),
          ] else ...[
            Card(
              color: Colors.teal.withOpacity(0.1),
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text('LIVE GPS CONTRIBUTION ACTIVE', style: TextStyle(fontWeight: FontWeight.bold, color: Colors.teal)),
                    const SizedBox(height: 8),
                    Text('Reports sent: ${gps.reportsSent}'),
                    Text('Adaptive interval: every ${gps.currentIntervalSeconds}s'),
                    Text('Bus status: ${(gps.trackingStatus ?? 'updating').toUpperCase()}'),
                    if (gps.busConfidence != null) Text('Bus confidence: ${gps.busConfidence!.round()}%'),
                    if (gps.activeContributors != null) Text('Active contributors: ${gps.activeContributors}'),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 16),
            FilledButton.icon(
              style: FilledButton.styleFrom(backgroundColor: Colors.red),
              icon: const Icon(Icons.stop),
              label: const Text('Stop Sharing Immediately'),
              onPressed: () => gps.stopSharing(),
            ),
          ],
        ],
      ),
    );
  }
}

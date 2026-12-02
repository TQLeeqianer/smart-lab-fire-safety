import 'package:flutter/material.dart';
import 'package:webview_flutter/webview_flutter.dart';

/// The 3D room inside the app: the server's read-only 3D view, opened with a short-lived signed link.
class RoomThreeDScreen extends StatefulWidget {
  const RoomThreeDScreen({super.key, required this.title, required this.url});

  final String title;
  final String url;

  @override
  State<RoomThreeDScreen> createState() => _RoomThreeDScreenState();
}

class _RoomThreeDScreenState extends State<RoomThreeDScreen> {
  late final WebViewController _controller;
  bool _loading = true;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(const Color(0xFFF2F2F7))
      ..setNavigationDelegate(
        NavigationDelegate(
          onPageFinished: (_) {
            if (mounted) setState(() => _loading = false);
          },
          onWebResourceError: (error) {
            if (mounted && error.isForMainFrame != false) {
              setState(() {
                _loading = false;
                _failed = true;
              });
            }
          },
        ),
      )
      ..loadRequest(Uri.parse(widget.url));
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('${widget.title} · 3D')),
      body: _failed
          ? const Center(
              child: Padding(
                padding: EdgeInsets.all(24),
                child: Text(
                  'The 3D room could not be loaded. Go back and open it again.',
                  textAlign: TextAlign.center,
                ),
              ),
            )
          : Stack(
              children: [
                WebViewWidget(controller: _controller),
                if (_loading) const Center(child: CircularProgressIndicator()),
              ],
            ),
    );
  }
}

import 'package:material_ui/material_ui.dart';

import '../../core/config.dart';
import 'brand_header.dart';

class SplashScreen extends StatelessWidget {
  const SplashScreen({super.key});

  @override
  Widget build(BuildContext context) => const Scaffold(
        body: Center(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            BrandHeader(),
            SizedBox(height: 32),
            CircularProgressIndicator(),
            SizedBox(height: 12),
            Text('Ouverture de ${AppConfig.appName}…'),
          ]),
        ),
      );
}

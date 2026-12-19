import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_theme.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/prospect.dart';

class ProspectTile extends StatelessWidget {
  const ProspectTile({super.key, required this.prospect, this.onTap, this.trailing});

  final Prospect prospect;
  final VoidCallback? onTap;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    final p = prospect;
    final theme = Theme.of(context);
    final subtitle = [
      if (p.city != null) p.city!,
      if (p.profession != null) p.profession!,
      if (p.nextFollowUpAt != null) 'Relance ${Fmt.relative(p.nextFollowUpAt)}',
    ].join(' · ');
    return ListTile(
      onTap: onTap,
      leading: CircleAvatar(
        backgroundColor: AppTheme.stageColor(p.stage?.value).withValues(alpha: 0.18),
        foregroundColor: AppTheme.stageColor(p.stage?.value),
        child: Text(p.initials),
      ),
      title: Row(children: [
        Flexible(child: Text(p.fullName, overflow: TextOverflow.ellipsis)),
        if (!p.isContactable) ...[
          const SizedBox(width: 6),
          Tooltip(message: 'Ne plus contacter', child: Icon(Icons.block, size: 16, color: theme.colorScheme.error)),
        ],
      ]),
      subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        if (subtitle.isNotEmpty) Text(subtitle, maxLines: 1, overflow: TextOverflow.ellipsis),
        const SizedBox(height: 4),
        Wrap(spacing: 6, runSpacing: 4, children: [
          if (p.stage != null) ValueChip.stage(p.stage!),
          if (p.interestLevel != null) ValueChip.interest(p.interestLevel!),
        ]),
      ]),
      trailing: trailing,
      isThreeLine: true,
    );
  }
}

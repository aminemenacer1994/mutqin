import SwiftUI
import WidgetKit

struct ContinueLearningWidget: Widget {
    let kind = "ContinueLearningWidget"

    var body: some WidgetConfiguration {
        StaticConfiguration(kind: kind, provider: MutqinTimelineProvider(widgetKey: "continue_learning")) { entry in
            ContinueLearningWidgetView(entry: entry)
                .containerBackground(.fill.tertiary, for: .widget)
        }
        .configurationDisplayName("Continue learning")
        .description("Resume memorisation from a privacy-safe snapshot.")
        .supportedFamilies([.systemSmall, .systemMedium])
    }
}

struct ContinueLearningWidgetView: View {
    let entry: MutqinWidgetEntry

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            Text("Mutqin")
                .font(.caption)
                .foregroundStyle(.secondary)
            if entry.isStale {
                Text("May be out of date")
                    .font(.caption2)
                    .foregroundStyle(.orange)
            }
            Text(entry.title)
                .font(.headline)
                .lineLimit(2)
            Text(entry.subtitle)
                .font(.caption)
                .foregroundStyle(.secondary)
        }
        .accessibilityElement(children: .combine)
    }
}
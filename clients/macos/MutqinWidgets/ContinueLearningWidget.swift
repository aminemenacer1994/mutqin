import SwiftUI
import WidgetKit

struct ContinueLearningWidget: Widget {
    let kind = "ContinueLearningWidget"

    var body: some WidgetConfiguration {
        StaticConfiguration(kind: kind, provider: MutqinTimelineProvider(widgetKey: "continue_learning")) { entry in
            MutqinWidgetView(entry: entry)
                .containerBackground(.fill.tertiary, for: .widget)
        }
        .configurationDisplayName("Continue learning")
        .description("Resume memorisation from a privacy-safe snapshot.")
        .supportedFamilies([.systemSmall, .systemMedium, .systemLarge])
    }
}
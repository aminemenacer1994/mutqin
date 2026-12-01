import SwiftUI
import WidgetKit

struct SmartRevisionWidget: Widget {
    let kind = "SmartRevisionWidget"

    var body: some WidgetConfiguration {
        StaticConfiguration(kind: kind, provider: MutqinTimelineProvider(widgetKey: "smart_revision")) { entry in
            MutqinWidgetView(entry: entry)
                .containerBackground(.fill.tertiary, for: .widget)
        }
        .configurationDisplayName("Smart revision")
        .description("Revision reminders without opening the app.")
        .supportedFamilies([.systemSmall, .systemMedium, .systemLarge])
    }
}
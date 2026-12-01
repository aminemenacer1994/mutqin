import WidgetKit

struct MutqinTimelineProvider: TimelineProvider {
    let widgetKey: String

    func placeholder(in context: Context) -> MutqinWidgetEntry {
        MutqinWidgetEntry(date: .now, title: "Al-Fatiha", subtitle: "Ayah 3", isStale: false, deepLink: nil)
    }

    func getSnapshot(in context: Context, completion: @escaping (MutqinWidgetEntry) -> Void) {
        completion(MutqinWidgetPayloadReader.entry(for: widgetKey, fallbackStale: false))
    }

    func getTimeline(in context: Context, completion: @escaping (Timeline<MutqinWidgetEntry>) -> Void) {
        let entry = MutqinWidgetPayloadReader.entry(for: widgetKey, fallbackStale: false)
        let refresh = Calendar.current.date(byAdding: .minute, value: 30, to: .now) ?? .now.addingTimeInterval(1800)
        completion(Timeline(entries: [entry], policy: .after(refresh)))
    }
}
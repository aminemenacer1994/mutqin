import WidgetKit

struct MutqinWidgetEntry: TimelineEntry {
    let date: Date
    let title: String
    let subtitle: String
    let isStale: Bool
    let deepLink: URL?
}

struct MutqinTimelineProvider: TimelineProvider {
    let widgetKey: String

    func placeholder(in context: Context) -> MutqinWidgetEntry {
        MutqinWidgetEntry(date: .now, title: "Al-Fatiha", subtitle: "Ayah 3", isStale: false, deepLink: nil)
    }

    func getSnapshot(in context: Context, completion: @escaping (MutqinWidgetEntry) -> Void) {
        completion(readEntry(fallbackStale: false))
    }

    func getTimeline(in context: Context, completion: @escaping (Timeline<MutqinWidgetEntry>) -> Void) {
        let entry = readEntry(fallbackStale: false)
        let refresh = Calendar.current.date(byAdding: .minute, value: 30, to: .now) ?? .now.addingTimeInterval(1800)
        completion(Timeline(entries: [entry], policy: .after(refresh)))
    }

    private func readEntry(fallbackStale: Bool) -> MutqinWidgetEntry {
        guard let data = WidgetSnapshotStore.load(),
              let json = try? JSONSerialization.jsonObject(with: data) as? [String: Any],
              let widgets = json["widgets"] as? [String: Any],
              let block = widgets[widgetKey] as? [String: Any]
        else {
            return MutqinWidgetEntry(date: .now, title: "Open Mutqin", subtitle: "Sign in to refresh", isStale: fallbackStale, deepLink: nil)
        }

        let hints = json["client_hints"] as? [String: Any]
        let staleAfter = (hints?["stale_after"] as? String).flatMap { ISO8601DateFormatter().date(from: $0) }
        let isStale = staleAfter.map { Date() > $0 } ?? false

        let title: String
        let subtitle: String
        if widgetKey == "continue_learning" || widgetKey == "last_memorisation_session" {
            title = (block["surah_name"] as? String) ?? "Memorise"
            let ayah = block["ayah_number"] as? Int
            subtitle = ayah != nil ? "Ayah \(ayah!)" : ""
        } else {
            title = "Mutqin"
            subtitle = ""
        }

        let link = (block["deep_link"] as? String).flatMap(URL.init(string:))

        return MutqinWidgetEntry(date: .now, title: title, subtitle: subtitle, isStale: isStale, deepLink: link)
    }
}
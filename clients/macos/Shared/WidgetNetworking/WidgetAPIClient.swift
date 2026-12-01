import Foundation
import WebKit

/// Talks to `/api/v1/widgets` with either the widget bearer token or the WKWebView session.
actor WidgetAPIClient {
    private let baseURL: URL

    init(baseURL: URL) {
        self.baseURL = baseURL
    }

    func enrollDeviceIfNeeded(cookieStore: WKHTTPCookieStore) async throws {
        if KeychainStore.read(account: MutqinConfig.widgetTokenAccount) != nil {
            return
        }

        let deviceUUID = KeychainStore.read(account: MutqinConfig.deviceUUIDAccount) ?? {
            let created = UUID().uuidString
            KeychainStore.write(created, account: MutqinConfig.deviceUUIDAccount)
            return created
        }()

        var request = URLRequest(url: apiURL(path: "api/v1/widgets/devices"))
        request.httpMethod = "POST"
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        request.setValue("application/json", forHTTPHeaderField: "Content-Type")
        request.httpBody = try JSONSerialization.data(withJSONObject: [
            "device_uuid": deviceUUID,
            "platform": "macos",
            "label": "Mac Notification Centre",
        ])

        try await attachSessionCookies(request: &request, cookieStore: cookieStore)
        let (data, response) = try await URLSession.shared.data(for: request)
        guard let http = response as? HTTPURLResponse, (200 ..< 300).contains(http.statusCode) else {
            throw WidgetAPIError.enrollmentFailed
        }

        guard
            let json = try JSONSerialization.jsonObject(with: data) as? [String: Any],
            let token = json["plain_text_token"] as? String,
            !token.isEmpty
        else {
            throw WidgetAPIError.enrollmentFailed
        }

        KeychainStore.write(token, account: MutqinConfig.widgetTokenAccount)
    }

    func fetchSnapshot() async throws -> Data {
        guard let token = KeychainStore.read(account: MutqinConfig.widgetTokenAccount) else {
            throw WidgetAPIError.missingToken
        }

        var request = URLRequest(url: apiURL(path: "api/v1/widgets/snapshot"))
        request.httpMethod = "GET"
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        request.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization")

        let (data, response) = try await URLSession.shared.data(for: request)
        guard let http = response as? HTTPURLResponse, http.statusCode == 200 else {
            throw WidgetAPIError.snapshotFailed
        }
        return data
    }

    func revokeDevice(cookieStore: WKHTTPCookieStore) async {
        guard
            let deviceUUID = KeychainStore.read(account: MutqinConfig.deviceUUIDAccount),
            !deviceUUID.isEmpty
        else {
            KeychainStore.delete(account: MutqinConfig.widgetTokenAccount)
            return
        }

        var request = URLRequest(url: apiURL(path: "api/v1/widgets/devices/\(deviceUUID)"))
        request.httpMethod = "DELETE"
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        try? await attachSessionCookies(request: &request, cookieStore: cookieStore)
        _ = try? await URLSession.shared.data(for: request)

        KeychainStore.delete(account: MutqinConfig.widgetTokenAccount)
        KeychainStore.delete(account: MutqinConfig.deviceUUIDAccount)
    }

    private func apiURL(path: String) -> URL {
        baseURL.appending(path: path)
    }

    private func attachSessionCookies(request: inout URLRequest, cookieStore: WKHTTPCookieStore) async throws {
        await ensureCSRFCookie(cookieStore: cookieStore)

        let cookies = await httpCookies(from: cookieStore)
        let header = HTTPCookie.requestHeaderFields(with: cookies)
        for (key, value) in header {
            request.setValue(value, forHTTPHeaderField: key)
        }

        if let xsrf = cookies.first(where: { $0.name == "XSRF-TOKEN" })?.value {
            let decoded = xsrf.removingPercentEncoding ?? xsrf
            request.setValue(decoded, forHTTPHeaderField: "X-XSRF-TOKEN")
        }
    }

    private func ensureCSRFCookie(cookieStore: WKHTTPCookieStore) async {
        var request = URLRequest(url: apiURL(path: "sanctum/csrf-cookie"))
        request.httpMethod = "GET"
        request.setValue("application/json", forHTTPHeaderField: "Accept")

        let cookies = await httpCookies(from: cookieStore)
        let header = HTTPCookie.requestHeaderFields(with: cookies)
        for (key, value) in header {
            request.setValue(value, forHTTPHeaderField: key)
        }

        _ = try? await URLSession.shared.data(for: request)
    }

    private func httpCookies(from store: WKHTTPCookieStore) async -> [HTTPCookie] {
        await withCheckedContinuation { continuation in
            store.getAllCookies { continuation.resume(returning: $0) }
        }
    }
}

enum WidgetAPIError: LocalizedError {
    case enrollmentFailed
    case missingToken
    case snapshotFailed

    var errorDescription: String? {
        switch self {
        case .enrollmentFailed:
            return "Could not register this Mac for widgets. Sign in and try Refresh widgets."
        case .missingToken:
            return "No widget token yet. Sign in, then use Refresh widgets."
        case .snapshotFailed:
            return "Could not download the widget snapshot."
        }
    }
}
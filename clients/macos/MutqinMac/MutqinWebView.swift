import SwiftUI
import WebKit

struct MutqinWebView: NSViewRepresentable {
    let baseURL: URL
    @ObservedObject var sync: WidgetSyncCoordinator
    var onAuthenticatedNavigation: () -> Void

    func makeCoordinator() -> Coordinator {
        Coordinator(onAuthenticatedNavigation: onAuthenticatedNavigation)
    }

    func makeNSView(context: Context) -> WKWebView {
        let configuration = WKWebViewConfiguration()
        configuration.defaultWebpagePreferences.allowsContentJavaScript = true
        let webView = WKWebView(frame: .zero, configuration: configuration)
        webView.navigationDelegate = context.coordinator
        webView.allowsBackForwardNavigationGestures = true
        webView.load(URLRequest(url: baseURL))
        return webView
    }

    func updateNSView(_ webView: WKWebView, context: Context) {
        context.coordinator.sync = sync
        context.coordinator.baseURL = baseURL
    }

    final class Coordinator: NSObject, WKNavigationDelegate {
        var onAuthenticatedNavigation: () -> Void
        weak var sync: WidgetSyncCoordinator?
        var baseURL: URL = MutqinConfig.defaultBaseURL
        private var hasTriggeredAuthSync = false

        init(onAuthenticatedNavigation: @escaping () -> Void) {
            self.onAuthenticatedNavigation = onAuthenticatedNavigation
        }

        func webView(_ webView: WKWebView, decidePolicyFor navigationAction: WKNavigationAction) async -> WKNavigationActionPolicy {
            if let url = navigationAction.request.url, shouldTreatAsInAppDeepLink(url) {
                webView.load(URLRequest(url: url))
                return .cancel
            }
            return .allow
        }

        func webView(_ webView: WKWebView, didFinish navigation: WKNavigation!) {
            guard let url = webView.url else { return }
            if isAuthenticatedPath(url) {
                if !hasTriggeredAuthSync {
                    hasTriggeredAuthSync = true
                    onAuthenticatedNavigation()
                }
            } else if isLoggedOutPath(url) {
                hasTriggeredAuthSync = false
                let store = webView.configuration.websiteDataStore.httpCookieStore
                Task { await sync?.logout(cookieStore: store) }
            }
        }

        private func isAuthenticatedPath(_ url: URL) -> Bool {
            let path = url.path
            let authenticatedPrefixes = ["/dashboard", "/memorisation", "/teacher", "/parent", "/settings"]
            return authenticatedPrefixes.contains { path.hasPrefix($0) }
        }

        private func isLoggedOutPath(_ url: URL) -> Bool {
            let path = url.path
            return path == "/login" || path == "/register" || path.hasPrefix("/auth")
        }

        private func shouldTreatAsInAppDeepLink(_ url: URL) -> Bool {
            guard let host = baseURL.host else { return false }
            return url.host == host && url.scheme?.hasPrefix("http") == true
        }
    }
}
// snap — tangkap layar halaman aplikasi (WebKit bawaan macOS) untuk gambar manual book.
// Pakai: snap http://localhost:8090 admin tugas.json keluaran/
// tugas.json: [{"path":"/kasir-ranap","file":"01.png","w":1280,"h":800,"js":"opsional (async)","tunggu":1500}]
// Login admin YPKS lewat form /admin/site/login (lingkungan uji lokal). Hasil: PNG per tugas.
import AppKit
import WebKit

struct Tugas: Decodable { let path: String; let file: String; var w: Int? ; var h: Int?; var js: String?; var tunggu: Int? }

let a = CommandLine.arguments
guard a.count == 5 else { FileHandle.standardError.write("Pakai: snap base peran tugas.json keluaran/\n".data(using: .utf8)!); exit(2) }
let base = a[1], peran = a[2]
let tugas = try JSONDecoder().decode([Tugas].self, from: Data(contentsOf: URL(fileURLWithPath: a[3])))
let keluar = URL(fileURLWithPath: a[4], isDirectory: true)
try FileManager.default.createDirectory(at: keluar, withIntermediateDirectories: true)

final class Pengendali: NSObject, WKNavigationDelegate {
    let jendela = NSWindow(contentRect: NSRect(x: 0, y: 0, width: 1280, height: 800), styleMask: [.borderless], backing: .buffered, defer: false)
    let web = WKWebView(frame: NSRect(x: 0, y: 0, width: 1280, height: 800))
    var muat: (() -> Void)?
    override init() {
        super.init(); web.navigationDelegate = self; jendela.contentView = web
        // Jendela disembunyikan: transparan, di luar layar, tidak menerima klik, tidak tampil di Dock/Mission Control.
        jendela.alphaValue = 0; jendela.ignoresMouseEvents = true; jendela.collectionBehavior = [.transient, .ignoresCycle]
        jendela.setFrameOrigin(NSPoint(x: -20000, y: -20000)); jendela.orderBack(nil)
    }
    func webView(_ w: WKWebView, didFinish n: WKNavigation!) { let m = muat; muat = nil; m?() }
    func buka(_ url: String, _ lanjut: @escaping () -> Void) { muat = lanjut; web.load(URLRequest(url: URL(string: url)!)) }
    func tunggu(_ ms: Int, _ lanjut: @escaping () -> Void) { DispatchQueue.main.asyncAfter(deadline: .now() + .milliseconds(ms), execute: lanjut) }
}

let p = Pengendali()
var i = 0

func simpan(_ t: Tugas, _ lanjut: @escaping () -> Void) {
    let tinggi = t.h ?? 800
    let cfg = WKSnapshotConfiguration()
    cfg.rect = NSRect(x: 0, y: 0, width: t.w ?? 1280, height: tinggi)
    p.web.takeSnapshot(with: cfg) { img, err in
        if let img, let tiff = img.tiffRepresentation, let rep = NSBitmapImageRep(data: tiff), let png = rep.representation(using: .png, properties: [:]) {
            try? png.write(to: keluar.appendingPathComponent(t.file)); print("OK \(t.file)")
        } else { print("GAGAL \(t.file) \(String(describing: err))") }
        lanjut()
    }
}

func berikut() {
    guard i < tugas.count else { exit(0) }
    let t = tugas[i]; i += 1
    p.jendela.setContentSize(NSSize(width: t.w ?? 1280, height: t.h ?? 800)); p.jendela.setFrameOrigin(NSPoint(x: -20000, y: -20000))
    p.web.frame = NSRect(x: 0, y: 0, width: t.w ?? 1280, height: t.h ?? 800)
    p.buka(base + t.path) {
        p.tunggu(t.tunggu ?? 1500) {
            if let js = t.js {
                p.web.callAsyncJavaScript(js, arguments: [:], in: nil, in: .page) { _ in p.tunggu(1500) { simpan(t, berikut) } }
            } else { simpan(t, berikut) }
        }
    }
}

// peran = "user:pass" untuk login admin YPKS, atau "-" tanpa login.
if peran == "-" { berikut() } else {
    let bagian = peran.split(separator: ":", maxSplits: 1).map(String.init)
    p.buka(base + "/admin/site/login") {
        let js = "const c=document.querySelector('input[name=\"_csrf-backend\"]').value; const b=new URLSearchParams(); b.append('_csrf-backend',c); b.append('LoginForm[username]',u); b.append('LoginForm[password]',w); await fetch('/admin/site/login',{method:'POST',body:b,credentials:'include'}); return 1;"
        p.web.callAsyncJavaScript(js, arguments: ["u": bagian[0], "w": bagian.count > 1 ? bagian[1] : ""], in: nil, in: .page) { _ in berikut() }
    }
}
NSApplication.shared.setActivationPolicy(.accessory)
NSApplication.shared.run()

// html2pdf — cetak HTML lokal ke PDF A4 memakai WebKit bawaan macOS (mesin yang sama dengan Safari),
// lalu menempel footer (judul kiri + nomor halaman kanan) di setiap halaman kecuali sampul.
// WebKit belum mendukung @page margin boxes (@bottom-left/right), jadi footer digambar lewat PDFKit.
// Pakai: html2pdf masukan.html keluaran.pdf
import AppKit
import PDFKit
import WebKit

let argumen = CommandLine.arguments
guard argumen.count == 3 else {
    FileHandle.standardError.write("Pakai: html2pdf masukan.html keluaran.pdf\n".data(using: .utf8)!)
    exit(2)
}
let masukan = URL(fileURLWithPath: argumen[1])
let keluaran = URL(fileURLWithPath: argumen[2])
let a4 = NSSize(width: 595.28, height: 841.89)

func warna(_ hex: UInt32) -> NSColor {
    NSColor(srgbRed: CGFloat((hex >> 16) & 0xff) / 255, green: CGFloat((hex >> 8) & 0xff) / 255, blue: CGFloat(hex & 0xff) / 255, alpha: 1)
}

func huruf(_ ukuran: CGFloat, _ bobot: NSFont.Weight) -> NSFont {
    let nama = bobot == .regular ? "Inter-Regular" : "Inter-SemiBold"
    return NSFont(name: nama, size: ukuran) ?? NSFont.systemFont(ofSize: ukuran, weight: bobot)
}

/// Halaman PDF dengan footer, kecuali halaman pertama (sampul).
final class HalamanBerfooter: PDFPage {
    override func draw(with box: PDFDisplayBox, to context: CGContext) {
        super.draw(with: box, to: context)
        guard let dok = document else { return }
        let nomor = dok.index(for: self) + 1
        guard nomor > 1 else { return }
        let batas = bounds(for: box)
        NSGraphicsContext.saveGraphicsState()
        NSGraphicsContext.current = NSGraphicsContext(cgContext: context, flipped: false)
        let kiri = NSAttributedString(string: "Manual Book · Rapat Online YPKS · Yapendikra",
                                      attributes: [.font: huruf(8, .regular), .foregroundColor: warna(0x6b7a95)])
        let kanan = NSAttributedString(string: "\(nomor)", attributes: [.font: huruf(9, .semibold), .foregroundColor: warna(0x0b3d91)])
        let tepi: CGFloat = 17 * 72 / 25.4 // 17 mm, sama dengan margin kiri/kanan @page
        let y: CGFloat = 10 * 72 / 25.4    // tengah margin bawah 20 mm
        kiri.draw(at: NSPoint(x: batas.minX + tepi, y: batas.minY + y))
        kanan.draw(at: NSPoint(x: batas.maxX - tepi - kanan.size().width, y: batas.minY + y))
        NSGraphicsContext.restoreGraphicsState()
    }
}

final class DelegasiDokumen: NSObject, PDFDocumentDelegate {
    func classForPage() -> AnyClass { HalamanBerfooter.self }
}

/// Satu kali cetak WebKit. WebKit mengabaikan margin @page, jadi margin diberikan lewat NSPrintInfo dan dokumen dicetak dua kali:
/// sampul (.cover) tanpa margin, lalu isi dengan margin 20/17 mm — keduanya digabung.
final class Cetakan: NSObject, WKNavigationDelegate {
    let jendela = NSWindow(contentRect: NSRect(x: 0, y: 0, width: 794, height: 1123), styleMask: [.borderless], backing: .buffered, defer: false)
    let web: WKWebView
    let hasil = FileManager.default.temporaryDirectory.appendingPathComponent("html2pdf-\(UUID().uuidString).pdf")
    let margin: (atas: CGFloat, kiri: CGFloat)
    let selesai: (PDFDocument) -> Void

    init(css: String, marginMm: (CGFloat, CGFloat), selesai: @escaping (PDFDocument) -> Void) {
        let konfigurasi = WKWebViewConfiguration()
        konfigurasi.preferences.shouldPrintBackgrounds = true
        let js = "const s=document.createElement('style');s.textContent=\(String(reflecting: css));document.documentElement.appendChild(s);"
        konfigurasi.userContentController.addUserScript(WKUserScript(source: js, injectionTime: .atDocumentEnd, forMainFrameOnly: true))
        web = WKWebView(frame: NSRect(x: 0, y: 0, width: 794, height: 1123), configuration: konfigurasi)
        margin = (marginMm.0 * 72 / 25.4, marginMm.1 * 72 / 25.4)
        self.selesai = selesai
        super.init()
    }

    func mulai() {
        jendela.contentView = web
        web.navigationDelegate = self
        web.loadFileURL(masukan, allowingReadAccessTo: masukan.deletingLastPathComponent().deletingLastPathComponent())
    }

    func webView(_ webView: WKWebView, didFinish navigation: WKNavigation!) {
        // Beri waktu font & gambar (data URI) selesai ditata.
        DispatchQueue.main.asyncAfter(deadline: .now() + 1.5) { self.cetak() }
    }

    func webView(_ webView: WKWebView, didFail navigation: WKNavigation!, withError error: Error) { gagal("Gagal memuat HTML: \(error)") }
    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) { gagal("Gagal memuat HTML: \(error)") }

    func cetak() {
        // WebKit juga mengabaikan margin NSPrintInfo: cetak pada kertas seukuran area isi (A4 dikurangi margin),
        // nanti kotak halaman dilebarkan kembali ke A4 (lihat gabung()).
        let info = NSPrintInfo()
        info.paperSize = NSSize(width: a4.width - 2 * margin.kiri, height: a4.height - 2 * margin.atas)
        info.topMargin = 0; info.bottomMargin = 0; info.leftMargin = 0; info.rightMargin = 0
        info.horizontalPagination = .automatic
        info.verticalPagination = .automatic
        info.jobDisposition = .save
        info.dictionary()[NSPrintInfo.AttributeKey.jobSavingURL] = hasil
        let op = web.printOperation(with: info)
        op.showsPrintPanel = false
        op.showsProgressPanel = false
        op.view?.frame = web.bounds
        op.runModal(for: jendela, delegate: self, didRun: #selector(selesaiCetak(_:berhasil:info:)), contextInfo: nil)
    }

    @objc func selesaiCetak(_ op: NSPrintOperation, berhasil: Bool, info: UnsafeMutableRawPointer?) {
        // Callback ini bisa datang dari thread latar; lanjutkan di main thread (AppKit/WebKit).
        DispatchQueue.main.async {
            guard berhasil, let dok = PDFDocument(url: self.hasil) else { gagal("Cetak WebKit gagal"); return }
            try? FileManager.default.removeItem(at: self.hasil)
            self.selesai(dok)
        }
    }
}

func gagal(_ pesan: String) {
    FileHandle.standardError.write((pesan + "\n").data(using: .utf8)!)
    exit(1)
}

let delegasi = DelegasiDokumen()
var cetakan: [Cetakan] = []

/// Gabung sampul (halaman 1 pass pertama) + isi, lalu tulis ulang lewat kelas HalamanBerfooter.
func gabung(sampul: PDFDocument, isi: PDFDocument) {
    let gabungan = PDFDocument()
    if let p = sampul.page(at: 0) { gabungan.insert(p, at: 0) }
    // Catat tujuan tautan selagi halaman masih milik dokumen isi.
    var tautan: [(PDFAnnotation, Int, CGPoint)] = []
    for i in 0..<isi.pageCount {
        for a in isi.page(at: i)?.annotations ?? [] {
            guard let t = a.destination ?? (a.action as? PDFActionGoTo)?.destination, let hal = t.page else { continue }
            let idx = isi.index(for: hal)
            if idx != NSNotFound { tautan.append((a, idx, t.point)) }
        }
    }
    let kiri: CGFloat = 17 * 72 / 25.4, bawah: CGFloat = 20 * 72 / 25.4
    for i in 0..<isi.pageCount {
        guard let p = isi.page(at: i) else { continue }
        // Lebarkan kotak halaman ke A4: isi bergeser sejauh margin, tautan ikut bergeser karena koordinatnya sama.
        let a = p.bounds(for: .mediaBox)
        let kotak = CGRect(x: a.minX - kiri, y: a.minY - bawah, width: a4.width, height: a4.height)
        p.setBounds(kotak, for: .mediaBox)
        p.setBounds(kotak, for: .cropBox)
        gabungan.insert(p, at: gabungan.pageCount)
    }
    // Tujuan tautan (daftar isi) menunjuk halaman dokumen isi; arahkan ulang ke halaman gabungan.
    let geser = gabungan.pageCount - isi.pageCount
    for (a, idx, titik) in tautan {
        guard let baru = gabungan.page(at: idx + geser) else { continue }
        a.destination = PDFDestination(page: baru, at: titik)
    }
    guard let data = gabungan.dataRepresentation(), let akhir = PDFDocument(data: data) else { gagal("Gagal menggabung PDF"); return }
    // Halaman PDFKit dibuat saat pertama diakses, jadi delegasi dipasang sebelum halaman disentuh.
    akhir.delegate = delegasi
    guard akhir.write(to: keluaran) else { gagal("Gagal menulis \(keluaran.path)"); return }
    print("OK \(akhir.pageCount) halaman")
    exit(0)
}

let ada = (try? String(contentsOf: masukan, encoding: .utf8))?.contains("class=\"cover\"") ?? false
let cssIsi = ".cover{display:none!important}"
let cssSampul = "body>*:not(.cover){display:none!important} body{margin:0!important;padding:0!important;max-width:none!important}"

let isi = Cetakan(css: cssIsi, marginMm: (20, 17)) { dokIsi in
    guard ada else { gabung(sampul: PDFDocument(), isi: dokIsi); return }
    let sampul = Cetakan(css: cssSampul, marginMm: (0, 0)) { dokSampul in gabung(sampul: dokSampul, isi: dokIsi) }
    cetakan.append(sampul)
    sampul.mulai()
}
cetakan.append(isi)

let app = NSApplication.shared
app.setActivationPolicy(.prohibited)
isi.mulai()
app.run()

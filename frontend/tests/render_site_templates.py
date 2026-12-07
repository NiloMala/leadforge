"""Renderiza 12 modelos em quatro estados e cinco larguras."""
from collections import Counter
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
import re
import shutil
import subprocess
import threading

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
PUBLIC = ROOT / "public"
SAMPLES = PUBLIC / "_site-test"
OUT = ROOT / "docs" / "site-template-screenshots"
KEYS = ("salao-beleza", "barbearia", "pet-shop", "academia", "oficina", "advocacia", "escola", "imobiliaria", "saude", "restaurante", "negocio-local", "default")
VARIANTS = ("full", "minimal", "landline", "long-services")
WIDTHS = (375, 768, 1440, 1920, 3440)
HERO = {
    "salao-beleza": ("cadeiras de salão", "Pexels 7195821"),
    "barbearia": ("cadeiras de barbeiro", "acervo LeadForge"),
    "pet-shop": ("cão e gato", "Pexels 16395150"),
    "academia": ("aparelhos de academia", "Pexels 29149073"),
    "oficina": ("oficina com elevador", "Pexels 33814732"),
    "advocacia": ("mesa e documento jurídico", "Pexels 6077447"),
    "escola": ("sala de aula", "Pexels 36650153"),
    "imobiliaria": ("mosaico residencial", "Pexels 29252625 / 6920445 / 5098560"),
    "saude": ("sala de espera clínica", "Pexels 8459996"),
    "restaurante": ("pratos de massa", "Pexels 6241091"),
    "negocio-local": ("atendimento no balcão", "Pexels 7667454"),
    "default": ("atendimento no balcão", "Pexels 7667454"),
}


class QuietHandler(SimpleHTTPRequestHandler):
    def __init__(self, *args, **kwargs):
        super().__init__(*args, directory=str(PUBLIC), **kwargs)

    def log_message(self, *_args):
        pass


def sections(html):
    return re.findall(r'<section\b[^>]*\bid="([^"]+)"', html)


def similarity(a, b):
    common = [section for section in a if section in b]
    ordered = [section for section in b if section in common]
    return 100 * sum(x == y for x, y in zip(common, ordered)) / max(1, min(len(a), len(b)))


def weight(html):
    uris = set(re.findall(r'(?:src|href)="(/site-assets/[^"]+)"', html))
    uris.update(re.findall(r"url\('(/site-assets/[^']+)'\)", html))
    still, video = len(html.encode("utf-8")), 0
    for uri in uris:
        file = PUBLIC / uri.lstrip("/")
        assert file.is_file(), uri
        if file.suffix == ".mp4":
            video += file.stat().st_size
        else:
            still += file.stat().st_size
    return still, video


def visit(page, url, key, variant, width):
    errors, failures = [], []
    page.on("console", lambda msg: errors.append(msg.text) if msg.type == "error" and "google.com/maps" not in msg.text else None)
    page.on("pageerror", lambda error: errors.append(str(error)))
    page.on("requestfailed", lambda req: failures.append(req.url) if "google.com/maps" not in req.url else None)
    page.on("response", lambda response: failures.append(f"{response.status} {response.url}") if response.status >= 400 and "google.com/maps" not in response.url else None)
    page.goto(url, wait_until="domcontentloaded", timeout=30000)
    page.evaluate("""async () => {
        for (let y = 0; y < document.body.scrollHeight; y += 700) {
            scrollTo(0, y); await new Promise(resolve => setTimeout(resolve, 12));
        }
        scrollTo(0, 0);
    }""")
    page.locator("img").evaluate_all("""images => Promise.all(images.map(i => {
      i.loading = 'eager';
      return Promise.race([i.decode().catch(() => {}), new Promise(resolve => setTimeout(resolve, 2500))]);
    }))""")
    sw = page.evaluate("document.documentElement.scrollWidth")
    assert sw == width, (key, variant, width, "rolagem horizontal", sw)
    images = page.locator("img").evaluate_all("""images => images.map(i => ({
      src:i.getAttribute('src'), alt:i.getAttribute('alt'), width:i.getAttribute('width'),
      height:i.getAttribute('height'), loaded:i.naturalWidth > 0}))""")
    assert len({image["src"] for image in images}) == len(images), (key, variant, width, "src repetida", Counter(image["src"] for image in images))
    assert all(image["alt"] is not None and image["width"] and image["height"] and image["loaded"] for image in images), (key, variant, width, "imagem inválida", images)
    assert not errors and not failures, (key, variant, width, errors, failures)
    if variant == "full" and width in (375, 1440):
        page.add_script_tag(path=str(ROOT / "frontend" / "node_modules" / "axe-core" / "axe.min.js"))
        violations = page.evaluate("""async () => (await axe.run(document, {
          runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}
        })).violations.map(v => ({id:v.id,targets:v.nodes.map(n => n.target)}))""")
        assert not violations, (key, width, "acessibilidade", violations)
    if width in (375, 1440, 1920, 3440):
        page.screenshot(path=str(OUT / f"{key}-{variant}-{width}.jpg"), type="jpeg", quality=67, full_page=True, animations="disabled")


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    php = shutil.which("php") or str(Path.home() / ".config" / "herd" / "bin" / "php.bat")
    subprocess.run([php, "frontend/tests/render_site_variants.php"], cwd=ROOT, check=True)
    server = ThreadingHTTPServer(("127.0.0.1", 0), QuietHandler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    outlines = {key: sections((SAMPLES / "full" / f"{key}.html").read_text(encoding="utf-8")) for key in KEYS}
    report = ["# Revisão dos modelos", "", "| Modelo | Hero | Origem | Esqueleto próprio | Peso sem vídeo | Vídeo | Seções | Mais parecido | Seções iguais |", "| --- | --- | --- | --- | ---: | ---: | ---: | --- | ---: |"]
    exclusive_report = []
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(headless=True, executable_path=r"C:\Program Files\Google\Chrome\Application\chrome.exe")
        for key in KEYS:
            peer = max((other for other in KEYS if other != key), key=lambda other: similarity(outlines[key], outlines[other]))
            percent = similarity(outlines[key], outlines[peer])
            assert percent <= 40, (key, peer, percent)
            exclusive = [section for section in outlines[key] if section not in outlines[peer]]
            full = (SAMPLES / "full" / f"{key}.html").read_text(encoding="utf-8")
            still, video = weight(full)
            report.append(f"| {key} | {HERO[key][0]} | {HERO[key][1]} | sim | {still/1000:.0f} kB | {video/1000:.0f} kB | {len(outlines[key])} | {peer} | {percent:.0f}% |")
            exclusive_report.append(f"- **{key}:** {', '.join(exclusive)}")
            for variant in VARIANTS:
                file = SAMPLES / variant / f"{key}.html"
                html = file.read_text(encoding="utf-8")
                assert "Não quero receber contato" in html and "Não é o site oficial da empresa" in html
                assert not re.search(r"<script\b|<form\b", html, re.I)
                assert "@include" not in html, (key, variant, "diretiva Blade não processada")
                anchors = set(re.findall(r'\bid="([^"]+)"', html))
                assert all(target in anchors for target in re.findall(r'href="#([^"]+)"', html) if target != "descadastrar"), (key, variant, "âncora sem destino")
                if variant != "minimal":
                    assert 'id="como-chegar"' in html and 'src="https://www.google.com/maps?q=' in html, (key, variant, "mapa ausente")
                still, video = weight(html)
                assert still <= 700_000 and video <= 2_000_000, (key, variant, still, video)
                for width in WIDTHS:
                    page = browser.new_page(viewport={"width": width, "height": 900}, device_scale_factor=1)
                    page.route("https://www.google.com/maps**", lambda route: route.abort())
                    visit(page, f"http://127.0.0.1:{server.server_port}/_site-test/{variant}/{key}.html", key, variant, width)
                    page.close()
            print(f"{key}: {HERO[key][0]}, {len(outlines[key])} seções ({', '.join(exclusive)}), {percent:.0f}% igual a {peer}, {still/1000:.0f} kB", flush=True)
        browser.close()
    server.shutdown()
    report.extend(["", "## Seções exclusivas", "", *exclusive_report])
    (OUT / "REPORT.md").write_text("\n".join(report) + "\n", encoding="utf-8")
    print(f"{len(KEYS)*len(VARIANTS)*4} capturas salvas em {OUT}")


if __name__ == "__main__":
    main()

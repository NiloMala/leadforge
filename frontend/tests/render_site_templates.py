"""Renderiza e captura os quatro templates Blade, com dados completos e mínimos."""
from pathlib import Path
import re
import shutil
import subprocess

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
SAMPLES = ROOT / "storage" / "app" / "site-samples"
OUT = ROOT / "docs" / "site-template-screenshots"
TEMPLATES = ("barbearia", "saude", "restaurante", "negocio-local")


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    php = shutil.which("php") or str(Path.home() / ".config" / "herd" / "bin" / "php.bat")
    for variant in ("full", "minimal"):
        command = [php, "artisan", "sites:sample", f"--out=storage/app/site-samples/{variant}"]
        if variant == "minimal":
            command.insert(3, "--minimal")
        subprocess.run(command, cwd=ROOT, check=True, capture_output=True, text=True)

    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(
            headless=True,
            executable_path=r"C:\Program Files\Google\Chrome\Application\chrome.exe",
        )
        for template in TEMPLATES:
            for variant in ("full", "minimal"):
                html = (SAMPLES / variant / f"{template}.html").read_text(encoding="utf-8")
                assert "Não quero receber contato" in html, (template, variant)
                assert "Não é o site oficial da empresa" in html, (template, variant)
                assert not re.search(r"<script\b|<link\b|<iframe\b|<form\b", html, re.I), (template, variant)
                assert len(html.encode("utf-8")) < 60_000, (template, variant, len(html))
                anchors = set(re.findall(r'id="([^"]+)"', html))
                assert all(target in anchors for target in re.findall(r'href="#([^"]+)"', html) if target != "descadastrar"), (template, variant, "âncora sem seção")
                assert all(link.startswith(("https://wa.me/", "https://www.google.com/maps/search/")) for link in re.findall(r'href="(https://[^"]+)"', html)), (template, variant, "link externo")
                if variant == "minimal":
                    assert "?text=" not in html and "Ver no mapa" not in html, template
                    assert "avaliação pública" not in html.lower(), template
                for label, width, height in (("desktop", 1440, 900), ("mobile", 375, 812)):
                    page = browser.new_page(viewport={"width": width, "height": height}, device_scale_factor=1)
                    external = []
                    page.on("request", lambda request: external.append(request.url) if request.url.startswith(("http:", "https:")) else None)
                    page.goto((SAMPLES / variant / f"{template}.html").as_uri())
                    assert not external, (template, variant, label, external)
                    assert page.evaluate("document.documentElement.scrollWidth <= innerWidth"), (template, variant, label, "rolagem horizontal")
                    if label == "mobile":
                        page.locator(".mobile-menu summary").click()
                        assert page.locator(".mobile-menu nav").is_visible(), (template, variant, "menu móvel")
                        page.locator(".mobile-menu summary").click()
                    page.add_script_tag(path=str(ROOT / "frontend" / "node_modules" / "axe-core" / "axe.min.js"))
                    violations = page.evaluate("async () => (await axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']}})).violations.map(v => ({id:v.id, nodes:v.nodes.map(n=>n.target)}))")
                    assert not violations, (template, variant, label, violations)
                    page.screenshot(path=str(OUT / f"{template}-{variant}-{label}.png"), full_page=True)
                    page.close()
        browser.close()
    print(f"16 capturas salvas em {OUT}")


if __name__ == "__main__":
    main()

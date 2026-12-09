"""Smoke da Fase 6 com respostas locais no contrato da API."""
import json
import os
import subprocess
import time
import urllib.request
from pathlib import Path
from urllib.parse import urlparse

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
BASE = "http://127.0.0.1:5175"
API = "http://mock.invalid/api/v1"
PERMS = ["dashboard.view", "partners.view"]
WS = {"slug": "demo", "name": "Operação Demo", "role": "owner", "is_demo": False, "permissions": PERMS}
USER = {"id": 1, "name": "Admin", "email": "admin@example.com", "is_superadmin": True}
PRODUCT = {"id": 1, "name": "BarberFlow", "slug": "barberflow", "tagline": "Agenda para barbearias", "description": "Produto de agenda", "segments": ["barbearia"], "demo_url": "https://example.com/demo", "landing_url": "https://example.com", "price_cents": 5900, "commission_percent": 20, "active": True, "referral_url": "https://example.com/?ref=K7M2QW9P"}
CONVERSION = {"id": 1, "customer_name": "Cliente Um", "payment_cents": 5990, "commission_percent": 20, "commission_cents": 1198, "status": "pending", "paid_on": "2026-12-07", "approved_at": None, "payout_at": None, "reversed_at": None, "reversal_reason": None, "product": {"id": 1, "name": "BarberFlow", "slug": "barberflow"}, "partner_product_id": 1, "workspace_id": 1, "workspace_name": "Operação Demo"}


def page(items):
    return {"data": items, "meta": {"current_page": 1, "last_page": 1, "per_page": 25, "total": len(items)}}


def main():
    proc = subprocess.Popen(["node", str(ROOT / "node_modules/vite/bin/vite.js"), "--host", "127.0.0.1", "--port", "5175", "--strictPort"], cwd=ROOT, env={**os.environ, "VITE_API_URL": API}, stdout=subprocess.DEVNULL, stderr=subprocess.STDOUT)
    try:
        for _ in range(50):
            try:
                urllib.request.urlopen(BASE, timeout=1)
                break
            except Exception:
                time.sleep(.2)
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True, executable_path=r"C:\Program Files\Google\Chrome\Application\chrome.exe")
            for width in (375, 1440):
                context = browser.new_context(viewport={"width": width, "height": 900})
                tab = context.new_page()
                errors, requests, access, conversion = [], [], [True], [dict(CONVERSION)]
                tab.on("pageerror", lambda error: errors.append(str(error)))
                def mock(route):
                    req = route.request
                    path = urlparse(req.url).path.removeprefix("/api/v1")
                    requests.append((req.method, path, req.post_data_json if req.post_data else None))
                    if path == "/me": data = {"user": USER, "workspaces": [{**WS, "permissions": PERMS if access[0] else []}]}
                    elif path == "/workspaces/demo/partners/products": data = {"referral_code": "K7M2QW9P", "data": [{key: value for key, value in PRODUCT.items() if key not in ("landing_url", "active")}]}
                    elif path == "/workspaces/demo/partners/statement": data = {"summary": {key: {"count": 1 if key == "pending" else 0, "commission_cents": 1198 if key == "pending" else 0} for key in ("pending", "approved", "paid", "reversed")}, "to_receive_cents": 1198, "conversions": page([CONVERSION])}
                    elif path == "/admin/partner-products" and req.method == "GET": data = {"data": [PRODUCT]}
                    elif path == "/admin/partner-products" and req.method == "POST":
                        body = req.post_data_json
                        assert body["name"] == "Novo Produto" and body["price_cents"] == 5900 and body["commission_percent"] == 20
                        data = {**PRODUCT, **body, "id": 2}
                    elif path == "/admin/referral-conversions" and req.method == "GET": data = page([conversion[0]])
                    elif path == "/admin/referral-conversions" and req.method == "POST":
                        body = req.post_data_json
                        assert body["referral_code"] == "K7M2QW9P" and body["payment_cents"] == 5990
                        data = CONVERSION
                    elif path == "/admin/referral-conversions/1/transition":
                        body = req.post_data_json
                        if body["action"] == "reverse": assert body["reason"] == "Pagamento estornado"
                        conversion[0] = {**conversion[0], "status": {"approve": "approved", "pay": "paid", "reverse": "reversed"}[body["action"]], "reversal_reason": body.get("reason")}
                        data = conversion[0]
                    else: raise AssertionError((req.method, path))
                    route.fulfill(content_type="application/json", headers={"Access-Control-Allow-Origin": "*"}, body=json.dumps(data))
                tab.route("**/api/v1/**", mock)
                tab.add_init_script("sessionStorage.setItem('leadforge.session', JSON.stringify({token:'token',user:{id:1,name:'Admin',email:'admin@example.com',is_superadmin:true},workspaces:[{slug:'demo',name:'Operação Demo',role:'owner',is_demo:false,permissions:['dashboard.view','partners.view']}] }))")
                for route, heading in (("/demo/partners", "Parceiros"), ("/admin/partner-products", "Produtos parceiros"), ("/admin/referral-conversions", "Comissões")):
                    tab.goto(BASE + route)
                    tab.get_by_role("heading", name=heading, exact=True).first.wait_for()
                    tab.wait_for_timeout(100)
                    assert tab.evaluate("document.documentElement.scrollWidth <= innerWidth"), (width, route, "horizontal scroll")
                    assert not errors, (width, route, errors)
                tab.goto(BASE + "/demo/partners")
                tab.get_by_role("heading", name="Produtos disponíveis").wait_for()
                tab.get_by_role("button", name="Enviar por WhatsApp").click()
                tab.get_by_label("Mensagem").fill("Veja este produto")
                assert "ref%3DK7M2QW9P" in tab.get_by_role("link", name="Abrir WhatsApp").get_attribute("href")
                tab.get_by_role("button", name="Fechar").click()
                if width == 375:
                    tab.goto(BASE + "/admin/partner-products")
                    tab.get_by_role("button", name="Novo produto").click()
                    tab.get_by_label("Nome *").fill("Novo Produto")
                    tab.get_by_label("URL da página de contratação (https) *").fill("https://example.com")
                    tab.get_by_label("Preço mensal a partir de (R$)").fill("59")
                    tab.get_by_label("Comissão (%) *").fill("20")
                    tab.get_by_role("button", name="Salvar produto").click()
                    tab.get_by_role("heading", name="Novo produto parceiro").wait_for(state="hidden")
                    tab.goto(BASE + "/admin/referral-conversions")
                    tab.get_by_role("button", name="Aprovar").click()
                    tab.get_by_role("button", name="Confirmar").click()
                    tab.get_by_role("button", name="Marcar como paga").wait_for()
                    tab.get_by_role("button", name="Marcar como paga").click()
                    tab.get_by_role("button", name="Confirmar").click()
                    tab.get_by_role("button", name="Estornar").wait_for()
                    tab.get_by_role("button", name="Estornar").click()
                    tab.get_by_label("Motivo do estorno *").fill("Pagamento estornado")
                    tab.get_by_role("button", name="Confirmar estorno").click()
                    tab.get_by_text("Pagamento estornado").wait_for()
                    tab.get_by_role("button", name="Registrar conversão").click()
                    tab.get_by_label("Código de indicação *").fill("k7m2qw9p")
                    tab.get_by_label("Produto parceiro *").select_option("1")
                    tab.get_by_label("Cliente *").fill("Cliente Um")
                    tab.get_by_label("Pagamento liquidado (R$) *").fill("59.90")
                    tab.get_by_role("dialog", name="Registrar conversão").get_by_role("button", name="Registrar conversão").click()
                    tab.get_by_role("dialog", name="Registrar conversão").wait_for(state="hidden")
                    access[0] = False
                    tab.goto(BASE + "/demo/partners")
                    tab.get_by_text("Você não tem permissão para acessar este módulo.").wait_for()
                    assert tab.get_by_role("link", name="Parceiros").count() == 0
                assert not errors, errors
                context.close()
            browser.close()
        print("Fase 6: catálogo, extrato, admin e larguras 375/1440 OK")
    finally:
        proc.terminate()
        proc.wait(timeout=10)


if __name__ == "__main__":
    main()

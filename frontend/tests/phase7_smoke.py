"""Fluxos da fase 7 com respostas locais e checagem responsiva."""
import json
import os
import subprocess
import time
import urllib.request
from pathlib import Path
from urllib.parse import urlparse

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
BASE = "http://127.0.0.1:5174"
API = "http://mock.invalid/api/v1"
PERMS = ["dashboard.view", "companies.view", "crm.view", "crm.manage", "catalog.view", "proposals.view", "proposals.manage", "orders.view", "orders.manage", "reports.view"]
WS = {"slug": "demo", "name": "Operação Demo", "role": "owner", "is_demo": False, "permissions": PERMS}
USER = {"id": 1, "name": "Ana", "email": "ana@example.com"}
CONTENT = {"items": [{"name": "Site", "description": "Projeto", "kind": "one_time", "quantity": 1, "unit_price_cents": 150000, "line_total_cents": 150000, "product_id": None}], "discount_cents": 10000, "scope": "Site institucional", "exclusions": "Hospedagem", "delivery_days": 15, "revisions": 2, "support": "E-mail", "payment_terms": "PIX", "terms": "Validade contratual"}
VERSION = {"id": 1, "version": 1, "content": CONTENT, "one_time_cents": 140000, "recurring_cents": 0, "discount_cents": 10000, "locked_at": None, "created_at": "2026-12-09T12:00:00Z"}
PROPOSAL = {"id": 1, "number": "P-0001", "title": "Site institucional", "status": "draft", "company_id": 1, "company": {"id": 1, "name": "Cliente Exemplo"}, "opportunity_id": 1, "current_version": 1, "valid_until": "2026-12-24", "sent_at": None, "accepted_at": None, "declined_at": None, "decline_reason": None, "versions": [VERSION], "acceptance": None, "order": None, "one_time_cents": 140000, "recurring_cents": 0}
PUBLIC = {"number": "P-0001", "title": "Site institucional", "status": "sent", "company_name": "Cliente Exemplo", "seller_name": "Operação Demo", "valid_until": "2026-12-24", "sent_at": "2026-12-09T12:00:00Z", "accepted_at": None, "declined_at": None, "version": 1, "content": CONTENT, "one_time_cents": 140000, "recurring_cents": 0, "discount_cents": 10000, "can_respond": True, "notice": "Aceite simples, não é assinatura qualificada."}
CHECK = [{"key": key, "label": label, "done": key == "pagamento", "done_at": "2026-12-09T12:00:00Z" if key == "pagamento" else None} for key, label in [("contatos", "Confirmar contatos"), ("identidade_visual", "Identidade visual"), ("dominio", "Domínio"), ("conteudo", "Conteúdo"), ("acessos", "Acessos"), ("pagamento", "Pagamento confirmado"), ("revisao", "Revisão"), ("aceite_final", "Aceite final"), ("publicacao", "Publicação"), ("treinamento", "Treinamento")]]
ORDER = {"id": 1, "number": "O-0001", "status": "onboarding", "payment_status": "paid", "company_id": 1, "company": {"id": 1, "name": "Cliente Exemplo"}, "proposal_id": 1, "proposal": {"id": 1, "number": "P-0001", "title": "Site institucional"}, "proposal_version": 1, "one_time_cents": 140000, "recurring_cents": 0, "checklist": CHECK, "paid_at": "2026-12-09T12:00:00Z", "payment_reference": "PIX", "completed_at": None, "canceled_at": None, "cancel_reason": None}


def page(data):
    return {"data": data, "meta": {"current_page": 1, "last_page": 1, "per_page": 25, "total": len(data)}}


def main():
    proc = subprocess.Popen(["node", str(ROOT / "node_modules/vite/bin/vite.js"), "--host", "127.0.0.1", "--port", "5174", "--strictPort"], cwd=ROOT, env={**os.environ, "VITE_API_URL": API}, stdout=subprocess.DEVNULL, stderr=subprocess.STDOUT)
    try:
        for _ in range(50):
            try:
                urllib.request.urlopen(BASE, timeout=1)
                break
            except Exception:
                time.sleep(.2)
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True, executable_path=r"C:\Program Files\Google\Chrome\Application\chrome.exe")
            for width in (375, 768, 1440, 1920):
                context = browser.new_context(viewport={"width": width, "height": 900})
                tab = context.new_page()
                errors = []
                requests = []
                tab.on("pageerror", lambda error: errors.append(str(error)))
                def mock(route):
                    req = route.request
                    path = urlparse(req.url).path.removeprefix("/api/v1")
                    requests.append((path, req.method, req.headers.get("authorization")))
                    data, status = {}, 200
                    if path == "/me": data = {"user": USER, "workspaces": [WS]}
                    elif path == "/workspaces/demo/proposals" and req.method == "GET": data = page([PROPOSAL])
                    elif path == "/workspaces/demo/proposals" and req.method == "POST":
                        body = req.post_data_json
                        assert body["company_id"] == 1 and body["opportunity_id"] == 1
                        assert body["content"]["items"][0]["unit_price_cents"] == 150000
                        data, status = PROPOSAL, 201
                    elif path == "/workspaces/demo/companies": data = page([{"id": 1, "name": "Cliente Exemplo"}])
                    elif path == "/workspaces/demo/opportunities": data = page([{"id": 1, "title": "Site institucional", "company_id": 1}])
                    elif path == "/workspaces/demo/catalog/products": data = page([])
                    elif path == "/workspaces/demo/proposals/1": data = PROPOSAL
                    elif path == "/workspaces/demo/proposals/1/send": data = {**PROPOSAL, "status": "sent", "token": "test-token", "public_url": BASE + "/proposta/test-token"}
                    elif path == "/workspaces/demo/orders": data = page([ORDER])
                    elif path == "/workspaces/demo/orders/1": data = ORDER
                    elif path == "/workspaces/demo/reports/revenue": data = {"period": {"from": "2026-11-10", "to": "2026-12-09"}, "source": "customer_contracts", "mrr_cents": 0, "active_recurring_orders": 0, "one_time_paid_in_period_cents": 140000, "orders_in_period": 1, "orders_by_status": {"awaiting_payment": 0, "onboarding": 1, "completed": 0, "canceled": 0}, "awaiting_payment_cents": 0, "refund_due_count": 0}
                    elif path == "/workspaces/demo/reports/proposals": data = {"period": {"from": "2026-11-10", "to": "2026-12-09"}, "sent": 0, "accepted": 0, "declined": 0, "pending": 0, "acceptance_rate": None, "avg_days_to_accept": None, "by_status": {"draft": 1, "sent": 0, "accepted": 0, "declined": 0, "canceled": 0}}
                    elif path == "/public/proposals/test-token": data = PUBLIC
                    elif path == "/public/proposals/test-token/accept": data = {**PUBLIC, "status": "accepted", "can_respond": False, "accepted_at": "2026-12-09T12:00:00Z"}
                    elif path == "/workspaces/demo/credits": data = {"available": 0}
                    else: raise AssertionError((req.method, path))
                    route.fulfill(status=status, content_type="application/json", headers={"Access-Control-Allow-Origin": "*"}, body=json.dumps(data))
                tab.route("**/api/v1/**", mock)
                tab.add_init_script("sessionStorage.setItem('leadforge.session', JSON.stringify({token:'test-session',user:{id:1,name:'Ana',email:'ana@example.com'},workspaces:[{slug:'demo',name:'Operação Demo',role:'owner',is_demo:false,permissions:['dashboard.view','companies.view','crm.view','crm.manage','catalog.view','proposals.view','proposals.manage','orders.view','orders.manage','reports.view']}] }))")
                for route, heading in (("/demo/proposals", "Propostas"), ("/demo/proposals/1", "P-0001"), ("/demo/orders", "Pedidos"), ("/demo/orders/1", "Pedido O-0001"), ("/demo/reports", "Relatórios"), ("/proposta/test-token", "Site institucional")):
                    tab.goto(BASE + route)
                    tab.get_by_role("heading", name=heading, exact=False).first.wait_for()
                    tab.wait_for_timeout(150)
                    assert tab.evaluate("document.documentElement.scrollWidth <= innerWidth"), (width, route, "horizontal scroll")
                    assert not errors, (width, route, errors)
                assert not any(path.startswith("/public/") and auth for path, _, auth in requests), "Token público enviou Authorization"
                assert tab.locator('meta[name="robots"]').get_attribute("content") == "noindex,nofollow,noarchive"
                tab.get_by_label("Seu nome").fill("João Silva")
                tab.get_by_label("Seu e-mail").fill("joao@example.com")
                tab.get_by_label("Li e concordo com a proposta").check()
                tab.get_by_role("button", name="Aceitar proposta").click()
                tab.get_by_text("Proposta aceita em", exact=False).wait_for()
                if width == 375:
                    tab.goto(BASE + "/demo/proposals/new?company_id=1&opportunity_id=1")
                    tab.get_by_role("heading", name="Nova proposta").wait_for()
                    tab.get_by_label("Título *").fill("Site institucional")
                    tab.get_by_label("Nome *").fill("Site")
                    tab.get_by_label("Preço unitário (R$) *").fill("1500")
                    tab.get_by_role("button", name="Salvar proposta").click()
                    tab.get_by_role("heading", name="P-0001", exact=False).wait_for()
                    tab.get_by_role("button", name="Enviar proposta").click()
                    tab.get_by_role("heading", name="Link da proposta enviada").wait_for()
                    assert tab.get_by_label("Link público da proposta").input_value().endswith("/proposta/test-token")
                assert not errors, errors
                context.close()
            browser.close()
        print("Fase 7: rotas, criação/envio, aceite, sessão pública e larguras 375/768/1440/1920 OK")
    finally:
        proc.terminate()
        proc.wait(timeout=10)


if __name__ == "__main__":
    main()

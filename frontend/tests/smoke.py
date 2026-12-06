"""Smoke test do front com respostas locais no formato do contrato da API."""
import json
import subprocess
import time
import urllib.request
from pathlib import Path
from urllib.parse import parse_qs, urlparse
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
BASE = "http://127.0.0.1:5173"
API = "http://mock.invalid/api/v1"
ALL = ["dashboard.view", "catalog.view", "catalog.manage", "companies.view", "companies.manage", "searches.run", "intelligence.run", "crm.view", "crm.manage", "sites.view", "sites.manage", "credits.view", "audit.view"]
WORKSPACE = {"slug": "demo", "name": "Operação Demo", "is_demo": True, "role": "owner", "permissions": ALL}
USER = {"id": 1, "name": "Ana", "email": "ana@example.com"}
PAGE_META = {"current_page": 1, "last_page": 1, "per_page": 25, "total": 1}
def page(items):
    return {"data": items, "links": {}, "meta": {**PAGE_META, "total": len(items)}}
COMPANY = {"id": 1, "name": "Barbearia Horizonte", "city": "Santos", "state": "SP", "segment": "barbearia", "status": "new", "is_demo": True, "latest_score": {"score": 82, "coverage": 70, "band": "high", "incomplete": False}, "sources": []}
PRODUCT = {"id": 1, "name": "Site Essencial", "slug": "site-essencial", "kind": "site", "description": "Site institucional", "segments": ["barbearia"], "supplier": None, "sla": None, "direct_cost_cents": 1000, "available": True, "is_demo": True, "prices": [{"kind": "recurring", "amount_cents": 5000, "currency": "BRL"}]}
STAGE = {"id": 1, "key": "new", "name": "Contato", "position": 1, "kind": "open"}
OPPORTUNITY = {"id": 1, "title": "Site para Barbearia Horizonte", "company_id": 1, "company": COMPANY, "product_id": 1, "product": PRODUCT, "owner": USER, "stage_id": 1, "stage": STAGE, "status": "open", "estimated_value_cents": 50000, "probability": 50, "events": [], "notes": [], "tasks": []}
TASK = {"id": 1, "title": "Retornar contato", "due_at": "2026-12-07T13:00:00Z", "completed_at": None, "assignee": USER, "opportunity": OPPORTUNITY}
DASHBOARD = {"period": {"from": "2026-11-07", "to": "2026-12-06"}, "contains_demo_data": True, "companies": {"total": 1, "new_in_period": 1, "by_status": {"new": 1, "qualified": 0, "disqualified": 0}}, "searches": {"count_in_period": 0}, "audits": {"count_in_period": 0}, "opportunities": {"open_count": 1, "open_value_cents": 50000, "won_count": 0, "won_value_cents": 0, "lost_count": 0, "win_rate": None, "by_stage": [{"stage_id": 1, "name": "Contato", "kind": "open", "count": 1, "value_cents": 50000}]}, "tasks": {"overdue": 0}, "credits": {"available": 12, "consumed_in_period": 0}, "usage": [], "top_scores": [{"company_id": 1, "name": COMPANY["name"], "city": "Santos", "state": "SP", "segment": "barbearia", "is_demo": True, "score": 82, "coverage": 70, "band": "high", "incomplete": False}], "upcoming_tasks": [TASK], "recent_activity": []}
CREDITS = {"available": 12, "reserved": 0, "balance": 12, "ledger": page([]), "usage": []}
INTELLIGENCE = {"audit": None, "findings": [], "score": COMPANY["latest_score"], "recommendations": []}
SEARCH = {"id": 3, "kind": "import", "provider": "csv_import", "filters": {"filename": "empresas.csv"}, "status": "succeeded", "estimated_credits": 0, "charged_credits": 0, "results_count": 26, "error": None}

def axe_check(tab, label):
    tab.add_script_tag(path=str(ROOT / "node_modules" / "axe-core" / "axe.min.js"))
    violations = tab.evaluate("async () => (await axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']}})).violations.map(v => ({id:v.id, nodes:v.nodes.map(n=>n.target)}))")
    assert not violations, (label, violations)

def phase2(browser):
    """Landing pública, superadmin e senha com respostas locais da fase 2."""
    admin_user = {"id": 9, "name": "Admin", "email": "admin@example.com", "is_superadmin": True}
    managed = {"id": 7, "name": "Cliente Exemplo", "slug": "cliente-exemplo", "status": "active", "is_demo": False, "members_count": 1, "companies_count": 0, "opportunities_count": 0, "credits_available": 4, "created_at": "2026-12-06T12:00:00Z"}
    overview = {"workspaces": {"total": 1, "active": 1, "suspended": 0}, "users": {"total": 1}, "access_requests": {"new": 1, "total": 1}, "credits": {"granted_total": 4, "consumed_total": 0, "consumed_30d": 0, "reserved_now": 0}, "usage_30d": {"searches": 0, "diagnostics": 0}, "failed_jobs": 1}
    request_row = {"id": 11, "name": "Lia", "email": "lia@example.com", "company": "Estúdio Lia", "phone": None, "message": "Quero conhecer.", "status": "new", "notes": None, "handled_by": None, "handled_at": None, "created_at": "2026-12-06T12:00:00Z"}
    captured = []
    context = browser.new_context(viewport={"width": 375, "height": 812})
    tab = context.new_page()
    errors = []
    tab.on("pageerror", lambda error: errors.append(str(error)))
    def handle(route):
        req = route.request
        parsed = urlparse(req.url)
        path = parsed.path.removeprefix("/api/v1")
        body = req.post_data_json if req.method in ("POST", "PATCH") and req.post_data else None
        captured.append((req.method, path, body, req.headers))
        status = 200
        value = None
        if path == "/public/access-requests":
            assert req.headers.get("authorization") is None
            assert body["website"] == ""
            if body["email"] == "invalid@example.com":
                status, value = 422, {"message": "Dados inválidos.", "errors": {"company": ["Empresa inválida."]}}
            elif body["email"] == "limited@example.com":
                status, value = 429, {"message": "Muitas solicitações."}
            else: status, value = 202, {"message": "Recebemos sua solicitação."}
        elif path == "/auth/login": value = {"token": "admin-token" if body["email"] == admin_user["email"] else "user-token", "user": admin_user if body["email"] == admin_user["email"] else USER, "workspaces": [] if body["email"] == admin_user["email"] else [WORKSPACE]}
        elif path == "/me": value = {"user": admin_user if req.headers.get("authorization") == "Bearer admin-token" else USER, "workspaces": [] if req.headers.get("authorization") == "Bearer admin-token" else [WORKSPACE]}
        elif path == "/auth/password":
            if body["current_password"] == "wrong-password": status, value = 422, {"message": "Dados inválidos.", "errors": {"current_password": ["Senha atual incorreta."]}}
            elif body["current_password"] == "limited-password": status, value = 429, {"message": "Limite excedido."}
            else: status = 204
        elif path == "/auth/logout": status = 204
        elif path == "/admin/overview": value = overview
        elif path == "/admin/workspaces" and req.method == "GET": value = page([managed])
        elif path == "/admin/workspaces" and req.method == "POST": status, value = 201, {**managed, "id": 8, "name": body["name"], "owner": {"id": 10, "name": body.get("owner_name", "Lia"), "email": body["owner_email"]}, "temporary_password": "temporary-secret"}
        elif path == "/admin/workspaces/7" and req.method == "GET": value = {**managed, "members": [{"id": 10, "name": "Cliente", "email": "cliente@example.com", "role": {"key": "owner", "name": "Proprietário"}}]}
        elif path == "/admin/workspaces/7" and req.method == "PATCH": value = {**managed, **body, "members": []}
        elif path == "/admin/workspaces/7/credits": status, value = 201, {"granted": body["amount"], "balance_after": 9, "workspace": {**managed, "credits_available": 9}}
        elif path == "/admin/access-requests" and req.method == "GET": value = page([request_row])
        elif path == "/admin/access-requests/11" and req.method == "PATCH": value = {**request_row, **body}
        elif path.startswith("/workspaces/demo/"): value = response(path, req.method, parse_qs(parsed.query))
        else: raise AssertionError((req.method, path))
        route.fulfill(status=status, content_type="application/json", headers={"Access-Control-Allow-Origin": "*", "X-Request-Id": "mock-2"}, body="" if status == 204 else json.dumps(value))
    tab.route("**/api/v1/**", handle)
    tab.goto(BASE + "/")
    tab.get_by_role("heading", name="Transforme prospecção").wait_for()
    assert tab.get_by_text("Exemplo ilustrativo com dados fictícios").is_visible()
    assert tab.evaluate("document.documentElement.scrollWidth <= innerWidth"), "landing com rolagem horizontal a 375 px"
    axe_check(tab, "landing 375 px")
    tab.get_by_role("button", name="Seções da página").click()
    tab.get_by_role("navigation", name="Seções da página").get_by_role("link", name="Motores").click()
    assert tab.url.endswith("#motores")
    tab.get_by_label("Nome *").fill("Lia")
    tab.get_by_label("E-mail *").fill("invalid@example.com")
    tab.get_by_label("Empresa *").fill("Estúdio Lia")
    tab.get_by_role("button", name="Enviar solicitação").click()
    tab.get_by_text("Empresa inválida.").wait_for()
    tab.get_by_label("E-mail *").fill("limited@example.com")
    tab.get_by_role("button", name="Enviar solicitação").click()
    tab.get_by_text("Tente novamente mais tarde.", exact=False).wait_for()
    tab.get_by_label("E-mail *").fill("lia@example.com")
    tab.get_by_role("button", name="Enviar solicitação").click()
    tab.get_by_text("Recebemos sua solicitação.").wait_for()
    assert tab.get_by_role("button", name="Enviar solicitação").count() == 0
    tab.goto(BASE + "/login")
    tab.get_by_label("E-mail").fill(USER["email"])
    tab.get_by_label("Senha").fill("test-password")
    tab.get_by_role("button", name="Entrar", exact=True).click()
    tab.get_by_text("Olá, Ana!").wait_for()
    tab.goto(BASE + "/admin")
    tab.wait_for_url(BASE + "/demo/dashboard")
    assert tab.get_by_role("heading", name="Visão geral").count() == 0
    tab.locator(".user-trigger").click()
    tab.get_by_role("menuitem", name="Alterar senha").click()
    tab.get_by_role("heading", name="Alterar senha").wait_for()
    tab.get_by_label("Senha atual").fill("test-password")
    tab.get_by_label("Nova senha", exact=True).fill("changed-password")
    tab.get_by_label("Confirmar nova senha").fill("changed-password")
    tab.get_by_label("Senha atual").fill("wrong-password")
    tab.get_by_role("button", name="Alterar senha").click()
    tab.get_by_text("Senha atual incorreta.").wait_for()
    tab.get_by_label("Senha atual").fill("limited-password")
    tab.get_by_role("button", name="Alterar senha").click()
    tab.get_by_text("Muitas tentativas de alteração.", exact=False).wait_for()
    tab.get_by_label("Senha atual").fill("test-password")
    tab.get_by_role("button", name="Alterar senha").click()
    tab.get_by_text("Senha alterada.", exact=False).wait_for()
    assert tab.get_by_label("Senha atual").input_value() == ""
    assert any(m == "POST" and path == "/auth/password" for m,path,_,_ in captured)
    tab.goto(BASE + "/login")
    tab.get_by_label("E-mail").fill(admin_user["email"])
    tab.get_by_label("Senha").fill("test-password")
    tab.get_by_role("button", name="Entrar", exact=True).click()
    tab.get_by_role("heading", name="Visão geral").wait_for()
    assert tab.get_by_text("trabalho(s) com falha").is_visible()
    assert tab.evaluate("document.documentElement.scrollWidth <= innerWidth"), "admin com rolagem horizontal a 375 px"
    axe_check(tab, "admin overview")
    tab.get_by_role("button", name="Abrir navegação").click()
    tab.get_by_role("link", name="Workspaces", exact=True).click()
    tab.get_by_role("button", name="Criar workspace").click()
    axe_check(tab, "admin criar workspace")
    modal = tab.locator(".modal")
    modal.get_by_label("Nome do workspace *").fill("Estúdio Lia")
    modal.get_by_label("E-mail do proprietário *").fill("lia@example.com")
    modal.get_by_role("button", name="Criar workspace").click()
    modal.get_by_text("Anote agora: não será exibida de novo.").wait_for()
    assert modal.get_by_label("Senha temporária").input_value() == "temporary-secret"
    modal.get_by_role("button", name="Concluir").click()
    tab.get_by_role("button", name="Criar workspace").click()
    assert tab.locator(".modal").get_by_text("temporary-secret").count() == 0
    tab.locator(".modal").get_by_role("button", name="Cancelar").click()
    tab.get_by_role("link", name="Detalhes").click()
    tab.get_by_role("button", name="Suspender workspace").click()
    tab.get_by_text("Todos os membros perderão acesso", exact=False).wait_for()
    assert not any(m == "PATCH" and path == "/admin/workspaces/7" for m,path,_,_ in captured)
    tab.get_by_role("alertdialog").get_by_role("button", name="Confirmar").click()
    assert any(m == "PATCH" and path == "/admin/workspaces/7" and body["status"] == "suspended" for m,path,body,_ in captured)
    tab.get_by_label("Quantidade *").fill("5")
    tab.get_by_label("Motivo *").fill("Ajuste autorizado")
    tab.get_by_role("button", name="Conceder créditos").click()
    tab.get_by_text("5 crédito(s) concedido(s).", exact=False).wait_for()
    grants = [(body, headers) for m,path,body,headers in captured if m == "POST" and path == "/admin/workspaces/7/credits"]
    assert len(grants) == 1 and grants[0][1].get("idempotency-key") and grants[0][0] == {"amount": 5, "reason": "Ajuste autorizado"}
    tab.get_by_role("button", name="Abrir navegação").click()
    tab.get_by_role("link", name="Solicitações de acesso").click()
    tab.get_by_text("Estúdio Lia").wait_for()
    tab.get_by_role("button", name="Criar workspace").click()
    assert tab.locator(".modal").get_by_label("Nome do workspace *").input_value() == "Estúdio Lia"
    assert tab.locator(".modal").get_by_label("E-mail do proprietário *").input_value() == "lia@example.com"
    tab.locator(".modal").get_by_role("button", name="Criar workspace").click()
    tab.locator(".modal").get_by_role("button", name="Marcar solicitação como convertida").click()
    assert any(m == "PATCH" and path == "/admin/access-requests/11" and body["status"] == "converted" for m,path,body,_ in captured)
    assert not errors, errors
    context.close()

def phase3(browser):
    """Geração em lote, edição, publicação, mensagem e visita com API local."""
    companies = [{**COMPANY, "id": i, "name": f"Empresa de exemplo {i}", "do_not_contact": False} for i in range(1, 5)]
    templates = [{"key": "barbearia", "name": "Barbearia", "description": "Escuro", "segments": ["barbearia"], "palette": {"bg": "#0f0f10", "ink": "#fff", "accent": "#d4a24c", "accent_ink": "#111", "soft": "#222"}}]
    sites = []
    messages = []
    captured = []
    context = browser.new_context(viewport={"width": 375, "height": 812})
    tab = context.new_page()
    errors = []
    tab.on("pageerror", lambda error: errors.append(str(error)))
    def public_site(route):
        parsed = urlparse(route.request.url)
        if parsed.hostname == "sample1.teatende.online" and not parsed.query:
            sites[0]["views_count"] += 1
            sites[0]["first_viewed_at"] = "2026-12-06T13:00:00Z"
            sites[0]["last_viewed_at"] = "2026-12-06T13:00:00Z"
        route.fulfill(status=200, content_type="text/html", body="<html lang='pt-BR'><title>Prévia</title><body>Site de exemplo</body></html>")
    context.route("**/*.teatende.online/**", public_site)
    context.route("**/wa.me/**", lambda route: route.fulfill(status=200, content_type="text/html", body="<html><body>WhatsApp simulado</body></html>"))
    def handle(route):
        req = route.request
        parsed = urlparse(req.url)
        path = parsed.path.removeprefix("/api/v1")
        data = req.post_data_json if req.method in ("POST", "PATCH") and req.post_data else None
        captured.append((req.method, path, data))
        status, value = 200, None
        if path == "/auth/login": value = {"token": "site-token", "user": USER, "workspaces": [WORKSPACE]}
        elif path == "/me": value = {"user": USER, "workspaces": [WORKSPACE]}
        elif path == "/workspaces/demo/credits": value = CREDITS
        elif path == "/workspaces/demo/companies": value = page(companies)
        elif path.startswith("/workspaces/demo/companies/") and path.endswith("/opt-out"):
            company_id = int(path.split("/")[4])
            companies[company_id-1]["do_not_contact"] = True
            for site in sites:
                if site["company_id"] == company_id: site["status"] = "unpublished"
            value = companies[company_id-1]
        elif path.startswith("/workspaces/demo/companies/"): value = companies[int(path.split("/")[4])-1]
        elif path == "/workspaces/demo/site-templates": value = {"data": templates}
        elif path == "/workspaces/demo/sites" and req.method == "GET": value = page(sites)
        elif path == "/workspaces/demo/sites" and req.method == "POST":
            i = data["company_id"]
            value = {**sites[0], "id": i, "company_id": i, "company": companies[i-1], "subdomain": f"sample{i}", "url": f"https://sample{i}.teatende.online", "preview_url": f"https://sample{i}.teatende.online/?preview=mock"}
            sites.append(value)
            status = 201
        elif path == "/workspaces/demo/sites/bulk":
            assert len(data["company_ids"]) == 3
            for company in (item for item in companies if item["id"] in data["company_ids"]):
                i = company["id"]
                sites.append({"id": i, "company_id": i, "company": company, "template_key": "barbearia", "subdomain": f"sample{i}", "status": "draft", "content": {"tagline": "Texto inicial", "about": "Sobre", "cta_label": "Falar", "address": "", "services": [{"title": "Corte", "description": "Descrição"}]}, "sender_name": data.get("sender_name"), "sender_phone": data.get("sender_phone"), "published_at": None, "unpublished_at": None, "views_count": 0, "first_viewed_at": None, "last_viewed_at": None, "url": f"https://sample{i}.teatende.online", "preview_url": f"https://sample{i}.teatende.online/?preview=mock", "created_at": "2026-12-06T12:00:00Z", "updated_at": "2026-12-06T12:00:00Z"})
            status, value = 201, {"created": sites, "skipped": []}
        elif path == "/workspaces/demo/sites/1" and req.method == "GET": value = {**sites[0], "messages": messages}
        elif path == "/workspaces/demo/sites/4" and req.method == "GET": value = {**sites[-1], "messages": []}
        elif path == "/workspaces/demo/sites/1" and req.method == "PATCH":
            sites[0].update({k:v for k,v in data.items() if k != "content"})
            sites[0]["content"].update(data["content"])
            sites[0]["updated_at"] = "2026-12-06T12:05:00Z"
            value = sites[0]
        elif path == "/workspaces/demo/sites/1/publish": sites[0]["status"] = "published"; value = sites[0]
        elif path == "/workspaces/demo/sites/1/messages" and req.method == "GET": value = {"data": messages}
        elif path == "/workspaces/demo/sites/4/messages" and req.method == "GET": value = {"data": []}
        elif path == "/workspaces/demo/sites/1/messages" and req.method == "POST":
            value = {"id": 1, "variant": data["variant"], "body": "Olá, veja o site. SAIR", "wa_url": "https://wa.me/5511999991234?text=Ol%C3%A1", "status": "draft", "created_at": "2026-12-06T12:10:00Z", "sent_at": None}
            messages.append(value)
            status = 201
        elif path == "/workspaces/demo/sites/1/messages/1/sent": messages[0]["status"] = "sent"; value = messages[0]
        else: raise AssertionError((req.method, path))
        route.fulfill(status=status, content_type="application/json", headers={"Access-Control-Allow-Origin": "*"}, body=json.dumps(value))
    tab.route("**/api/v1/**", handle)
    tab.goto(BASE + "/login")
    tab.get_by_label("E-mail").fill(USER["email"])
    tab.get_by_label("Senha").fill("test-password")
    tab.get_by_role("button", name="Entrar", exact=True).click()
    tab.goto(BASE + "/demo/sites")
    tab.get_by_role("heading", name="Sites", exact=True).wait_for()
    assert tab.get_by_text("Nenhum site nesta seleção").is_visible()
    axe_check(tab, "sites vazios")
    tab.get_by_role("button", name="Gerar sites").first.click()
    modal = tab.locator(".modal")
    modal.get_by_text("Empresa de exemplo 1").wait_for()
    axe_check(tab, "gerar sites")
    for i in range(1, 4):
        modal.get_by_text(f"Empresa de exemplo {i}").click()
    modal.get_by_label("Seu nome").fill("Ana")
    modal.get_by_label("Seu WhatsApp").fill("11999991234")
    modal.get_by_role("button", name="Gerar 3 site(s)").click()
    modal.get_by_text("3 criado(s)").wait_for()
    modal.get_by_role("button", name="Abrir rascunho").first.click()
    tab.get_by_role("heading", name="Pré-visualização").wait_for()
    assert tab.locator("iframe").get_attribute("src").endswith("?preview=mock")
    tab.get_by_role("button", name="Celular").click()
    assert tab.locator("iframe").evaluate("el => el.style.width") == "390px"
    axe_check(tab, "detalhe do site")
    tab.get_by_label("Slogan").fill("Texto revisado")
    tab.get_by_role("button", name="Salvar alterações").click()
    tab.get_by_text("Site atualizado.").wait_for()
    assert sites[0]["content"]["tagline"] == "Texto revisado"
    tab.get_by_role("button", name="Publicar", exact=True).click()
    tab.get_by_role("alertdialog").get_by_role("button", name="Confirmar").click()
    tab.get_by_text("Site publicado.").wait_for()
    assert sites[0]["status"] == "published"
    tab.get_by_role("button", name="Compor mensagem").click()
    tab.get_by_label("Texto para enviar").wait_for()
    tab.get_by_label("Texto para enviar").fill("Texto editado para envio manual")
    with context.expect_page() as popup_info:
        tab.get_by_role("link", name="Abrir no WhatsApp").click()
    popup = popup_info.value
    assert "text=Texto%20editado" in popup.url
    popup.close()
    tab.get_by_role("button", name="Marcar como enviada").click()
    tab.get_by_text("Mensagem marcada como enviada.").wait_for()
    assert messages[0]["status"] == "sent"
    with context.expect_page() as public_info:
        tab.get_by_role("link", name="Abrir site", exact=True).click()
    public_info.value.close()
    tab.get_by_role("button", name="Atualizar visitas").click()
    tab.get_by_text("1", exact=True).first.wait_for()
    assert sites[0]["views_count"] == 1
    assert any(m == "POST" and path.endswith("/sites/bulk") for m,path,_ in captured)
    tab.goto(BASE + "/demo/radar")
    tab.get_by_role("button", name="Detalhes").nth(2).click()
    drawer = tab.locator(".drawer")
    drawer.get_by_role("button", name="Marcar como não contatar").click()
    tab.get_by_role("alertdialog").get_by_role("button", name="Confirmar").click()
    assert companies[2]["do_not_contact"] and sites[2]["status"] == "unpublished"
    drawer.get_by_role("button", name="Fechar").click()
    tab.get_by_role("button", name="Detalhes").nth(3).click()
    tab.locator(".drawer").get_by_role("button", name="Gerar site").click()
    tab.get_by_role("heading", name="Empresa de exemplo 4").wait_for()
    assert any(m == "POST" and path == "/workspaces/demo/sites" and data["company_id"] == 4 for m,path,data in captured)
    assert not errors, errors
    context.close()

def response(path, method, query):
    if path == "/auth/login": return {"token": "mock-token", "user": USER, "workspaces": [WORKSPACE]}
    if path == "/me": return {"user": USER, "workspaces": [WORKSPACE]}
    if path == "/auth/logout": return None
    path = path.removeprefix("/workspaces/demo")
    if path == "/dashboard": return DASHBOARD
    if path == "/credits": return CREDITS
    if path == "/catalog/products": return page([PRODUCT])
    if path == "/companies": return page([COMPANY])
    if path == "/companies/1": return COMPANY
    if path == "/companies/1/intelligence": return INTELLIGENCE
    if path == "/searches": return page([SEARCH])
    if path == "/searches/3": return SEARCH
    if path == "/searches/3/results":
        number = int(query.get("page", ["1"])[0])
        rows = [{"id": i, "outcome": "created", "company": {**COMPANY, "id": i, "name": f"Empresa {i}"}} for i in range((number-1)*25+1, min(number*25, 26)+1)]
        return {"data": rows, "links": {}, "meta": {"current_page": number, "last_page": 2, "per_page": 25, "total": 26}}
    if path == "/searches/estimate": return {"estimated_credits": 2, "available_credits": 12, "provider": {"key": "demo", "label": "Demonstração", "is_demo": True}}
    if path == "/pipelines": return [{"id": 1, "name": "Padrão", "is_default": True, "stages": [STAGE]}]
    if path == "/members": return {"data": [{"id": 1, "name": "Ana", "email": "ana@example.com", "role": {"key": "owner", "name": "Proprietária"}}]}
    if path == "/opportunities": return page([OPPORTUNITY])
    if path == "/opportunities/1": return OPPORTUNITY
    if path == "/tasks": return page([TASK])
    if path == "/audit-logs": return page([])
    if method in ("POST", "PATCH"): return {"id": 2, "status": "queued"}
    raise AssertionError(f"Endpoint não preparado: {method} {path}")

def main():
    proc = subprocess.Popen(["node", str(ROOT / "node_modules" / "vite" / "bin" / "vite.js"), "--host", "127.0.0.1", "--port", "5173", "--strictPort"], cwd=ROOT, env={**__import__('os').environ, "VITE_API_URL": API}, stdout=subprocess.DEVNULL, stderr=subprocess.STDOUT)
    try:
        for _ in range(100):
            try:
                urllib.request.urlopen(BASE, timeout=1)
                break
            except Exception:
                time.sleep(.2)
        else:
            raise RuntimeError("Vite não iniciou em 127.0.0.1:5173")
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True, executable_path=r"C:\Program Files\Google\Chrome\Application\chrome.exe")
            context = browser.new_context(viewport={"width": 1440, "height": 900})
            tab = context.new_page()
            errors = []
            tab.on("pageerror", lambda error: errors.append(str(error)))
            requests = []
            def handle(route):
                request = route.request
                parsed = urlparse(request.url)
                path = parsed.path.removeprefix("/api/v1")
                requests.append((request.method, path, request.post_data_json if request.method in ("POST", "PATCH") and request.headers.get("content-type", "").startswith("application/json") else None))
                value = response(path, request.method, parse_qs(parsed.query))
                route.fulfill(status=204 if value is None else 200, content_type="application/json", headers={"Access-Control-Allow-Origin": "*", "X-Request-Id": "mock-1"}, body="" if value is None else json.dumps(value))
            tab.route("**/api/v1/**", handle)
            tab.goto(BASE + "/login")
            tab.get_by_label("E-mail").fill(USER["email"])
            tab.get_by_label("Senha").fill("test123")
            tab.get_by_role("button", name="Entrar", exact=True).click()
            tab.get_by_text("Olá, Ana!").wait_for()
            tab.add_script_tag(path=str(ROOT / "node_modules" / "axe-core" / "axe.min.js"))
            dashboard_a11y = tab.evaluate("async () => (await axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']}})).violations.map(v => ({id:v.id, nodes:v.nodes.map(n=>n.target)}))")
            assert not dashboard_a11y, dashboard_a11y
            tab.get_by_role("button", name="Ana owner").click()
            tab.get_by_role("menuitem", name="Sair da conta").wait_for()
            tab.keyboard.press("Escape")
            tab.screenshot(path=str(ROOT / "tests" / "dashboard-smoke.png"), full_page=True)
            for path, text in [("catalog", "Site Essencial"), ("radar", "Barbearia Horizonte"), ("intelligence", "Inteligência comercial"), ("crm", "Site para Barbearia Horizonte"), ("tasks", "Retornar contato"), ("credits", "Créditos e consumo"), ("audit", "Auditoria")]:
                tab.goto(BASE + "/demo/" + path)
                tab.get_by_text(text, exact=False).first.wait_for()
                tab.add_script_tag(path=str(ROOT / "node_modules" / "axe-core" / "axe.min.js"))
                violations = tab.evaluate("async () => (await axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']}})).violations.map(v => ({id:v.id, nodes:v.nodes.map(n=>n.target)}))")
                assert not violations, (path, violations)
            tab.goto(BASE + "/demo/catalog")
            tab.get_by_role("button", name="Novo produto").click()
            tab.add_script_tag(path=str(ROOT / "node_modules" / "axe-core" / "axe.min.js"))
            modal_a11y = tab.evaluate("async () => (await axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']}})).violations.map(v => ({id:v.id, nodes:v.nodes.map(n=>n.target)}))")
            assert not modal_a11y, modal_a11y
            assert tab.locator(".modal").get_by_role("button", name="Fechar").evaluate("element => element === document.activeElement")
            tab.keyboard.press("Shift+Tab")
            assert tab.locator(".modal").get_by_role("button", name="Salvar produto").evaluate("element => element === document.activeElement")
            tab.locator(".modal input").first.fill("Automação de agenda")
            tab.get_by_role("button", name="Salvar produto").click()
            tab.get_by_text("Produto criado.").wait_for()
            tab.goto(BASE + "/demo/radar")
            tab.get_by_text("82/100").wait_for()
            tab.get_by_role("button", name="Nova pesquisa").click()
            tab.add_script_tag(path=str(ROOT / "node_modules" / "axe-core" / "axe.min.js"))
            search_a11y = tab.evaluate("async () => (await axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']}})).violations.map(v => ({id:v.id, nodes:v.nodes.map(n=>n.target)}))")
            assert not search_a11y, search_a11y
            tab.locator(".modal input").first.fill("Santos")
            tab.get_by_role("button", name="Calcular custo").click()
            tab.get_by_text("Estimativa: 2 créditos").wait_for()
            tab.goto(BASE + "/demo/searches?search_id=3")
            tab.get_by_text("Empresa 1", exact=True).wait_for()
            tab.locator(".drawer").get_by_role("button", name="Próxima").click()
            tab.get_by_text("Empresa 26", exact=True).wait_for()
            assert "result_page=2" in tab.url
            tab.goto(BASE + "/demo/crm")
            tab.get_by_role("button", name="Detalhes").click()
            drawer = tab.locator(".drawer")
            drawer.get_by_role("button", name="Editar oportunidade").click()
            tab.add_script_tag(path=str(ROOT / "node_modules" / "axe-core" / "axe.min.js"))
            crm_a11y = tab.evaluate("async () => (await axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']}})).violations.map(v => ({id:v.id, nodes:v.nodes.map(n=>n.target)}))")
            assert not crm_a11y, crm_a11y
            drawer.get_by_label("Origem").fill("indicacao")
            drawer.get_by_label("Responsável").select_option("1")
            drawer.get_by_label("Fechamento previsto").fill("2026-12-20")
            drawer.get_by_role("button", name="Salvar alterações").click()
            tab.get_by_text("Oportunidade atualizada.").wait_for()
            assert any(m == "PATCH" and p == "/workspaces/demo/opportunities/1" and data.get("source") == "indicacao" and data.get("owner_id") == 1 and data.get("expected_close_date") == "2026-12-20" for m,p,data in requests if data)
            tab.goto(BASE + "/demo/tasks")
            tab.get_by_role("button", name="Editar").click()
            tab.add_script_tag(path=str(ROOT / "node_modules" / "axe-core" / "axe.min.js"))
            task_a11y = tab.evaluate("async () => (await axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']}})).violations.map(v => ({id:v.id, nodes:v.nodes.map(n=>n.target)}))")
            assert not task_a11y, task_a11y
            modal = tab.locator(".modal")
            modal.get_by_label("Título *").fill("Retornar contato amanhã")
            modal.get_by_label("Prazo").fill("2026-12-08T14:00")
            modal.get_by_role("button", name="Salvar tarefa").click()
            tab.get_by_text("Tarefa atualizada.").wait_for()
            assert any(m == "PATCH" and p == "/workspaces/demo/tasks/1" and data.get("title") == "Retornar contato amanhã" and data.get("due_at") for m,p,data in requests if data)
            tab.get_by_role("button", name="Nova tarefa").click()
            tab.locator(".modal input").first.fill("Ligar para cliente")
            tab.get_by_role("button", name="Criar tarefa").click()
            tab.get_by_text("Tarefa criada.").wait_for()
            tab.goto(BASE + "/demo/radar")
            tab.get_by_role("button", name="Importar CSV").click()
            tab.add_script_tag(path=str(ROOT / "node_modules" / "axe-core" / "axe.min.js"))
            import_a11y = tab.evaluate("async () => (await axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']}})).violations.map(v => ({id:v.id, nodes:v.nodes.map(n=>n.target)}))")
            assert not import_a11y, import_a11y
            tab.set_viewport_size({"width": 390, "height": 844})
            tab.goto(BASE + "/demo/dashboard")
            tab.get_by_text("Olá, Ana!").wait_for()
            tab.screenshot(path=str(ROOT / "tests" / "dashboard-mobile-smoke.png"), full_page=True)
            assert not errors, errors
            phase2(browser)
            phase3(browser)
            browser.close()
            print("Smoke OK: fases 1–3, Fábrica de Sites e axe.")
    finally:
        subprocess.run(["taskkill", "/PID", str(proc.pid), "/T", "/F"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

if __name__ == "__main__": main()

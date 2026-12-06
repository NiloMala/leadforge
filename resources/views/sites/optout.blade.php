<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Não quero receber contato</title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f4f5f8;color:#111827;font:16px/1.6 system-ui,sans-serif}main{max-width:460px;margin:20px;background:#fff;border-radius:20px;padding:34px;box-shadow:0 10px 40px rgba(0,0,0,.08)}h1{margin:0 0 10px;font-size:24px}button{margin-top:12px;padding:13px 22px;border:0;border-radius:999px;background:#111827;color:#fff;font-weight:700;font-size:16px;cursor:pointer}a{color:#2563eb}</style>
</head>
<body><main>
@if($done)
    <h1>Pronto, tudo certo.</h1>
    <p>Registramos o seu pedido: <strong>{{ $name }}</strong> não receberá mais contato por este assunto e esta proposta saiu do ar.</p>
@else
    <h1>Não quero receber contato</h1>
    <p>Esta página é uma proposta de site feita para <strong>{{ $name }}</strong>. Se você não quer receber mais mensagens sobre ela, confirme abaixo. A proposta sai do ar e ninguém mais entrará em contato.</p>
    <form method="post" action="/descadastrar"><button type="submit">Confirmar</button></form>
    <p><a href="/">Voltar para a proposta</a></p>
@endif
</main></body></html>

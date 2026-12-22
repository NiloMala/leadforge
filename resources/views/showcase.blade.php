@php
    $brl = fn ($c) => 'R$ '.number_format($c / 100, 2, ',', '.');
    $desc = \Illuminate\Support\Str::limit($content['subtitle'], 150);
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $product->name }} para {{ $company->name }}</title>
<meta name="description" content="{{ $desc }}">
<meta name="robots" content="noindex, nofollow">
<meta property="og:title" content="{{ $product->name }} para {{ $company->name }}">
<meta property="og:description" content="{{ $desc }}">
<style>
:root{--ink:#0f1f1a;--muted:#51605a;--brand:#17352b;--accent:#1fa971;--soft:#eef6f2;--line:#dbe7e1}
*{box-sizing:border-box}html{scroll-behavior:smooth}
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--ink);background:#fff;line-height:1.55}
.wrap{max-width:980px;margin:0 auto;padding:0 22px}
header.top{background:var(--brand);color:#fff;padding:14px 0}
header.top .wrap{display:flex;justify-content:space-between;align-items:center;gap:12px;font-size:14px}
header.top b{font-size:16px}
.hero{background:linear-gradient(160deg,var(--brand),#0d2119);color:#fff;padding:56px 0 64px}
.tag{display:inline-block;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.25);border-radius:999px;padding:5px 14px;font-size:13px;margin-bottom:18px}
.hero h1{font-size:clamp(28px,5vw,46px);line-height:1.12;margin:0 0 16px;letter-spacing:-.02em}
.hero p{font-size:clamp(16px,2.2vw,19px);max-width:640px;margin:0 0 26px;color:#d7e8df}
.btns{display:flex;flex-wrap:wrap;gap:12px}
.btn{display:inline-block;padding:14px 24px;border-radius:12px;font-weight:700;text-decoration:none;font-size:16px;border:2px solid transparent}
.btn-primary{background:var(--accent);color:#06251a}
.btn-ghost{border-color:rgba(255,255,255,.5);color:#fff}
section{padding:54px 0}
.video{margin:-34px auto 0;position:relative;z-index:2}.video video{display:block;width:100%;max-height:70vh;background:#000;border-radius:18px;box-shadow:0 24px 60px rgba(7,24,18,.35)}.video p{margin:10px 4px 0;font-size:14px;color:var(--muted)}
section h2{font-size:clamp(22px,3.4vw,32px);margin:0 0 8px;letter-spacing:-.01em}
.sub{color:var(--muted);margin:0 0 26px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}
.card{background:var(--soft);border:1px solid var(--line);border-radius:16px;padding:20px}
.card h3{margin:0 0 6px;font-size:17px}.card p{margin:0;color:var(--muted);font-size:15px}
.raiox{list-style:none;margin:0;padding:0;display:grid;gap:10px}.raiox li{display:flex;gap:12px;align-items:flex-start;background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px 16px}
.raiox .dot{flex:none;width:22px;height:22px;border-radius:50%;margin-top:2px;display:inline-flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;color:#fff}.raiox .good .dot{background:var(--accent)}.raiox .gap .dot{background:#c9822b}
.draft{margin-top:18px;display:flex;flex-wrap:wrap;gap:14px;align-items:center;background:var(--soft);border:1px solid var(--line);border-radius:16px;padding:18px 20px}.draft p{margin:0;flex:1 1 260px;color:var(--muted)}
.num{display:inline-flex;width:34px;height:34px;border-radius:50%;background:var(--brand);color:#fff;align-items:center;justify-content:center;font-weight:700;margin-bottom:10px}
.price{background:var(--soft);border-radius:20px;border:1px solid var(--line);padding:30px;text-align:center}
.price .v{font-size:clamp(30px,6vw,46px);font-weight:800;color:var(--brand);letter-spacing:-.02em}
.price small{display:block;color:var(--muted);margin-top:6px}
.cta{background:var(--brand);color:#fff;text-align:center;border-radius:22px;padding:42px 22px}
.cta h2{color:#fff}.cta p{color:#cfe3d9;margin:0 auto 22px;max-width:560px}
.cta .btns{justify-content:center}
footer{padding:26px 0 40px;color:var(--muted);font-size:13px;text-align:center}
.printbar{margin-top:14px}
.printbar button{background:none;border:1px solid rgba(255,255,255,.4);border-radius:10px;padding:8px 14px;font-size:14px;color:#d7e8df;cursor:pointer}
@media print{header.top .printbar,.printbar,.btns{display:none}.hero{background:#fff;color:#000;padding:20px 0}.hero p{color:#333}.tag{border-color:#999;color:#333;background:none}.cta{background:#fff;color:#000;border:1px solid #999}.cta h2,.cta p{color:#000}section{padding:24px 0;break-inside:avoid}*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
</style>
</head>
<body>
<header class="top"><div class="wrap"><b>{{ $seller }}</b><span>Apresentação preparada para {{ $company->name }}</span></div></header>

<div class="hero"><div class="wrap">
    <span class="tag">{{ $product->name }}</span>
    <h1>{{ $content['headline'] }}</h1>
    <p>{{ $showcase->intro ?: $content['subtitle'] }}</p>
    <div class="btns">
        @if($hasTrial)<a class="btn btn-primary" href="/apresentacao/{{ $token }}/ir/trial" rel="nofollow">{{ $content['cta'] }}</a>@endif
        @if($hasWhatsapp)<a class="btn {{ $hasTrial ? 'btn-ghost' : 'btn-primary' }}" href="/apresentacao/{{ $token }}/ir/whatsapp" rel="nofollow">Falar no WhatsApp</a>@endif
        @if($hasDemo)<a class="btn btn-ghost" href="/apresentacao/{{ $token }}/ir/demo" rel="nofollow">Ver demonstração</a>@endif
    </div>
</div></div>

@if($videoUrl)
<div class="wrap video"><video id="demo-video" controls playsinline preload="metadata" aria-label="Vídeo de demonstração do {{ $product->name }}"><source src="{{ $videoUrl }}" type="video/mp4">Seu navegador não reproduz este vídeo.</video><p>Veja o {{ $product->name }} funcionando em cerca de 1 minuto.</p></div>
@endif

@if(count($diagnosis) >= 2 || $siteDraft)
<section style="background:#fafcfb"><div class="wrap">
    @if(count($diagnosis) >= 2)
    <h2>Raio-X da presença digital da {{ $company->name }}</h2>
    <p class="sub">O que encontramos em fontes públicas, como o Google e o Instagram. Se algo estiver desatualizado, é só nos avisar.</p>
    @else
    <h2>Um rascunho de site para a {{ $company->name }}</h2>
    @endif
    @if(count($diagnosis) >= 2)
    <ul class="raiox">
        @foreach($diagnosis as $f)
            <li class="{{ $f['kind'] }}"><span class="dot" aria-hidden="true">{{ $f['kind'] === 'good' ? '✓' : '!' }}</span><span>{{ $f['text'] }}</span></li>
        @endforeach
    </ul>
    @endif
    @if($siteDraft)
    <div class="draft"><p>Já deixamos um rascunho de site para a {{ $company->name }}, só para você ver como poderia ficar.</p><a class="btn btn-primary" href="{{ $siteDraft }}" target="_blank" rel="noopener nofollow">Ver o rascunho do site</a></div>
    @endif
</div></section>
@endif

<section><div class="wrap">
    <h2>O que você ganha</h2>
    <p class="sub">Pensado para o dia a dia de negócios como o da {{ $company->name }}.</p>
    <div class="grid">
        @foreach($content['benefits'] as $b)
            <div class="card"><h3>{{ $b[0] }}</h3><p>{{ $b[1] }}</p></div>
        @endforeach
    </div>
</div></section>

<section style="background:#fafcfb"><div class="wrap">
    <h2>Como funciona</h2>
    <p class="sub">Três passos, sem complicação.</p>
    <div class="grid">
        @foreach($content['steps'] as $i => $step)
            <div class="card"><span class="num">{{ $i + 1 }}</span><h3>{{ $step }}</h3></div>
        @endforeach
    </div>
</div></section>

@if($setup || $monthly)
<section><div class="wrap">
    <h2>Investimento</h2>
    <p class="sub">Valores de referência. Condições finais ficam na proposta.</p>
    <div class="price">
        @if($monthly)<div class="v">{{ $brl($monthly) }}<span style="font-size:.4em;font-weight:600"> /mês</span></div>@endif
        @if($setup)<small>+ implantação de {{ $brl($setup) }}</small>@endif
        @if($trial)<small>7 dias grátis para testar, sem cartão.</small>@endif
    </div>
</div></section>
@endif

<section><div class="wrap"><div class="cta">
    <h2>Vamos conversar?</h2>
    <p>Fale com a {{ $seller }} e veja como o {{ $product->name }} funciona no seu negócio.</p>
    <div class="btns">
        @if($hasTrial)<a class="btn btn-primary" href="/apresentacao/{{ $token }}/ir/trial" rel="nofollow">{{ $content['cta'] }}</a>@endif
        @if($hasWhatsapp)<a class="btn {{ $hasTrial ? 'btn-ghost' : 'btn-primary' }}" href="/apresentacao/{{ $token }}/ir/whatsapp" rel="nofollow">Falar no WhatsApp</a>@endif
    </div>
    <div class="printbar"><button type="button" id="print">Salvar esta apresentação em PDF</button></div>
</div></div></section>

<footer><div class="wrap">Apresentação preparada por {{ $seller }} para {{ $company->name }}. Esta página mede quanto tempo foi visualizada, sem usar cookies. Para não receber mais contatos, responda a mensagem que enviou o link.</div></footer>

<script nonce="{{ $nonce }}">
(function(){
  document.getElementById('print').addEventListener('click',function(){window.print()});
  var v=@json($viewId); if(!v)return;
  var seconds=0,scroll=0,vsec=0,url='/api/v1/public/showcases/{{ $token }}/ping';
  function pct(){var h=document.documentElement.scrollHeight-window.innerHeight;return h>0?Math.min(100,Math.round(window.scrollY/h*100)):100}
  window.addEventListener('scroll',function(){scroll=Math.max(scroll,pct())},{passive:true});
  function send(){var b=JSON.stringify({v:v,seconds:seconds,scroll:Math.max(scroll,pct()),video:Math.round(vsec)});
    if(navigator.sendBeacon){navigator.sendBeacon(url,new Blob([b],{type:'application/json'}))}else{fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:b,keepalive:true})}}
  var vid=document.getElementById('demo-video');
  if(vid){vid.addEventListener('timeupdate',function(){if(vid.currentTime>vsec)vsec=Math.min(vid.currentTime,3600)});vid.addEventListener('play',function(){setTimeout(send,1500)});vid.addEventListener('pause',send);vid.addEventListener('ended',send)}
  setInterval(function(){if(!document.hidden){seconds+=5}},5000);
  setInterval(function(){if(!document.hidden){send()}},15000);
  document.addEventListener('visibilitychange',function(){if(document.hidden)send()});
  window.addEventListener('pagehide',send);
  setTimeout(send,3000);
})();
</script>
</body>
</html>

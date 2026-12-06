@php
    $name = $c['name'] ?? $companyName;
    $tagline = trim((string) ($c['tagline'] ?? ''));
    $about = trim((string) ($c['about'] ?? ''));
    $services = array_values(array_filter($c['services'] ?? [], fn ($item) => !empty($item['title'])));
    $city = trim((string) ($c['city'] ?? ''));
    $place = collect([$c['address'] ?? null, $c['neighborhood'] ?? null, trim($city.(!empty($c['state']) ? ' / '.$c['state'] : ''))])->filter()->implode(' · ');
    $map = $place !== '' ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($name.' '.$place) : null;
    $wa = preg_replace('/\D+/', '', (string) ($c['whatsapp'] ?? ''));
    $waLink = preg_match('/^55\d{10,11}$/', $wa) ? 'https://wa.me/'.$wa.'?text='.rawurlencode('Olá! Vi o site da '.$name.' e gostaria de agendar um horário.') : null;
    $tel = preg_replace('/\D+/', '', (string) ($c['phone'] ?? ''));
    $telLink = strlen($tel) >= 10 ? 'tel:+55'.ltrim($tel, '0') : null;
    $senderWa = preg_replace('/\D+/', '', (string) $senderWhatsapp);
    $senderLink = preg_match('/^55\d{10,11}$/', $senderWa) ? 'https://wa.me/'.$senderWa : null;
    $rating = isset($c['rating']) && is_numeric($c['rating']) ? (float) $c['rating'] : null;
    $reviews = !empty($c['review_count']) ? (int) $c['review_count'] : null;
    $cta = trim((string) ($c['cta_label'] ?? '')) ?: 'Falar pelo WhatsApp';
    $primary = $waLink ?: $telLink ?: ($map ?: '#contato');
    $primaryLabel = $waLink ? 'Agendar pelo WhatsApp' : ($telLink ? 'Ligar agora' : ($map ? 'Ver como chegar' : 'Falar com a equipe'));
    $initial = mb_strtoupper(mb_substr($name, 0, 1));
    $photos = [
        ['corte', 'Barbeiro finalizando um corte na lateral da cabeça (imagem ilustrativa)'],
        ['barba', 'Barbeiro aparando a barba com tesoura (imagem ilustrativa)'],
        ['atendimento', 'Barbeiro ajustando o acabamento com a máquina (imagem ilustrativa)'],
        ['acabamento', 'Acabamento da barba com pente e tesoura (imagem ilustrativa)'],
    ];
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="theme-color" content="{{ $palette['bg'] }}">
<title>{{ $name }}@if($city) | {{ $city }}@endif</title>
<meta name="description" content="{{ $tagline ?: 'Conheça '.$name.' e entre em contato.' }}">
<link rel="preload" href="/site-assets/fonts/inter-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/site-assets/barbearia/hero.webp" as="image" fetchpriority="high">
<style>
@font-face{font-family:Inter;src:url(/site-assets/fonts/inter-latin-wght-normal.woff2) format("woff2");font-weight:100 900;font-display:swap}
@font-face{font-family:Fraunces;src:url(/site-assets/fonts/fraunces-latin-wght-normal.woff2) format("woff2");font-weight:100 900;font-style:normal;font-display:swap}
@font-face{font-family:Fraunces;src:url(/site-assets/fonts/fraunces-latin-wght-italic.woff2) format("woff2");font-weight:100 900;font-style:italic;font-display:swap}
:root{--bg:{{ $palette['bg'] }};--ink:{{ $palette['ink'] }};--gold:{{ $palette['accent'] }};--gold-ink:{{ $palette['accent_ink'] }};--soft:{{ $palette['soft'] }};--line:#2c2a26;--muted:#aaa59a;--serif:Fraunces,Georgia,'Times New Roman',serif;--sans:Inter,system-ui,-apple-system,'Segoe UI',Roboto,Arial,sans-serif}
*{box-sizing:border-box}
html{scroll-behavior:smooth;-webkit-text-size-adjust:100%}
body{margin:0;background:var(--bg);color:var(--ink);font:400 16px/1.7 var(--sans);-webkit-font-smoothing:antialiased;overflow-x:hidden}
img{display:block;max-width:100%;height:auto}
a{color:inherit}
h1,h2,h3,p{margin:0}
h1,h2,h3{text-wrap:balance}
:focus-visible{outline:3px solid var(--gold);outline-offset:4px;border-radius:4px}
section[id],main[id]{scroll-margin-top:84px}
.wrap{width:min(100% - 48px,1200px);margin-inline:auto}
.ribbon{background:#1a1814;color:#efe8d8;border-bottom:1px solid #4a3d27;font-size:12.5px;line-height:1.5;padding:9px 0}
.ribbon .wrap{display:flex;gap:6px 18px;justify-content:space-between;align-items:center;flex-wrap:wrap}
.ribbon a{color:#f6d69c;font-weight:600}
.nav{position:sticky;top:0;z-index:20;background:rgba(15,15,16,.86);backdrop-filter:saturate(1.4) blur(14px);-webkit-backdrop-filter:saturate(1.4) blur(14px);border-bottom:1px solid var(--line)}
.nav .wrap{display:flex;align-items:center;justify-content:space-between;gap:20px;min-height:68px}
.brand{display:flex;align-items:center;gap:12px;text-decoration:none;min-width:0}
.mark{flex:none;display:grid;place-items:center;width:38px;height:38px;border-radius:10px;background:var(--gold);color:var(--gold-ink);font:700 19px/1 var(--serif)}
.brand b{font:600 19px/1.15 var(--serif);letter-spacing:-.01em;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.links{display:flex;gap:28px;font-size:14px;font-weight:500}
.links a{text-decoration:none;color:#cfc9bb;padding:8px 0;position:relative}
.links a:hover{color:var(--gold)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:10px;min-height:48px;padding:0 24px;border-radius:999px;font:600 15px/1 var(--sans);text-decoration:none;border:1px solid transparent;transition:transform .2s,background .2s,border-color .2s}
.btn-gold{background:var(--gold);color:var(--gold-ink)}
.btn-gold:hover{transform:translateY(-2px);background:#e2b765}
.btn-line{border-color:#5c5444;color:var(--ink);background:rgba(15,15,16,.35)}
.btn-line:hover{border-color:var(--gold);color:var(--gold)}
.nav .btn{min-height:42px;padding:0 20px;font-size:14px}
.hero{position:relative;isolation:isolate;min-height:min(780px,calc(100svh - 110px));display:flex;align-items:center;overflow:hidden;border-bottom:1px solid var(--line)}
.hero>img{position:absolute;inset:0;z-index:-2;width:100%;height:100%;object-fit:cover;object-position:62% 50%}
.hero:before{content:"";position:absolute;inset:0;z-index:-1;background:linear-gradient(90deg,#0f0f10 0%,rgba(15,15,16,.92) 34%,rgba(15,15,16,.35) 70%,rgba(15,15,16,.2) 100%),linear-gradient(0deg,#0f0f10 0%,transparent 28%)}
.hero .wrap{padding-block:88px 96px}
.eyebrow{display:inline-flex;align-items:center;gap:12px;color:var(--gold);font:600 12.5px/1.4 var(--sans);letter-spacing:.18em;text-transform:uppercase}
.eyebrow:before{content:"";width:34px;height:1px;background:var(--gold)}
.hero h1{margin-top:22px;max-width:760px;font:500 clamp(44px,7vw,92px)/1.02 var(--serif);letter-spacing:-.03em}
.hero h1 em{font-style:italic;font-weight:400;color:var(--gold)}
.lead{margin-top:26px;max-width:540px;font-size:clamp(17px,1.6vw,19px);line-height:1.75;color:#d6d0c2}
.actions{display:flex;flex-wrap:wrap;gap:14px;margin-top:38px}
.facts{display:flex;flex-wrap:wrap;gap:10px 28px;margin:44px 0 0;padding:0;list-style:none;font-size:14px;color:#c9c3b4}
.facts li{display:flex;align-items:center;gap:9px}
.facts svg{width:17px;height:17px;flex:none;stroke:var(--gold)}
.strip{overflow:hidden;background:var(--gold);color:var(--gold-ink);border-bottom:1px solid #00000033}
.strip div{display:flex;width:max-content;animation:slide 38s linear infinite}
.strip span{display:flex;align-items:center;gap:30px;padding:15px 15px;font:600 14px/1 var(--sans);letter-spacing:.16em;text-transform:uppercase;white-space:nowrap}
.strip span:after{content:"";width:6px;height:6px;border-radius:50%;background:currentColor;opacity:.55}
@keyframes slide{to{transform:translateX(-50%)}}
section.block{padding:clamp(72px,10vw,128px) 0;border-bottom:1px solid var(--line)}
.kicker{color:var(--gold);font:600 12.5px/1 var(--sans);letter-spacing:.18em;text-transform:uppercase}
h2{margin-top:16px;font:500 clamp(34px,4.6vw,58px)/1.08 var(--serif);letter-spacing:-.025em}
h2 em{font-style:italic;font-weight:400;color:var(--gold)}
.sec-lead{margin-top:18px;max-width:560px;color:var(--muted);font-size:17px}
.services{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,6fr);gap:clamp(36px,6vw,96px);align-items:start}
.services figure{position:sticky;top:104px;margin:0}
.services figure img{width:100%;aspect-ratio:4/5;object-fit:cover;object-position:50% 45%;border-radius:20px;border:1px solid var(--line)}
figcaption{margin-top:12px;color:#7d786d;font-size:12.5px}
.list{margin:42px 0 0;padding:0;list-style:none;counter-reset:s;border-top:1px solid var(--line)}
.list li{counter-increment:s;display:grid;grid-template-columns:64px minmax(0,1fr);gap:6px 12px;padding:28px 0;border-bottom:1px solid var(--line);transition:background .25s,padding .25s}
.list li:before{content:counter(s,decimal-leading-zero);grid-row:span 2;font:italic 400 26px/1.2 var(--serif);color:var(--gold)}
.list li:hover{background:linear-gradient(90deg,rgba(212,162,76,.09),transparent);padding-left:14px}
.list h3{font:500 clamp(23px,2.4vw,30px)/1.2 var(--serif);letter-spacing:-.01em;overflow-wrap:anywhere}
.list p{color:var(--muted);font-size:15.5px}
.mosaic{display:grid;grid-template-columns:repeat(12,1fr);grid-auto-rows:clamp(150px,18vw,250px);gap:14px;margin-top:56px}
.mosaic img{width:100%;height:100%;object-fit:cover;border-radius:16px;border:1px solid var(--line)}
.mosaic .a{grid-column:span 7;grid-row:span 2}
.mosaic .b{grid-column:span 5}
.mosaic .c{grid-column:span 5}
.mosaic .d{grid-column:span 12;grid-row:span 1}
.note{margin-top:16px;color:#7d786d;font-size:12.5px}
.steps{display:grid;grid-template-columns:repeat(3,1fr);gap:20px;margin:56px 0 0;padding:0;list-style:none;counter-reset:p}
.steps li{counter-increment:p;position:relative;padding:34px 30px 32px;border:1px solid var(--line);border-radius:20px;background:linear-gradient(160deg,#18171a,#121214)}
.steps li:before{content:counter(p);display:grid;place-items:center;width:44px;height:44px;margin-bottom:26px;border-radius:50%;background:var(--gold);color:var(--gold-ink);font:600 20px/1 var(--serif)}
.steps h3{font:500 23px/1.25 var(--serif)}
.steps p{margin-top:10px;color:var(--muted);font-size:15.5px}
.about{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,6fr);gap:clamp(36px,6vw,96px);align-items:center}
.about img{width:100%;aspect-ratio:4/5;object-fit:cover;border-radius:20px;border:1px solid var(--line)}
.about p.body{margin-top:24px;color:#d6d0c2;font-size:18px;line-height:1.8;max-width:560px}
.rate{display:inline-flex;align-items:center;gap:16px;margin-top:34px;padding:18px 26px;border:1px solid #4a3d27;border-radius:16px;background:var(--soft)}
.rate strong{font:500 44px/1 var(--serif);color:var(--gold)}
.rate span{font-size:14px;color:var(--muted);line-height:1.5}
.contact{padding:clamp(64px,9vw,112px) 0}
.card{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);gap:clamp(30px,5vw,72px);padding:clamp(30px,5vw,64px);border:1px solid #4a3d27;border-radius:28px;background:radial-gradient(120% 140% at 0% 0%,#2a2214 0%,#17150f 55%,#121214 100%)}
.card h2{font-size:clamp(32px,4.2vw,52px)}
.info{display:grid;gap:22px;align-content:center;margin:0;padding:0;list-style:none}
.info li{display:grid;grid-template-columns:44px minmax(0,1fr);gap:16px;align-items:start}
.info .ic{display:grid;place-items:center;width:44px;height:44px;border-radius:12px;background:#ffffff0d;border:1px solid var(--line)}
.info svg{width:19px;height:19px;stroke:var(--gold)}
.info small{display:block;color:#7d786d;font:600 11.5px/1.4 var(--sans);letter-spacing:.14em;text-transform:uppercase}
.info a,.info span{font-size:16.5px;overflow-wrap:anywhere}
.info a{text-decoration:none;border-bottom:1px solid #ffffff2a}
.info a:hover{color:var(--gold);border-color:var(--gold)}
footer{border-top:1px solid var(--line);padding:30px 0 96px;color:#8c877b;font-size:13px}
footer .wrap{display:flex;flex-wrap:wrap;gap:10px 28px;justify-content:space-between}
footer a{color:#cfc9bb}
.float{position:fixed;right:20px;bottom:20px;z-index:30;display:flex;align-items:center;gap:10px;min-height:54px;padding:0 22px 0 18px;border-radius:999px;background:#25d366;color:#04230f;font:700 15px/1 var(--sans);text-decoration:none;box-shadow:0 12px 32px #0009,0 0 0 1px #00000040}
.float svg{width:22px;height:22px;fill:currentColor}
@media(max-width:900px){
 .links{display:none}
 .services,.about,.card{grid-template-columns:1fr}
 .services figure{position:static}
 .services figure img,.about img{aspect-ratio:16/11}
 .steps{grid-template-columns:1fr}
 .hero:before{background:linear-gradient(0deg,#0f0f10 0%,rgba(15,15,16,.9) 38%,rgba(15,15,16,.55) 100%)}
 .hero>img{object-position:70% 50%}
 .hero .wrap{padding-block:64px 72px}
}
@media(max-width:560px){
 .wrap{width:min(100% - 36px,1200px)}
 .brand b{font-size:17px}
 .nav .btn{padding:0 16px}
 .actions .btn{width:100%}
 .mosaic{grid-template-columns:1fr 1fr;grid-auto-rows:150px}
 .mosaic .a{grid-column:span 2;grid-row:span 2}
 .mosaic .b,.mosaic .c{grid-column:span 1}
 .mosaic .d{grid-column:span 2}
 .list li{grid-template-columns:48px minmax(0,1fr)}
 .float span{display:none}
 .float{padding:0 16px;width:54px;justify-content:center}
}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}.strip div{animation:none}*{transition:none!important}}
</style>
</head>
<body>
<div class="ribbon"><div class="wrap"><span>@if($preview)Pré-visualização interna da proposta para {{ $name }}.@else Proposta de site criada @if($site->sender_name)por {{ $site->sender_name }} @endif para {{ $name }}.@endif Não é o site oficial da empresa.</span>@if($senderLink)<a href="{{ $senderLink }}">Falar com quem criou a proposta</a>@endif</div></div>

<header class="nav"><div class="wrap">
<a class="brand" href="#inicio" aria-label="{{ $name }}"><span class="mark" aria-hidden="true">{{ $initial }}</span><b>{{ $name }}</b></a>
<nav class="links" aria-label="Principal"><a href="#servicos">Serviços</a><a href="#agendar">Como agendar</a><a href="#sobre">Sobre</a><a href="#contato">Contato</a></nav>
<a class="btn btn-gold" href="{{ $primary }}">{{ $waLink ? 'Agendar' : ($telLink ? 'Ligar' : 'Contato') }}</a>
</div></header>

<main id="inicio">
<section class="hero">
<img src="/site-assets/barbearia/hero.webp" alt="" width="1600" height="900" fetchpriority="high" decoding="async">
<div class="wrap">
<span class="eyebrow">Barbearia {{ $city ? '· '.$city : '' }}</span>
<h1>{{ $name }}</h1>
@if($tagline)<p class="lead">{{ $tagline }}. Corte, barba e acabamento com atenção a cada detalhe.</p>@endif
<div class="actions">
<a class="btn btn-gold" href="{{ $primary }}">{{ $primaryLabel }}</a>
<a class="btn btn-line" href="#servicos">Ver serviços</a>
</div>
<ul class="facts">
@if($place)<li><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>{{ $place }}</li>@endif
@if(!empty($c['phone']))<li><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>{{ $c['phone'] }}</li>@endif
@if($rating)<li><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.9L12 17l-5.2 2.7 1-5.9L3.5 9.7l5.9-.8z"/></svg>{{ number_format($rating, 1, ',', '') }} no Google {{ $reviews ? '('.$reviews.' avaliações)' : '' }}</li>@endif
</ul>
</div>
</section>

<div class="strip" aria-hidden="true"><div>
@for($i = 0; $i < 4; $i++)
@foreach($services as $s)<span>{{ $s['title'] }}</span>@endforeach
@endfor
</div></div>

<section class="block" id="servicos"><div class="wrap">
<div class="services">
<figure><img src="/site-assets/barbearia/corte.webp" alt="{{ $photos[0][1] }}" width="1200" height="800" loading="lazy" decoding="async"><figcaption>Imagem ilustrativa.</figcaption></figure>
<div>
<span class="kicker">Serviços</span>
<h2>O que você encontra <em>aqui</em></h2>
<p class="sec-lead">Confirme valores, duração e disponibilidade direto com a equipe.</p>
<ol class="list">
@foreach($services as $s)
<li><h3>{{ $s['title'] }}</h3>@if(!empty($s['description']))<p>{{ $s['description'] }}</p>@endif</li>
@endforeach
</ol>
</div>
</div>
<div class="mosaic">
<img class="a" src="/site-assets/barbearia/barba.webp" alt="{{ $photos[1][1] }}" width="1200" height="800" loading="lazy" decoding="async">
<img class="b" src="/site-assets/barbearia/atendimento.webp" alt="{{ $photos[2][1] }}" width="1200" height="801" loading="lazy" decoding="async">
<img class="c" src="/site-assets/barbearia/acabamento.webp" alt="{{ $photos[3][1] }}" width="1200" height="800" loading="lazy" decoding="async">
</div>
<p class="note">Imagens ilustrativas, sem relação com a equipe ou o espaço de {{ $name }}.</p>
</div></section>

<section class="block" id="agendar"><div class="wrap">
<span class="kicker">Como agendar</span>
<h2>Do primeiro contato <em>à cadeira</em></h2>
<ol class="steps">
<li><h3>Fale com a gente</h3><p>{{ $waLink ? 'Chame pelo WhatsApp' : 'Entre em contato' }} e diga o que você precisa.</p></li>
<li><h3>Combine o horário</h3><p>A equipe confirma a disponibilidade e o serviço escolhido.</p></li>
<li><h3>É só chegar</h3><p>Vá no horário combinado e saia com o visual em dia.</p></li>
</ol>
</div></section>

<section class="block" id="sobre"><div class="wrap about">
<img src="/site-assets/barbearia/toalha.webp" alt="Cliente recebendo cuidado com a barba (imagem ilustrativa)" width="900" height="1350" loading="lazy" decoding="async">
<div>
<span class="kicker">Sobre</span>
<h2>Cuidado em cada <em>detalhe</em></h2>
@if($about)<p class="body">{{ $about }}</p>@endif
@if($rating)<div class="rate"><strong>{{ number_format($rating, 1, ',', '') }}</strong><span>nota no Google {!! $reviews ? '<br>'.e($reviews).' avaliações' : '' !!}</span></div>@endif
</div>
</div></section>

<section class="contact" id="contato"><div class="wrap"><div class="card">
<div>
<span class="kicker">Contato</span>
<h2>Vamos marcar o seu <em>horário</em>?</h2>
<div class="actions">
<a class="btn btn-gold" href="{{ $primary }}">{{ $primaryLabel }}</a>
@if($map)<a class="btn btn-line" href="{{ $map }}" rel="noopener">Ver no mapa</a>@endif
</div>
</div>
<ul class="info">
@if($place)<li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></span><div><small>Endereço</small><span>{{ $place }}</span></div></li>@endif
@if(!empty($c['phone']))<li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg></span><div><small>Telefone</small>@if($telLink)<a href="{{ $telLink }}">{{ $c['phone'] }}</a>@else<span>{{ $c['phone'] }}</span>@endif</div></li>@endif
@if(!empty($c['email']))<li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg></span><div><small>E-mail</small><a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a></div></li>@endif
@if(!$place && empty($c['phone']) && empty($c['email']))<li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.7 7L4 20l1.1-4.9A8 8 0 1 1 21 12z"/></svg></span><div><small>Contato</small><span>Fale com a equipe para agendar.</span></div></li>@endif
</ul>
</div></div></section>
</main>

<footer><div class="wrap"><span>Proposta de site para {{ $name }}. Não é o site oficial da empresa.</span><a href="{{ $optOutUrl }}">Não quero receber contato</a></div></footer>
@if($waLink)<a class="float" href="{{ $waLink }}" aria-label="Abrir WhatsApp"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm5.2 14.2c-.2.6-1.300 1.200-1.800 1.200-.5.100-1 .2-3.300-.7-2.800-1.100-4.600-4-4.700-4.200-.1-.2-1.100-1.500-1.100-2.800s.7-2 1-2.300c.2-.3.500-.3.700-.3h.5c.2 0 .4 0 .6.500l.9 2.100c.1.200.1.400 0 .5l-.4.600-.4.500c-.1.100-.3.300-.1.600.2.300.8 1.300 1.700 2.100 1.200 1 2.100 1.300 2.400 1.500.3.100.5.100.6-.1l.9-1.100c.2-.3.400-.2.600-.1l1.900.9c.3.100.5.200.6.300.1.300.1.800-.1 1.300z"/></svg><span>WhatsApp</span></a>@endif
</body>
</html>

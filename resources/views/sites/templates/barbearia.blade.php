@php
    $name = $c['name'] ?? $companyName;
    $tagline = trim((string) ($c['tagline'] ?? ''));
    $about = trim((string) ($c['about'] ?? ''));
    $services = array_values(array_filter($c['services'] ?? [], fn ($item) => !empty($item['title'])));
    $city = trim((string) ($c['city'] ?? ''));
    $address = trim((string) ($c['address'] ?? ''));
    $place = collect([$address, $c['neighborhood'] ?? null, trim($city.(!empty($c['state']) ? ' / '.$c['state'] : ''))])->filter()->implode(' · ');
    $map = $address !== '' ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($place) : null;
    $mapEmbed = $address !== '' ? 'https://www.google.com/maps?q='.rawurlencode($place).'&output=embed' : null;
    $wa = preg_replace('/\D+/', '', (string) ($c['whatsapp'] ?? ''));
    $waLink = preg_match('/^55\d{10,11}$/', $wa) ? 'https://wa.me/'.$wa.'?text='.rawurlencode('Olá! Vi o site da '.$name.' e gostaria de agendar um horário.') : null;
    $tel = preg_replace('/\D+/', '', (string) ($c['phone'] ?? ''));
    $national = str_starts_with($tel, '55') && in_array(strlen($tel), [12,13], true) ? substr($tel, 2) : $tel;
    $telLink = in_array(strlen($national), [10,11], true) ? 'tel:+55'.$national : null;
    $phoneDisplay = preg_match('/^\d{10,11}$/', (string) ($c['phone'] ?? '')) ? '('.substr($tel,0,2).') '.substr($tel,2,-4).'-'.substr($tel,-4) : ($c['phone'] ?? '');
    $contact = $place || !empty($c['phone']) || !empty($c['email']) || $waLink;
    $senderWa = preg_replace('/\D+/', '', (string) $senderWhatsapp);
    $senderLink = preg_match('/^55\d{10,11}$/', $senderWa) ? 'https://wa.me/'.$senderWa : null;
    $rating = isset($c['rating']) && is_numeric($c['rating']) ? (float) $c['rating'] : null;
    $reviews = !empty($c['review_count']) ? (int) $c['review_count'] : null;
    $cta = trim((string) ($c['cta_label'] ?? '')) ?: 'Falar pelo WhatsApp';
    $primary = $waLink ?: $telLink ?: $map;
    $primaryLabel = $waLink ? 'Agendar pelo WhatsApp' : ($telLink ? 'Ligar agora' : ($map ? 'Ver como chegar' : 'Falar com a equipe'));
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

/* Acabamento da fase 5 */
.mark svg{width:23px;height:23px}.hero{width:min(100% - 36px,1680px);margin:14px auto 0;min-height:clamp(500px,43vw,700px);border:1px solid #514737;border-radius:20px}.hero>img{object-position:64% 50%}.hero:before{background:linear-gradient(90deg,#0f0f10f5,#0f0f10c5 43%,#0f0f1040 80%)}.hero-note{position:absolute;right:20px;bottom:14px;max-width:320px;margin:0;padding:6px 9px;background:#0f0f10be;color:#eee5d7;font-size:11px;line-height:1.35;text-align:right;border-radius:4px}.strip{padding:16px 0;background:#1a1814}.strip .wrap{display:flex;justify-content:center;flex-wrap:wrap;gap:9px}.strip span{border:1px solid #614b2a;border-radius:100px;padding:8px 14px;color:var(--gold);font:600 12px/1.2 var(--sans);white-space:normal}.strip span:after{display:none}figcaption,.note,.info small{color:#b2ab9d}.about img{aspect-ratio:4/3;object-position:58% 50%}.steps li{transition:transform .2s,border-color .2s}.steps li:hover{transform:translateY(-3px);border-color:var(--gold)}.btn:focus-visible,.list li:focus-within{outline:3px solid var(--gold);outline-offset:3px}
.brand b{overflow:visible;text-overflow:clip;white-space:normal;overflow-wrap:anywhere}.hero>img{z-index:-3}.hero>video{position:absolute;inset:0;z-index:-2;width:100%;height:100%;object-fit:cover;object-position:center;pointer-events:none}.hero:before{background:linear-gradient(90deg,#0f0f10f7,#0f0f10cf 43%,#0f0f1055 80%)}.hero h1{font-size:clamp(54px,7.8vw,112px)}.hero h1 em{color:#efbe72}.hero-rule{display:block;width:min(460px,75vw);margin-top:24px;padding-top:9px;border-top:1px solid #ffffff88;color:#e5d1b4;font-size:11px;letter-spacing:.2em;text-transform:uppercase}.facts{border-top:1px solid #ffffff66;padding-top:18px}
.bar-marquee{overflow:hidden;background:#241d14;color:#ecc48c;mask-image:linear-gradient(90deg,transparent,#000 5%,#000 95%,transparent)}.bar-track{display:flex;width:max-content;animation:bar-scroll 52s linear infinite}.bar-marquee:hover .bar-track,.bar-marquee:focus-within .bar-track{animation-play-state:paused}.bar-track span{padding:19px 20px;white-space:nowrap;font:italic 33px/1.2 var(--serif)}.bar-track span:after{content:' ✦';font:normal 16px var(--sans)}@keyframes bar-scroll{to{transform:translateX(-50%)}}
main{counter-reset:bar-section}main section.block,main section.contact{counter-increment:bar-section}main .kicker:before{content:counter(bar-section,upper-roman) ' ——— ';color:var(--gold)}.steps li:before{content:counter(p,upper-roman);border-radius:0;width:auto;height:auto;display:block;background:none;color:var(--gold);font:italic 42px/1 var(--serif)}.list li:before{content:counter(s,upper-roman)}
.bar-break{position:relative;height:clamp(290px,35vw,500px);overflow:hidden}.bar-break img{height:100%;width:100%;object-fit:cover;object-position:center 45%}.bar-break figcaption{position:absolute;bottom:17px;right:20px;padding:6px 10px;background:#17120ddd;color:#f4ede0;font-size:11px}.lookbook{padding:clamp(70px,9vw,120px) 0;background:#e9e1d4;color:#281d12}.lookbook .kicker{color:#765320}.lookbook .kicker:before{color:#765320}.lookbook h2{color:#281d12}.lookbook h2 em{color:#765320}.lookbook p{max-width:640px;margin-top:16px;color:#574737}.lookbook-track{display:flex;gap:18px;overflow-x:auto;scroll-snap-type:x mandatory;margin-top:38px;padding-bottom:20px}.lookbook figure{flex:0 0 min(35vw,420px);margin:0;scroll-snap-align:start}.lookbook img{width:100%;height:470px;object-fit:cover;border-radius:4px}.lookbook figcaption{color:#574737;font-size:12px}.bar-faq{background:#e9e1d4;color:#281d12}.bar-faq .kicker,.bar-faq .kicker:before{color:#765320}.bar-faq details{border-top:1px solid #b9a792;padding:18px 0}.bar-faq summary{font:500 23px/1.3 var(--serif);cursor:pointer}.bar-faq details p{margin-top:12px;color:#574737}.bar-faq-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 32px;margin-top:35px}.bar-map iframe{width:100%;height:410px;border:0;border-radius:6px;filter:grayscale(.4)}.bar-map-grid{display:grid;grid-template-columns:.8fr 1.2fr;gap:40px;align-items:center}.bar-map p{margin:20px 0;color:#d6d0c2}.bar-final{text-align:center;padding:90px 20px;background:#211a12}.bar-final h2{max-width:850px;margin:0 auto 18px}.bar-final p{max-width:620px;margin:0 auto 28px;color:#d6d0c2}
@media(max-width:900px){.hero{width:min(100% - 20px,1680px);min-height:540px}.hero:before{background:linear-gradient(0deg,#0f0f10f5,#0f0f10c0 70%,#0f0f1040)}.hero>img{object-position:center}.hero-note{left:14px;right:auto;text-align:left}}
@media(max-width:600px){.brand-long b{font-size:12px;line-height:1.2}.nav .brand-long~.btn{display:none}.hero-note{bottom:75px}}
@media(max-width:767px){.hero>video{display:none}.lookbook figure{flex-basis:74vw}.lookbook img{height:370px}.bar-faq-grid,.bar-map-grid{grid-template-columns:1fr}}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}*{transition:none!important}.hero>video{display:none}.bar-track{animation:none}.bar-track span:nth-child(2){display:none}.bar-marquee{mask-image:none}}
</style>
</head>
<body>
<div class="ribbon"><div class="wrap"><span>@if($preview)Pré-visualização interna da proposta para {{ $name }}.@else Proposta de site criada @if($site->sender_name)por {{ $site->sender_name }} @endif para {{ $name }}.@endif Não é o site oficial da empresa.</span>@if($senderLink)<a href="{{ $senderLink }}">Falar com quem criou a proposta</a>@endif</div></div>

<header class="nav"><div class="wrap">
<a class="brand {{ mb_strlen($name) > 45 ? 'brand-long' : '' }}" href="#inicio" aria-label="{{ $name }}"><span class="mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4l14 16M19 4 5 20M5 8a2 2 0 1 0 0-4 2 2 0 0 0 0 4Zm0 12a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z"/></svg></span><b>{{ $name }}</b></a>
<nav class="links" aria-label="Principal">@if(count($services))<a href="#servicos">Serviços</a>@endif @if($contact)<a href="#agendar">Como agendar</a>@endif @if($about)<a href="#sobre">Sobre</a>@endif @if($contact)<a href="#contato">Contato</a>@endif</nav>
@if($primary)<a class="btn btn-gold" href="{{ $primary }}">{{ $waLink ? 'Agendar' : ($telLink ? 'Ligar' : 'Ver mapa') }}</a>@endif
</div></header>

<main id="inicio">
<section class="hero">
<img src="/site-assets/barbearia/hero.webp" alt="Interior de barbearia (imagem ilustrativa)" width="1600" height="900" fetchpriority="high" decoding="async">
<video autoplay muted loop playsinline preload="metadata" poster="/site-assets/barbearia/poster.webp" aria-hidden="true" tabindex="-1"><source src="/site-assets/barbearia/ambiente.mp4" type="video/mp4" media="(min-width: 768px) and (prefers-reduced-motion: no-preference)"></video>
<div class="wrap">
<span class="eyebrow">Barbearia · {{ $name }} {{ $city ? '· '.$city : '' }}</span>
<span class="hero-rule">Edição {{ date('Y') }} · serviços e contato</span>
<h1>Conheça a <em>{{ $name }}</em></h1>
@if($tagline)<p class="lead">{{ $tagline }}</p>@endif
<div class="actions">
@if($primary)<a class="btn btn-gold" href="{{ $primary }}">{{ $primaryLabel }}</a>@endif
@if(count($services))<a class="btn btn-line" href="#servicos">Ver serviços</a>@endif
</div>
<ul class="facts">
@if($place)<li><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>{{ $place }}</li>@endif
@if(!empty($c['phone']))<li><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>{{ $phoneDisplay }}</li>@endif
@if($rating)<li><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.9L12 17l-5.2 2.7 1-5.9L3.5 9.7l5.9-.8z"/></svg>{{ number_format($rating, 1, ',', '') }} no Google {{ $reviews ? '('.$reviews.' avaliações)' : '' }}</li>@endif
</ul>
</div>
<p class="hero-note">Imagem ilustrativa, sem relação com a equipe ou o espaço de {{ $name }}.</p>
</section>

@if(count($services))<div class="bar-marquee" aria-label="Serviços apresentados"><div class="bar-track"><span>@foreach(array_slice($services,0,6) as $s){{ $s['title'] }} @if(!$loop->last) · @endif @endforeach</span><span aria-hidden="true">@foreach(array_slice($services,0,6) as $s){{ $s['title'] }} @if(!$loop->last) · @endif @endforeach</span></div></div>@endif

@if(count($services))<section class="block" id="servicos"><div class="wrap">
<div class="services">
<figure><img src="/site-assets/barbearia/corte.webp" alt="{{ $photos[0][1] }}" width="1200" height="800" loading="lazy" decoding="async"><figcaption>Imagem ilustrativa, sem relação com a equipe ou o espaço de {{ $name }}.</figcaption></figure>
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
</div></section>@endif

<figure class="bar-break" style="margin:0"><img src="/site-assets/barbearia/hero.webp" alt="Interior de barbearia (imagem ilustrativa)" width="1600" height="900" loading="lazy"><figcaption>Imagem ilustrativa, sem relação com a equipe ou o espaço de {{ $name }}.</figcaption></figure>
@if($contact)<section class="block" id="agendar"><div class="wrap">
<span class="kicker">Como agendar</span>
<h2>Do primeiro contato <em>à cadeira</em></h2>
<ol class="steps">
<li><h3>Entre em contato</h3><p>Use o canal informado e diga o que procura.</p></li>
<li><h3>Consulte opções</h3><p>Pergunte sobre serviços, disponibilidade e condições.</p></li>
<li><h3>Confirme os detalhes</h3><p>Combine diretamente com a empresa os próximos passos.</p></li>
</ol>
</div></section>@endif

@if($about)<section class="block" id="sobre"><div class="wrap about">
<figure style="margin:0"><img src="/site-assets/barbearia/toalha.webp" alt="Barbeiro aplicando uma toalha no rosto de um cliente (imagem ilustrativa)" width="900" height="600" loading="lazy" decoding="async"><figcaption>Imagem ilustrativa, sem relação com a equipe ou o espaço de {{ $name }}.</figcaption></figure>
<div>
<span class="kicker">Sobre</span>
<h2>Cuidado em cada <em>detalhe</em></h2>
@if($about)<p class="body">{{ $about }}</p>@endif
@if($rating)<div class="rate"><strong>{{ number_format($rating, 1, ',', '') }}</strong><span>nota no Google <?php if($reviews): ?><br>{{ $reviews }} avaliações<?php endif; ?></span></div><?php endif; ?>
</div>
</div></section>
<?php endif; ?>

<section class="lookbook" id="inspiracao"><div class="wrap"><span class="kicker">Inspiração visual</span><h2>Referências do universo da <em>barbearia</em></h2><p>As fotos são ilustrativas e não representam a equipe ou o espaço de {{ $name }}.</p><div class="lookbook-track">@foreach($photos as $photo)<figure><img src="/site-assets/barbearia/{{ $photo[0] }}.webp" loading="lazy" alt="{{ $photo[1] }}" width="1200" height="800"><figcaption>{{ str_pad((string) $loop->iteration,2,'0',STR_PAD_LEFT) }} / 04 · Imagem ilustrativa, sem relação com a equipe ou o espaço de {{ $name }}.</figcaption></figure>@endforeach</div></div></section>

@if($contact)<section class="block bar-faq" id="duvidas"><div class="wrap"><span class="kicker">Antes de marcar</span><h2>Perguntas que podem ajudar</h2><div class="bar-faq-grid"><details><summary>Como consultar um horário?</summary><p>Use os canais informados e confirme a disponibilidade diretamente com a empresa.</p></details><details><summary>Como saber os valores?</summary><p>Informe o serviço desejado e pergunte à empresa sobre valores e condições atuais.</p></details><details><summary>As fotos são do local?</summary><p>Não. São imagens ilustrativas do ramo, sem relação com a equipe ou o espaço.</p></details><details><summary>Como confirmar o endereço?</summary><p>Confira o endereço informado e valide os detalhes com a empresa antes de sair.</p></details></div></div></section>@endif

@if($contact)<section class="contact" id="contato"><div class="wrap"><div class="card">
<div>
<span class="kicker">Contato</span>
<h2>Vamos marcar o seu <em>horário</em>?</h2>
<div class="actions">
@if($primary)<a class="btn btn-gold" href="{{ $primary }}">{{ $primaryLabel }}</a>@endif
@if($map)<a class="btn btn-line" href="{{ $map }}" rel="noopener">Ver no mapa</a>@endif
</div>
</div>
<ul class="info">
@if($place)<li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></span><div><small>Endereço</small><span>{{ $place }}</span></div></li>@endif
@if(!empty($c['phone']))<li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg></span><div><small>Telefone</small>@if($telLink)<a href="{{ $telLink }}">{{ $phoneDisplay }}</a>@else<span>{{ $phoneDisplay }}</span>@endif</div></li>@endif
@if(!empty($c['email']))<li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg></span><div><small>E-mail</small><a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a></div></li>@endif
@if(!$place && empty($c['phone']) && empty($c['email']))<li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.7 7L4 20l1.1-4.9A8 8 0 1 1 21 12z"/></svg></span><div><small>Contato</small><span>Fale com a equipe para agendar.</span></div></li>@endif
</ul>
</div></div></section>@endif
@if($mapEmbed)<section class="block bar-map" id="como-chegar"><div class="wrap bar-map-grid"><div><span class="kicker">Como chegar</span><h2>Veja o endereço <em>informado</em></h2><p>{{ $place }}</p><a class="btn btn-line" href="{{ $map }}" target="_blank" rel="noopener noreferrer">Abrir rota no Google Maps</a></div><iframe loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Mapa do endereço informado para {{ $name }}" src="{{ $mapEmbed }}"></iframe></div></section>@endif
@if($primary)<section class="bar-final"><span class="kicker">Próximo passo</span><h2>Seu próximo corte começa com <em>uma conversa</em></h2><p>Consulte serviços, horários e condições diretamente com {{ $name }}.</p><a class="btn btn-gold" href="{{ $primary }}">{{ $primaryLabel }}</a></section>@endif
</main>

<footer><div class="wrap"><span><strong>{{ $name }}</strong>@if($place) · {{ $place }}@endif<br>Proposta de site. Não é o site oficial da empresa.</span><span><a href="#inicio">Voltar ao topo</a> · <a href="{{ $optOutUrl }}">Não quero receber contato</a></span></div></footer>
@if($waLink)<a class="float" href="{{ $waLink }}" aria-label="Abrir WhatsApp"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.5 3.5A11.6 11.6 0 0 0 12.2 0C5.7 0 .4 5.3.4 11.8c0 2.1.5 4.1 1.6 5.9L.3 24l6.4-1.7a11.8 11.8 0 0 0 5.5 1.4h.1c6.5 0 11.7-5.3 11.7-11.8 0-3.2-1.2-6.2-3.5-8.4ZM12.3 21.7c-1.8 0-3.6-.5-5.1-1.4l-.4-.2-3.8 1 1-3.7-.2-.4a9.7 9.7 0 0 1-1.5-5.2A9.9 9.9 0 0 1 12.2 2c2.6 0 5.1 1 7 2.9a9.9 9.9 0 0 1 2.9 7c0 5.4-4.4 9.8-9.8 9.8Zm5.4-7.4c-.3-.2-1.7-.8-2-.9-.3-.1-.5-.2-.7.1l-.9 1.1c-.2.2-.4.2-.7.1a8.1 8.1 0 0 1-4-3.5c-.3-.5.3-.5.8-1.5.1-.2 0-.4 0-.5l-.9-2.1c-.2-.5-.4-.4-.7-.4h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1.1 2.8 1.2 3c.2.2 2.1 3.2 5.1 4.5 1.8.8 2.6.9 3.5.8 1.1-.2 1.7-.8 1.9-1.5.2-.7.2-1.3.1-1.5-.1-.2-.3-.3-.6-.5Z"/></svg><span>WhatsApp</span></a>@endif
</body>
</html>

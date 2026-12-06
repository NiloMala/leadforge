@php
    $wa = $c['whatsapp'] ?? null;
    $waLink = $wa ? 'https://wa.me/'.$wa.'?text='.rawurlencode('Olá! Vi o site da '.$companyName.' e gostaria de mais informações.') : null;
    $initials = collect(preg_split('/\s+/', trim($companyName)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $where = collect([$c['address'] ?? null, $c['neighborhood'] ?? null, trim(($c['city'] ?? '').(! empty($c['state']) ? ' / '.$c['state'] : ''))])->filter()->implode(' - ');
    $mapQuery = $where !== '' ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($companyName.' '.$where) : null;
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<title>{{ $companyName }}@if(!empty($c['city'])) - {{ $c['city'] }}@endif</title>
<meta name="description" content="{{ $c['tagline'] ?? '' }}">
<style>
:root{--bg:{{ $palette['bg'] }};--ink:{{ $palette['ink'] }};--accent:{{ $palette['accent'] }};--accent-ink:{{ $palette['accent_ink'] }};--soft:{{ $palette['soft'] }};--muted:color-mix(in srgb,var(--ink) 62%,var(--bg))}
*{box-sizing:border-box}html{scroll-behavior:smooth}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased}
a{color:inherit}.wrap{max-width:1080px;margin:0 auto;padding:0 22px}
.ribbon{background:#111;color:#fff;font-size:13px;padding:9px 0;text-align:center}.ribbon a{color:#9cc2ff}
.ribbon .wrap{display:flex;gap:14px;justify-content:center;align-items:center;flex-wrap:wrap}
.nav{display:flex;align-items:center;justify-content:space-between;padding:20px 0}
.brand{display:flex;align-items:center;gap:12px;font-weight:800;letter-spacing:-.02em;font-size:20px;text-decoration:none}
.mark{width:42px;height:42px;border-radius:12px;background:var(--accent);color:var(--accent-ink);display:grid;place-items:center;font-weight:800;font-size:16px}
.btn{display:inline-flex;align-items:center;gap:8px;padding:13px 22px;border-radius:999px;background:var(--accent);color:var(--accent-ink);font-weight:700;text-decoration:none;border:0}
.btn.ghost{background:transparent;color:var(--ink);border:1.5px solid color-mix(in srgb,var(--ink) 25%,transparent)}
.hero{padding:56px 0 72px;display:grid;grid-template-columns:1.15fr .85fr;gap:40px;align-items:center}
.eyebrow{display:inline-block;padding:6px 14px;border-radius:999px;background:var(--soft);color:var(--accent);font-weight:700;font-size:13px;letter-spacing:.04em;text-transform:uppercase}
h1{font-size:clamp(36px,6vw,62px);line-height:1.05;letter-spacing:-.04em;margin:18px 0 16px}
.lead{font-size:19px;color:var(--muted);max-width:34em;margin:0 0 28px}
.cta{display:flex;gap:12px;flex-wrap:wrap}
.hero-card{background:var(--soft);border-radius:28px;padding:34px;min-height:280px;display:flex;flex-direction:column;justify-content:flex-end;gap:10px;position:relative;overflow:hidden}
.hero-card::before{content:"";position:absolute;inset:auto -40px -60px auto;width:220px;height:220px;border-radius:50%;background:var(--accent);opacity:.18}
.hero-card .big{font-size:64px;font-weight:800;letter-spacing:-.05em;color:var(--accent);line-height:1}
.hero-card small{color:var(--muted)}
section{padding:64px 0}h2{font-size:clamp(26px,4vw,38px);letter-spacing:-.03em;margin:0 0 10px}
.sub{color:var(--muted);margin:0 0 30px}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}
.card{background:var(--soft);border-radius:20px;padding:24px}.card h3{margin:0 0 6px;font-size:19px}.card p{margin:0;color:var(--muted);font-size:15px}
.card .n{width:34px;height:34px;border-radius:10px;background:var(--accent);color:var(--accent-ink);display:grid;place-items:center;font-weight:800;margin-bottom:14px}
.contact{display:grid;grid-template-columns:1fr 1fr;gap:20px}
.box{border:1.5px solid color-mix(in srgb,var(--ink) 14%,transparent);border-radius:20px;padding:24px}
.box b{display:block;margin-bottom:4px}.box p{margin:0 0 14px;color:var(--muted)}
footer{padding:34px 0 90px;color:var(--muted);font-size:13px;border-top:1px solid color-mix(in srgb,var(--ink) 12%,transparent)}
footer .wrap{display:flex;gap:16px;justify-content:space-between;flex-wrap:wrap}
.float{position:fixed;right:18px;bottom:18px;z-index:20;box-shadow:0 10px 30px rgba(0,0,0,.25)}
@media(max-width:760px){.hero,.contact{grid-template-columns:1fr}.hero{padding:30px 0 48px}.hero-card{min-height:200px}}
</style>
</head>
<body>
<div class="ribbon"><div class="wrap">
    <span>@if($preview)Pré-visualização interna.@else Proposta de site criada @if($site->sender_name)por <strong>{{ $site->sender_name }}</strong> @endif para <strong>{{ $companyName }}</strong>.@endif Não é o site oficial da empresa.</span>
    @if($senderWhatsapp)<a href="https://wa.me/{{ $senderWhatsapp }}">Gostou? Fale comigo</a>@endif
</div></div>

<div class="wrap">
    <header class="nav">
        <a class="brand" href="#top"><span class="mark">{{ $initials }}</span><span>{{ $companyName }}</span></a>
        @if($waLink)<a class="btn" href="{{ $waLink }}">{{ $c['cta_label'] ?? 'Falar pelo WhatsApp' }}</a>@endif
    </header>

    <main id="top">
        <div class="hero">
            <div>
                <span class="eyebrow">{{ $c['segment_label'] ?? '' }}@if(!empty($c['city'])) · {{ $c['city'] }}@endif</span>
                <h1>{{ $companyName }}</h1>
                <p class="lead">{{ $c['tagline'] ?? '' }}. {{ $c['about'] ?? '' }}</p>
                <div class="cta">
                    @if($waLink)<a class="btn" href="{{ $waLink }}">{{ $c['cta_label'] ?? 'Falar pelo WhatsApp' }}</a>@endif
                    <a class="btn ghost" href="#servicos">Ver serviços</a>
                </div>
            </div>
            <div class="hero-card">
                @if(!empty($c['rating']))
                    <span class="big">{{ number_format($c['rating'], 1, ',', '') }}</span>
                    <small>nota média em {{ $c['review_count'] }} avaliações públicas</small>
                @else
                    <span class="big">{{ $initials }}</span>
                    <small>{{ $c['segment_label'] ?? '' }}</small>
                @endif
            </div>
        </div>

        @if(!empty($c['services']))
        <section id="servicos">
            <h2>Nossos serviços</h2>
            <p class="sub">Conheça o que a {{ $companyName }} oferece.</p>
            <div class="cards">
                @foreach($c['services'] as $i => $service)
                    <article class="card"><div class="n">{{ $i + 1 }}</div><h3>{{ $service['title'] }}</h3>@if(!empty($service['description']))<p>{{ $service['description'] }}</p>@endif</article>
                @endforeach
            </div>
        </section>
        @endif

        <section id="contato">
            <h2>Fale com a gente</h2>
            <p class="sub">Escolha o canal que for melhor para você.</p>
            <div class="contact">
                @if($where !== '')<div class="box"><b>Onde estamos</b><p>{{ $where }}</p>@if($mapQuery)<a class="btn ghost" href="{{ $mapQuery }}">Ver no mapa</a>@endif</div>@endif
                @if(!empty($c['phone']) || !empty($c['email']) || $waLink)<div class="box">
                    <b>Contato</b>
                    @if(!empty($c['phone']))<p>Telefone: {{ $c['phone'] }}</p>@endif
                    @if(!empty($c['email']))<p>E-mail: {{ $c['email'] }}</p>@endif
                    @if($waLink)<a class="btn" href="{{ $waLink }}">{{ $c['cta_label'] ?? 'Falar pelo WhatsApp' }}</a>@endif
                </div>@endif
            </div>
        </section>
    </main>
</div>

<footer><div class="wrap">
    <span>Demonstração de site para {{ $companyName }}. Nenhuma informação foi coletada de você nesta página.</span>
    <a href="{{ $optOutUrl }}">Não quero receber contato</a>
</div></footer>
@if($waLink)<a class="btn float" href="{{ $waLink }}" aria-label="WhatsApp">WhatsApp</a>@endif
</body>
</html>

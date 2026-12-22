@php
    $lfxHighlights = array_values(array_filter($c['highlights'] ?? [], fn ($i) => !empty($i['title'])));
    $lfxSteps = array_values(array_filter($c['steps'] ?? [], fn ($i) => !empty($i['title'])));
    $lfxFaq = array_values(array_filter($c['faq'] ?? [], fn ($i) => !empty($i['q']) && !empty($i['a'])));
    $lfxRating = !empty($c['rating']) && !empty($c['review_count']) ? (float) $c['rating'] : null;
@endphp
<style>
.lfx{--lfx-gap:clamp(64px,8vw,104px)}
.lfx-sec{padding-block:var(--lfx-gap)}
.lfx-head{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,7fr);gap:clamp(28px,6vw,90px);align-items:start}
.lfx-head>div:first-child{position:sticky;top:96px}
.lfx-head h2{margin:0}
.lfx-head .lfx-sub{margin-top:16px;max-width:36ch;opacity:.8}
.lfx-proof{border-block:1px solid var(--line);background:var(--soft)}
.lfx-proof .wrap{display:flex;align-items:center;justify-content:center;gap:14px 28px;flex-wrap:wrap;padding-block:22px}
.lfx-score{display:flex;align-items:baseline;gap:12px}
.lfx-score strong{font:500 clamp(40px,5vw,60px)/1 var(--display);letter-spacing:-.03em}
.lfx-stars{--p:90%;font-size:22px;letter-spacing:3px;line-height:1;background:linear-gradient(90deg,var(--accent) var(--p),color-mix(in srgb,var(--ink) 22%,transparent) var(--p));-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;color:transparent}
.lfx-proof p{margin:0;font-size:15px;max-width:none}
.lfx-rows{display:grid}
.lfx-row{padding:26px 0;border-top:1px solid var(--line)}
.lfx-row:last-child{border-bottom:1px solid var(--line)}
.lfx-row h3{margin:0 0 8px;font:500 clamp(22px,2.4vw,32px)/1.15 var(--display);letter-spacing:-.015em}
.lfx-row p{margin:0;opacity:.82;max-width:52ch}
.lfx-steps{background:var(--soft)}
.lfx-steps h2{margin:0 0 clamp(32px,5vw,56px);max-width:18ch}
.lfx-steps ol{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:clamp(20px,4vw,56px);counter-reset:s}
.lfx-steps li{position:relative;padding-top:64px;counter-increment:s}
.lfx-steps li::before{content:counter(s);position:absolute;left:0;top:0;display:grid;place-items:center;width:46px;height:46px;border-radius:50%;background:var(--accent);color:var(--accent-ink);font:600 19px/1 var(--display)}
.lfx-steps li::after{content:"";position:absolute;left:58px;right:-28px;top:23px;border-top:1px dashed color-mix(in srgb,var(--ink) 35%,transparent)}
.lfx-steps li:last-child::after{display:none}
.lfx-steps h3{margin:0 0 8px;font:500 clamp(21px,2.2vw,28px)/1.2 var(--display)}
.lfx-steps p{margin:0;opacity:.82;max-width:34ch}
.lfx-faq details{border-top:1px solid var(--line)}
.lfx-faq details:last-child{border-bottom:1px solid var(--line)}
.lfx-faq summary{display:flex;justify-content:space-between;align-items:center;gap:20px;padding:22px 0;cursor:pointer;list-style:none;font:500 clamp(19px,2vw,25px)/1.25 var(--display)}
.lfx-faq summary::-webkit-details-marker{display:none}
.lfx-faq summary::after{content:"";flex:none;width:14px;height:14px;background:linear-gradient(currentColor,currentColor) center/100% 1.6px no-repeat,linear-gradient(currentColor,currentColor) center/1.6px 100% no-repeat;transition:transform .25s}
.lfx-faq details[open] summary::after{transform:rotate(45deg)}
.lfx-faq details p{margin:0 0 24px;max-width:60ch;opacity:.85;animation:lfx-in .3s ease-out}
@keyframes lfx-in{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}
@media(max-width:800px){.lfx-head{grid-template-columns:1fr;gap:26px}.lfx-head>div:first-child{position:static}.lfx-steps ol{grid-template-columns:1fr;gap:34px}.lfx-steps li{padding:0 0 0 70px;min-height:52px}.lfx-steps li::after{left:22px;right:auto;top:52px;bottom:-26px;border-top:0;border-left:1px dashed color-mix(in srgb,var(--ink) 35%,transparent)}@media(prefers-reduced-motion:reduce){.lfx-faq details p{animation:none}.lfx-faq summary::after{transition:none}}
</style>
<div class="lfx">
@if($lfxRating)<section class="lfx-proof" aria-label="Avaliações públicas"><div class="wrap"><div class="lfx-score"><strong>{{ number_format($lfxRating, 1, ',', '') }}</strong><span class="lfx-stars" style="--p:{{ round($lfxRating / 5 * 100) }}%" aria-hidden="true">★★★★★</span></div><p>Nota média em {{ number_format((int) $c['review_count'], 0, ',', '.') }} avaliações públicas no Google.</p></div></section>@endif
@if(count($lfxHighlights))<section class="lfx-sec" id="diferenciais"><div class="wrap lfx-head"><div><h2>O que esperar</h2><p class="lfx-sub">{{ $name }}@if($city), em {{ $city }}@endif.</p></div><div class="lfx-rows">@foreach($lfxHighlights as $h)<div class="lfx-row"><h3>{{ $h['title'] }}</h3>@if(!empty($h['text']))<p>{{ $h['text'] }}</p>@endif</div>@endforeach</div></div></section>@endif
@if(count($lfxSteps) && empty($lfxNoSteps))<section class="lfx-sec lfx-steps" id="como-comecar"><div class="wrap"><h2>Como começar</h2><ol>@foreach($lfxSteps as $s)<li><h3>{{ $s['title'] }}</h3>@if(!empty($s['text']))<p>{{ $s['text'] }}</p>@endif</li>@endforeach</ol></div></section>@endif
@if(count($lfxFaq))<section class="lfx-sec lfx-faq" id="duvidas"><div class="wrap lfx-head"><div><h2>Dúvidas frequentes</h2></div><div>@foreach($lfxFaq as $f)<details name="lfx-faq"><summary>{{ $f['q'] }}</summary><p>{{ $f['a'] }}</p></details>@endforeach</div></div></section>@endif
</div>

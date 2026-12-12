import {Bell,Building2,CalendarDays,CheckCircle2,Filter,Gauge,Handshake,LayoutDashboard,MapPin,Radar,Settings,Sparkles,Store,Target,Users,Wallet} from 'lucide-react'
import {LogoMark} from './Logo'

/**
 * Prévia ilustrativa do produto (hero da landing). Todos os números aqui são FICTÍCIOS e a prévia é
 * rotulada como tal na página. Módulos que ainda não existem aparecem esmaecidos com "em breve".
 */

const nav:Array<{icon:typeof Gauge;label:string;active?:boolean;soon?:boolean}>=[
  {icon:LayoutDashboard,label:'Dashboard',active:true},
  {icon:Radar,label:'Radar de Empresas'},
  {icon:Target,label:'Oportunidades'},
  {icon:Users,label:'CRM Comercial'},
  {icon:Store,label:'Catálogo'},
  {icon:Wallet,label:'Créditos'},
  {icon:Gauge,label:'Fábrica de Sites'},
  {icon:Handshake,label:'Propostas'},
  {icon:Settings,label:'Configurações'},
]

const kpis:Array<{icon:typeof Gauge;color:string;label:string;value:string;delta:string;soon?:boolean}>=[
  {icon:Building2,color:'#4b8dff',label:'Empresas prospectadas',value:'1.842',delta:'+28%'},
  {icon:Target,color:'#37d48e',label:'Oportunidades',value:'317',delta:'+41%'},
  {icon:Handshake,color:'#4bc7ff',label:'Vendas fechadas',value:'86',delta:'+32%'},
  {icon:Wallet,color:'#f1b65a',label:'Receita recorrente (MRR)',value:'R$ 42.780',delta:'+36%'},
]

const stages=[
  {name:'Novo',n:128,color:'#2f6df0'},
  {name:'Contato',n:74,color:'#1e90d8'},
  {name:'Proposta',n:52,color:'#8b5cf6'},
  {name:'Negociação',n:36,color:'#e08a2c'},
  {name:'Ganho',n:27,color:'#1fa56a'},
]

function MapArt(){
  const dots:[number,number][]=[[18,22],[34,60],[52,30],[70,48],[24,78],[62,72],[84,26],[46,84],[78,80],[90,58],[12,50],[58,12]]
  return <svg className="lp-map" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><defs><pattern id="lp-grid" width="10" height="10" patternUnits="userSpaceOnUse"><path d="M10 0H0V10" fill="none" stroke="rgba(120,170,255,.16)" strokeWidth=".4"/></pattern><radialGradient id="lp-ring"><stop offset="0" stopColor="rgba(75,141,255,.5)"/><stop offset="1" stopColor="rgba(75,141,255,0)"/></radialGradient></defs><rect width="100" height="100" fill="#0a1a33"/><rect width="100" height="100" fill="url(#lp-grid)"/><path d="M0 70C20 55 30 75 52 58S86 40 100 52" fill="none" stroke="rgba(120,170,255,.28)" strokeWidth=".8"/><path d="M20 0C28 25 44 30 40 54S58 86 70 100" fill="none" stroke="rgba(120,170,255,.2)" strokeWidth=".7"/><circle cx="50" cy="50" r="24" fill="url(#lp-ring)" stroke="rgba(75,141,255,.85)" strokeWidth=".6"/>{dots.map(([x,y],i)=><circle key={i} cx={x} cy={y} r="1.6" fill="#37d48e"/>)}<circle cx="50" cy="50" r="2.4" fill="#fff"/></svg>
}

function MrrChart(){
  return <svg className="lp-chart" viewBox="0 0 200 70" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="lp-area" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stopColor="rgba(55,212,142,.5)"/><stop offset="1" stopColor="rgba(55,212,142,0)"/></linearGradient></defs><path d="M0 62 L22 58 L44 54 L66 49 L88 44 L110 34 L132 38 L154 24 L176 20 L200 8 V70 H0Z" fill="url(#lp-area)"/><path d="M0 62 L22 58 L44 54 L66 49 L88 44 L110 34 L132 38 L154 24 L176 20 L200 8" fill="none" stroke="#37d48e" strokeWidth="2" strokeLinejoin="round"/></svg>
}

export function PreviewMock(){
  return <div className="lp-mock" aria-hidden="true">
    <aside className="lp-mock-side">
      <div className="lp-mock-brand"><LogoMark size={20}/><span>Lead<b>Forge</b></span></div>
      {nav.map(item=><div key={item.label} className={`lp-mock-nav${item.active?' on':''}${item.soon?' dim':''}`}><item.icon size={14}/><span>{item.label}</span>{item.soon&&<em>breve</em>}</div>)}
    </aside>
    <div className="lp-mock-main">
      <header className="lp-mock-head">
        <div><h3>Dashboard Executivo</h3><p>Visão geral da operação comercial</p></div>
        <div className="lp-mock-tools"><span className="lp-mock-period"><CalendarDays size={12}/>Últimos 30 dias</span><Bell size={15}/><i className="lp-mock-avatar"/></div>
      </header>
      <div className="lp-mock-kpis">{kpis.map(k=><div key={k.label} className={`lp-kpi${k.soon?' dim':''}`}><span className="lp-kpi-icon" style={{color:k.color,borderColor:k.color}}><k.icon size={16}/></span><div><small>{k.label}</small><strong>{k.value}</strong><em>↑ {k.delta}</em></div></div>)}</div>
      <div className="lp-mock-row">
        <section className="lp-card lp-radar"><h4><MapPin size={13}/>Radar de Empresas</h4><p>Empresas na sua região com oportunidade</p><div className="lp-radar-body"><MapArt/><div className="lp-radar-stats"><b>1.248 empresas</b><small>encontradas</small><ul><li><i style={{background:'#fb7185'}}/>756 sem site</li><li><i style={{background:'#f1b65a'}}/>312 com site defasado</li><li><i style={{background:'#37d48e'}}/>180 com oportunidade</li></ul></div></div></section>
        <section className="lp-card lp-score"><h4><Sparkles size={13}/>Lead Scoring e Recomendações</h4><div className="lp-score-head"><span className="lp-score-icon"><Store size={18}/></span><div><b>Barbearia Premium (Demo)</b><small>Caraguatatuba – SP</small></div><span className="lp-score-badge">94<small>/100</small></span></div><p>Principais oportunidades identificadas:</p><ul><li><CheckCircle2 size={12}/>Criação de site profissional</li><li><CheckCircle2 size={12}/>Agendamento online</li><li><CheckCircle2 size={12}/>Landing page de orçamento</li></ul><span className="lp-score-cta">Ver análise completa →</span></section>
      </div>
      <div className="lp-mock-row lp-mock-row-b">
        <section className="lp-card lp-funnel"><h4><Filter size={13}/>CRM – Funil de Vendas<small>317 oportunidades em andamento</small></h4><div className="lp-stages">{stages.map(s=><div key={s.name} className="lp-stage" style={{background:s.color}}><small>{s.name}</small><b>{s.n}</b></div>)}</div><div className="lp-stage-cards">{stages.map(s=><div key={s.name}><i/><i/></div>)}</div></section>
        <section className="lp-card lp-mrr"><h4>Receita Recorrente (MRR)</h4><b>R$ 42.780</b><span>↑ +36%</span><MrrChart/></section>
      </div>
    </div>
  </div>
}

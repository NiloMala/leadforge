import {useState} from 'react'
import {Link} from 'react-router-dom'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {Activity,ArrowRight,ArrowRightLeft,Building2,CalendarDays,CheckCircle2,Circle,Clock3,Eye,FileText,Filter,MapPin,Pencil,Search,Sparkles,Store,Target,Wallet,Workflow} from 'lucide-react'
import type {ComponentType} from 'react'
import {api,json,getSession,money,number,params,ws} from '../../lib/api'
import type {Dashboard,HotEngagement,Task,Workspace} from '../../lib/types'
import {Badge,DemoBadge,EmptyState,ErrorState,Skeleton,useApiError,useToast} from '../../components/ui'
import './dashboard.css'

function initial(){const to=new Date(),from=new Date(to);from.setDate(from.getDate()-29);return {from:from.toISOString().slice(0,10),to:to.toISOString().slice(0,10)}}

function ago(iso:string){
  const min=Math.max(0,Math.round((Date.now()-new Date(iso).getTime())/60000))
  if(min<1)return 'agora'
  if(min<60)return `Há ${min} min`
  if(min<1440)return `Há ${Math.round(min/60)} h`
  if(min<43200)return `Há ${Math.round(min/1440)} d`
  return new Intl.DateTimeFormat('pt-BR',{dateStyle:'short'}).format(new Date(iso))
}

function due(iso?:string|null){
  if(!iso)return {text:'Sem prazo',late:false}
  const d=new Date(iso),now=new Date(),day=(x:Date)=>new Date(x.getFullYear(),x.getMonth(),x.getDate()).getTime()
  const diff=Math.round((day(d)-day(now))/86400000),time=new Intl.DateTimeFormat('pt-BR',{timeStyle:'short'}).format(d)
  if(d.getTime()<now.getTime())return {text:`Atrasada · ${new Intl.DateTimeFormat('pt-BR',{dateStyle:'short'}).format(d)}`,late:true}
  if(diff===0)return {text:`Hoje, ${time}`,late:false}
  if(diff===1)return {text:`Amanhã, ${time}`,late:false}
  return {text:`${new Intl.DateTimeFormat('pt-BR',{dateStyle:'short'}).format(d)}, ${time}`,late:false}
}

const activity:Record<string,{label:string;icon:ComponentType<{size?:number}>;tone:string}>={
  created:{label:'Oportunidade criada',icon:CheckCircle2,tone:'green'},
  updated:{label:'Oportunidade atualizada',icon:Pencil,tone:'blue'},
  stage_changed:{label:'Etapa alterada',icon:ArrowRightLeft,tone:'purple'},
  note_added:{label:'Nota adicionada',icon:FileText,tone:'amber'},
}

const statusLabels:Record<string,{label:string;color:string}>={
  new:{label:'Novas',color:'#3b82f6'},
  qualified:{label:'Qualificadas',color:'#37d48e'},
  disqualified:{label:'Desqualificadas',color:'#fb7185'},
}

const funnelColors=['#2f6df0','#4f5cf0','#7c5cf0','#2aa4d8','#22b8a0','#2ec27e','#f1b65a','#8693a8','#fb7185']

function Kpi({icon:Icon,tone,label,value,detail,to}:{icon:ComponentType<{size?:number}>;tone:string;label:string;value:string;detail?:string;to?:string}){
  const body=<><span className={`dash-kpi-icon ${tone}`}><Icon size={26}/></span><div className="dash-kpi-text"><span>{label}</span><strong>{value}</strong>{detail&&<small>{detail}</small>}</div></>
  return to?<Link className="panel dash-kpi" to={to}>{body}</Link>:<div className="panel dash-kpi">{body}</div>
}

function PanelHead({icon:Icon,title,hint,to,cta}:{icon:ComponentType<{size?:number}>;title:string;hint?:string;to?:string;cta?:string}){
  return <header className="dash-head"><h2><Icon size={20}/>{title}{hint&&<small>{hint}</small>}</h2>{to&&cta&&<Link to={to}>{cta}<ArrowRight size={14}/></Link>}</header>
}

export function DashboardPage({slug,workspace}:{slug:string;workspace:Workspace}){
  const [period,setPeriod]=useState(initial)
  const query=useQuery({queryKey:['dashboard',slug,period],queryFn:()=>api<Dashboard>(ws(slug,`/dashboard?${params(period)}`))})
  const hot=useQuery({queryKey:['engagement-hot',slug,true],queryFn:()=>api<{data:HotEngagement[]}>(ws(slug,'/engagement/hot?only_hot=1')),enabled:workspace.permissions.includes('companies.view'),refetchInterval:()=>document.visibilityState==='visible'?30000:false})
  const queryClient=useQueryClient(),toast=useToast(),onError=useApiError()
  const d=query.data,base=`/${slug}`,can=(p:string)=>workspace.permissions.includes(p)
  const firstName=(getSession()?.user.name||'').trim().split(/\s+/)[0]||'bem-vindo'

  const complete=async(t:Task)=>{try{await api(ws(slug,`/tasks/${t.id}`),json('PATCH',{completed:true}));toast('Tarefa concluída.');queryClient.invalidateQueries({queryKey:['dashboard',slug]})}catch(e){onError(e)}}

  return <div className="dash">
    <div className="dash-hello">
      <div><h1>Olá, {firstName}! <span aria-hidden="true">👋</span></h1><p>Aqui está o panorama comercial da sua operação.</p></div>
      <div className="dash-period"><CalendarDays size={18}/><label htmlFor="from" className="sr-only">De</label><input id="from" type="date" value={period.from} max={period.to} onChange={e=>setPeriod(p=>({...p,from:e.target.value}))}/><span>até</span><label htmlFor="to" className="sr-only">Até</label><input id="to" type="date" value={period.to} min={period.from} onChange={e=>setPeriod(p=>({...p,to:e.target.value}))}/></div>
    </div>

    {query.isLoading?<Skeleton/>:query.isError?<ErrorState error={query.error} retry={()=>query.refetch()}/>:d&&<>
      {d.contains_demo_data&&<div className="dash-demo"><Badge tone="warning">Este período inclui dados DEMO</Badge></div>}

      <div className="dash-kpis">
        <Kpi icon={Building2} tone="blue" label="Empresas prospectadas" value={number(d.companies.total)} detail={`+${number(d.companies.new_in_period)} no período`} to={can('companies.view')?`${base}/radar`:undefined}/>
        <Kpi icon={Target} tone="orange" label="Oportunidades abertas" value={number(d.opportunities.open_count)} detail={money(d.opportunities.open_value_cents)} to={can('crm.view')?`${base}/crm?status=open`:undefined}/>
        <Kpi icon={CheckCircle2} tone="green" label="Vendas ganhas" value={number(d.opportunities.won_count)} detail={money(d.opportunities.won_value_cents)} to={can('crm.view')?`${base}/crm?status=won`:undefined}/>
        <Kpi icon={Workflow} tone="purple" label="Taxa de ganho" value={d.opportunities.win_rate==null?'—':`${(d.opportunities.win_rate*100).toFixed(1).replace('.',',')}%`} detail={`${number(d.opportunities.lost_count)} perdidas`} to={can('crm.view')?`${base}/crm`:undefined}/>
        <Kpi icon={Wallet} tone="amber" label="Créditos disponíveis" value={number(d.credits.available)} detail={`${number(d.credits.consumed_in_period)} usados no período`} to={can('credits.view')?`${base}/credits`:undefined}/>
        {can('companies.view')&&<Kpi icon={Eye} tone="blue" label="Quentes agora" value={hot.isLoading?'…':hot.isError?'—':number(hot.data?.data.length||0)} detail={hot.isError?'Erro ao carregar':hot.data?.data.length?'Acompanhar quem abriu':'Nenhuma apresentação quente'} to={`${base}/engagement?only_hot=1`}/>}
      </div>

      <div className="dash-row dash-row-top">
        <section className="panel dash-card">
          <PanelHead icon={MapPin} title="Radar de empresas" to={can('companies.view')?`${base}/radar`:undefined} cta="Ver radar"/>
          <div className="dash-radar-total"><strong>{number(d.companies.total)}</strong><span>empresas no radar</span></div>
          {d.companies.total>0?<>
            <div className="dash-stack" role="img" aria-label="Distribuição das empresas por status">{Object.entries(d.companies.by_status).filter(([,n])=>n>0).map(([k,n])=><span key={k} style={{flex:n,background:(statusLabels[k]||{color:'#64748b'}).color}}/>)}</div>
            <ul className="dash-legend">{Object.entries(d.companies.by_status).map(([k,n])=><li key={k}><i style={{background:(statusLabels[k]||{color:'#64748b'}).color}}/>{(statusLabels[k]||{label:k}).label}<b>{number(n)}</b></li>)}</ul>
          </>:<EmptyState text="Faça uma pesquisa para popular o radar."/>}
        </section>

        <section className="panel dash-card">
          <PanelHead icon={Sparkles} title="Lead Scoring" hint="(top oportunidades)" to={can('companies.view')?`${base}/radar?min_score=60`:undefined} cta="Ver todas"/>
          {d.top_scores.length?<ul className="dash-scores">{d.top_scores.map(s=><li key={s.company_id}>
            <span className="dash-score-icon"><Store size={20}/></span>
            <span className="dash-score-name">{can('companies.view')?<Link to={`${base}/intelligence?company_id=${s.company_id}`}>{s.name}</Link>:<b>{s.name}</b>} <DemoBadge demo={s.is_demo}/><small>{[s.segment,s.city].filter(Boolean).join(' • ')}{s.incomplete?' • análise incompleta':''}</small></span>
            <span className={`dash-pill ${s.band}`}>{s.score}<small>/100</small></span>
          </li>)}</ul>:<EmptyState text="Ainda não há empresas com score."/>}
        </section>

        <section className="panel dash-card">
          <PanelHead icon={Activity} title="Resumo do período"/>
          <ul className="dash-summary">
            <li><span className="dash-mini blue"><Search size={16}/></span>Pesquisas realizadas<b>{number(d.searches.count_in_period)}</b></li>
            <li><span className="dash-mini purple"><Activity size={16}/></span>Diagnósticos<b>{number(d.audits.count_in_period)}</b></li>
            <li className={d.tasks.overdue>0?'alert':''}><span className="dash-mini red"><Clock3 size={16}/></span>Tarefas vencidas<b>{number(d.tasks.overdue)}</b></li>
            <li><span className="dash-mini amber"><Wallet size={16}/></span>Créditos consumidos<b>{number(d.credits.consumed_in_period)}</b></li>
          </ul>
          {can('companies.view')&&<Link className="dash-cta" to={`${base}/searches`}><Search size={17}/>Nova pesquisa de empresas<ArrowRight size={17}/></Link>}
        </section>
      </div>

      <div className="dash-row dash-row-bottom">
        <section className="panel dash-card">
          <PanelHead icon={Filter} title="Funil de vendas" to={can('crm.view')?`${base}/crm`:undefined} cta="Ver funil"/>
          {d.opportunities.by_stage.length?(()=>{
            const stages=d.opportunities.by_stage,max=Math.max(...stages.map(s=>s.count),1),total=stages.reduce((n,s)=>n+s.count,0)
            return <div className="dash-funnel">
              <div className="dash-funnel-bars">{stages.map((s,i)=><div key={s.stage_id} className="dash-funnel-row"><span className="dash-funnel-bar" style={{width:`${Math.max(26,Math.round(s.count/max*100))}%`,background:funnelColors[i%funnelColors.length]}}>{number(s.count)}</span></div>)}</div>
              <ul className="dash-funnel-labels">{stages.map(s=><li key={s.stage_id}>{can('crm.view')?<Link to={`${base}/crm?stage_id=${s.stage_id}`}>{s.name}</Link>:<span>{s.name}</span>}<b>{total?`${(s.count/total*100).toFixed(1).replace('.',',')}%`:'—'}</b></li>)}</ul>
            </div>})():<EmptyState text="Nenhuma etapa cadastrada."/>}
          <p className="dash-funnel-note">Distribuição atual das oportunidades por etapa (% do total).</p>
        </section>

        <section className="panel dash-card">
          <PanelHead icon={Activity} title="Atividades recentes"/>
          {d.recent_activity.length?<ul className="dash-activity">{d.recent_activity.map((a,i)=>{const meta=activity[a.type]||{label:a.type.replaceAll('_',' '),icon:Circle,tone:'blue'},Icon=meta.icon,to=typeof a.data?.to==='string'?` → ${a.data.to}`:''
            return <li key={i}><span className={`dash-mini ${meta.tone}`}><Icon size={16}/></span><span className="dash-activity-text"><b>{meta.label}{to}</b>{a.opportunity&&(can('crm.view')?<Link to={`${base}/crm?opportunity_id=${a.opportunity.id}`}>{a.opportunity.title}</Link>:<small>{a.opportunity.title}</small>)}</span><time dateTime={a.created_at}>{ago(a.created_at)}</time></li>})}</ul>:<EmptyState text="Nenhuma atividade recente."/>}
        </section>

        <section className="panel dash-card">
          <PanelHead icon={CalendarDays} title="Próximas ações" to={can('crm.view')?`${base}/tasks`:undefined} cta="Ver agenda"/>
          {d.upcoming_tasks.length?<ul className="dash-tasks">{d.upcoming_tasks.map(t=>{const w=due(t.due_at);return <li key={t.id}>
            {can('crm.manage')?<button className="dash-check" aria-label={`Concluir tarefa: ${t.title}`} onClick={()=>complete(t)}/>:<span className="dash-check static" aria-hidden="true"/>}
            <span className="dash-task-text"><b>{t.title}</b><small>{t.opportunity?.title||'Tarefa geral'}</small></span><time className={w.late?'late':''}>{w.text}</time>
          </li>})}</ul>:<EmptyState text="Nenhuma tarefa pendente."/>}
        </section>
      </div>
    </>}
  </div>
}

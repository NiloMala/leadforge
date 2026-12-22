import {useState} from 'react'
import {useQuery} from '@tanstack/react-query'
import {api,params,ws} from '../../lib/api'
import type {Workspace} from '../../lib/types'
import {EmptyState,ErrorState,Skeleton} from '../../components/ui'
import './funnel.css'

type Counts=Record<string,number>
type Rates={contacted_of_total:number|null;replied_of_contacted:number|null;opened_of_contacted:number|null;won_of_contacted:number|null}
type Group={key:string;label:string;counts:Counts;rates:Rates}
type Funnel={group:string;steps:Array<{key:string;label:string}>;totals:{counts:Counts;rates:Rates};groups:Group[]}
const pct=(v:number|null)=>v===null?'—':`${String(v).replace('.',',')}%`
const groupOptions=[{id:'segment',label:'Segmento'},{id:'campaign',label:'Campanha'},{id:'source',label:'Origem'}]

export function FunnelPage({slug}:{slug:string;workspace:Workspace}){
  const [group,setGroup]=useState('segment'),[from,setFrom]=useState(''),[to,setTo]=useState('')
  const q=useQuery({queryKey:['funnel',slug,group,from,to],queryFn:()=>api<Funnel>(ws(slug,`/funnel?${params({group,from,to})}`))})
  const data=q.data
  const total=data?.totals.counts.total||0
  return <div className="funnel-page stack">
    <div className="page-heading"><div><h1>Funil de conversão</h1><p className="subtle">Onde o retorno se perde: do cadastro da empresa até o fechamento.</p></div></div>
    <div className="filters">
      <div className="field"><label htmlFor="funnel-group">Agrupar por</label><select id="funnel-group" className="select" value={group} onChange={e=>setGroup(e.target.value)}>{groupOptions.map(o=><option key={o.id} value={o.id}>{o.label}</option>)}</select></div>
      <div className="field"><label htmlFor="funnel-from">Cadastradas desde</label><input id="funnel-from" className="input" type="date" value={from} onChange={e=>setFrom(e.target.value)}/></div>
      <div className="field"><label htmlFor="funnel-to">até</label><input id="funnel-to" className="input" type="date" value={to} onChange={e=>setTo(e.target.value)}/></div>
    </div>
    {q.isLoading?<Skeleton/>:q.isError?<ErrorState error={q.error} retry={()=>q.refetch()}/>:!data||!total?<div className="panel"><EmptyState text="Nenhuma empresa no período. Cadastre ou importe empresas para ver o funil."/></div>:<>
      <section className="panel panel-pad stack" aria-label="Funil geral">
        <h2>Visão geral</h2>
        <ol className="funnel-steps">{data.steps.map((s,i)=>{const n=data.totals.counts[s.key]||0,w=Math.max(n>0?3:0,Math.round(n/total*100));return <li key={s.key}><div className="funnel-label"><span>{s.label}</span><b>{n}</b>{i>0&&<small className="subtle">{Math.round(n/total*100)}% das cadastradas</small>}</div><div className="funnel-bar" aria-hidden="true"><span style={{width:`${w}%`}}/></div></li>})}</ol>
        <div className="funnel-kpis"><div><small className="subtle">Contatadas</small><b>{pct(data.totals.rates.contacted_of_total)}</b></div><div><small className="subtle">Responderam (dos contatados)</small><b>{pct(data.totals.rates.replied_of_contacted)}</b></div><div><small className="subtle">Abriram (dos contatados)</small><b>{pct(data.totals.rates.opened_of_contacted)}</b></div><div><small className="subtle">Fecharam (dos contatados)</small><b>{pct(data.totals.rates.won_of_contacted)}</b></div></div>
      </section>
      <section className="panel stack" aria-label="Funil por grupo">
        <div className="table-wrap"><table className="table"><thead><tr><th>{groupOptions.find(o=>o.id===group)?.label}</th>{data.steps.map(s=><th key={s.key}>{s.label}</th>)}<th>Respondeu / contatadas</th></tr></thead>
          <tbody>{data.groups.map(g=><tr key={g.key}><td><b>{g.label}</b></td>{data.steps.map(s=><td key={s.key}>{g.counts[s.key]||0}</td>)}<td>{pct(g.rates.replied_of_contacted)}</td></tr>)}</tbody></table></div>
      </section>
      <p className="subtle">“Contatadas” e “Responderam” dependem de você marcar na página da empresa. Quanto mais fiel o registro, mais útil o funil.</p>
    </>}
  </div>
}

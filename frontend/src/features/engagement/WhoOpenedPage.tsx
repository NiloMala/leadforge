import {useEffect,useState} from 'react'
import {Link,useSearchParams} from 'react-router-dom'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {api,json,ws} from '../../lib/api'
import type {AiMessage,HotEngagement,Workspace} from '../../lib/types'
import {Badge,EmptyState,ErrorState,Skeleton,useApiError,useToast} from '../../components/ui'
import {duration,lastSeen,sendingNotice,whatsappHref} from './format'
import './engagement.css'

function FollowUp({item,slug,canManage}:{item:HotEngagement;slug:string;canManage:boolean}){
  const [message,setMessage]=useState(item.followup_message)
  const [aiResult,setAiResult]=useState<AiMessage|null>(null)
  const [aiAvailable,setAiAvailable]=useState(true)
  const [busy,setBusy]=useState(false)
  const toast=useToast(),onError=useApiError(),qc=useQueryClient()
  const url=whatsappHref(item.followup_whatsapp_url,message)
  const improve=async()=>{setBusy(true);try{const result=await api<AiMessage>(ws(slug,`/companies/${item.company.id}/ai-message`),json('POST',{goal:'afterViewed',product_id:item.product.id,link:item.url}));setMessage(result.message);setAiResult(result);setAiAvailable(result.ai_available);if(result.credits)qc.invalidateQueries({queryKey:['top-credits',slug]});toast(result.source==='ai'?'Mensagem escrita com IA.':'Mensagem do modelo padrão carregada.')}catch(e){onError(e)}finally{setBusy(false)}}
  return <div className="engagement-followup"><label htmlFor={`followup-${item.showcase_id}`}>Mensagem de acompanhamento</label><textarea id={`followup-${item.showcase_id}`} className="textarea" rows={4} value={message} onChange={e=>setMessage(e.target.value)}/><div className="row" style={{flexWrap:'wrap'}}>{url?<a className="btn btn-sm btn-primary" href={url} target="_blank" rel="noopener noreferrer">Chamar no WhatsApp</a>:<button className="btn btn-sm" disabled title="Sem WhatsApp válido ou empresa marcada como não contatar">WhatsApp indisponível</button>}{canManage&&<button className="btn btn-sm" disabled={busy||!aiAvailable||!url} title={!aiAvailable?'IA ainda não ativada neste servidor':undefined} onClick={improve}>{busy?'Melhorando…':'Melhorar com IA · 1 crédito'}</button>}</div>{aiResult&&<small className="subtle"><Badge tone={aiResult.source==='ai'?'success':'neutral'}>{aiResult.source==='ai'?'Escrita com IA':'Modelo padrão'}</Badge> {aiResult.note}</small>}<small className="subtle">{sendingNotice}</small></div>
}

export function WhoOpenedPage({slug,workspace}:{slug:string;workspace:Workspace}){
  const [sp,setSp]=useSearchParams()
  const onlyHot=sp.get('only_hot')==='1'
  const query=useQuery({queryKey:['engagement-hot',slug,onlyHot],queryFn:()=>api<{data:HotEngagement[]}>(ws(slug,`/engagement/hot${onlyHot?'?only_hot=1':''}`)),enabled:workspace.permissions.includes('companies.view'),refetchInterval:()=>document.visibilityState==='visible'?30000:false})
  useEffect(()=>{const update=()=>{if(document.visibilityState==='visible')query.refetch()};document.addEventListener('visibilitychange',update);return()=>document.removeEventListener('visibilitychange',update)},[query.refetch])
  return <div className="stack"><div className="page-heading"><div><h1>Quem abriu</h1><p className="subtle">Acompanhe o interesse nas apresentações e escolha o momento do próximo contato.</p></div></div><div className="filters"><label className="row"><input type="checkbox" checked={onlyHot} onChange={e=>setSp(e.target.checked?{only_hot:'1'}:{})}/>Só quentes</label></div>
    {query.isLoading?<Skeleton/>:query.isError?<ErrorState error={query.error} retry={()=>query.refetch()}/>:query.data?.data.length?<div className="panel engagement-table-wrap"><table className="data-table engagement-table"><thead><tr><th>Empresa</th><th>Produto</th><th>Aberturas</th><th>Tempo total</th><th>Rolagem</th><th>Cliques</th><th>Última visita</th><th>Ação</th></tr></thead><tbody>{query.data.data.map(item=><tr key={item.showcase_id}><td><b>{item.company.name}</b> {item.hot&&<Badge tone="warning">Quente</Badge>}<small className="subtle engagement-city">{item.company.city||'Cidade não informada'}</small></td><td>{item.product.name}</td><td>{item.views_count}</td><td>{duration(item.total_seconds)}</td><td>{item.max_scroll}%</td><td>{item.cta_clicks}</td><td>{lastSeen(item.last_viewed_at)}</td><td><FollowUp item={item} slug={slug} canManage={workspace.permissions.includes('crm.manage')}/><Link className="btn btn-sm" to={`/${slug}/intelligence?company_id=${item.company.id}`}>Ver empresa</Link></td></tr>)}</tbody></table></div>:<div className="panel"><EmptyState text={onlyHot?'Nenhuma apresentação está quente agora.':'Nenhuma apresentação foi aberta ainda.'}/></div>}
  </div>
}

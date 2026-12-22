import {useState} from 'react'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {api,date,params,ws} from '../../lib/api'
import type {Page} from '../../lib/types'
import {EmptyState,ErrorState,Modal,Skeleton,useApiError,useToast} from '../../components/ui'

type BlockedLead={id:number;name:string;city:string|null;phone:string|null;created_at:string}

export function BlockedLeads({slug,onClose}:{slug:string;onClose:()=>void}){
  const [page,setPage]=useState(1),[busy,setBusy]=useState(false)
  const qc=useQueryClient(),toast=useToast(),onError=useApiError()
  const q=useQuery({queryKey:['blocked-leads',slug,page],queryFn:()=>api<Page<BlockedLead>>(ws(slug,`/blocked-leads?${params({page,per_page:10})}`))})
  const release=async(lead:BlockedLead)=>{setBusy(true);try{await api(ws(slug,`/blocked-leads/${lead.id}`),{method:'DELETE'});toast(`${lead.name} desbloqueado.`);if(q.data?.data.length===1&&page>1)setPage(page-1);await qc.invalidateQueries({queryKey:['blocked-leads',slug]})}catch(e){onError(e)}finally{setBusy(false)}}
  return <Modal title="Leads bloqueados" onClose={onClose}><div className="stack">
    <p className="subtle" style={{margin:0}}>Leads que você excluiu e que não voltam pelo agente, por pesquisas ou por CSV. Desbloquear não recria o lead, só permite que ele entre de novo.</p>
    {q.isLoading?<Skeleton/>:q.isError?<ErrorState error={q.error} retry={()=>q.refetch()}/>:!q.data?.data.length?<EmptyState text="Nenhum lead bloqueado."/>:q.data.data.map(l=><div className="list-row row between" key={l.id}><div><b>{l.name}</b><br/><small className="subtle">{[l.city,l.phone,`excluído em ${date(l.created_at)}`].filter(Boolean).join(' · ')}</small></div><button className="btn btn-sm" disabled={busy} onClick={()=>release(l)}>Desbloquear</button></div>)}
    {q.data&&q.data.meta.last_page>1&&<div className="row between"><button className="btn btn-sm" disabled={page<=1} onClick={()=>setPage(page-1)}>Anterior</button><span className="subtle">Página {page} de {q.data.meta.last_page}</span><button className="btn btn-sm" disabled={page>=q.data.meta.last_page} onClick={()=>setPage(page+1)}>Próxima</button></div>}
  </div></Modal>
}

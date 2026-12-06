import {useState} from 'react'
import {useSearchParams} from 'react-router-dom'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {Building2,Mail,Plus} from 'lucide-react'
import {api,ApiError,date,json,params} from '../../lib/api'
import type {Page} from '../../lib/types'
import {Badge,ErrorState,Skeleton,useApiError,useToast} from '../../components/ui'
import {CreateWorkspaceDialog} from './CreateWorkspaceDialog'
import type {AccessRequest,AdminOverview} from './types'

const statuses=[{value:'',label:'Todas'},{value:'new',label:'Novas'},{value:'contacted',label:'Contatadas'},{value:'converted',label:'Convertidas'},{value:'discarded',label:'Descartadas'}] as const
type Status=AccessRequest['status']

function RequestCard({request,onUpdated}:{request:AccessRequest;onUpdated:()=>void}){
  const [status,setStatus]=useState<Status>(request.status)
  const [notes,setNotes]=useState(request.notes||'')
  const [busy,setBusy]=useState(false)
  const [creating,setCreating]=useState(false)
  const [errors,setErrors]=useState<Record<string,string[]>>({})
  const toast=useToast(),onError=useApiError()
  const save=async()=>{setBusy(true);setErrors({});try{await api(`/admin/access-requests/${request.id}`,json('PATCH',{status,notes}));onUpdated();toast('Solicitação atualizada.')}catch(e){if(e instanceof ApiError&&e.status===422)setErrors(e.fieldErrors);else onError(e)}finally{setBusy(false)}}
  return <article className="panel panel-pad admin-request"><div className="row between admin-request-head"><div><h2>{request.name}</h2><div className="subtle"><Building2 size={14}/>{request.company}</div></div><Badge tone={request.status==='new'?'info':request.status==='converted'?'success':request.status==='discarded'?'danger':'warning'}>{statuses.find(s=>s.value===request.status)?.label}</Badge></div>
    <div className="admin-request-info"><a href={`mailto:${request.email}`}><Mail size={15}/>{request.email}</a>{request.phone&&<span>{request.phone}</span>}<span>Recebida em {date(request.created_at)}</span></div>
    {request.message&&<p className="admin-request-message">{request.message}</p>}
    <div className="admin-request-form"><div className="field"><label>Status</label><select className="select" value={status} onChange={e=>setStatus(e.target.value as Status)} aria-invalid={!!errors.status}>{statuses.slice(1).map(s=><option key={s.value} value={s.value}>{s.label}</option>)}</select>{errors.status?.map((m,i)=><span className="field-error" key={i}>{m}</span>)}</div><div className="field"><label>Notas internas</label><textarea className="textarea" rows={2} maxLength={2000} value={notes} onChange={e=>setNotes(e.target.value)} aria-invalid={!!errors.notes}/>{errors.notes?.map((m,i)=><span className="field-error" key={i}>{m}</span>)}</div></div>
    <div className="row admin-request-actions"><button className="btn btn-primary" disabled={busy||status===request.status&&notes===(request.notes||'')} onClick={save}>{busy?'Salvando…':'Salvar alterações'}</button><button className="btn" onClick={()=>setCreating(true)}><Plus size={16}/>Criar workspace</button></div>
    {creating&&<CreateWorkspaceDialog initial={{name:request.company,owner_email:request.email,owner_name:request.name,sourceRequestId:request.id}} onClose={()=>setCreating(false)} onCreated={onUpdated} onConverted={onUpdated}/>}
  </article>
}

export function AdminAccessRequestsPage(){
  const [sp,setSp]=useSearchParams(),qc=useQueryClient()
  const status=sp.get('status')||''
  const q=useQuery({queryKey:['admin','access-requests',sp.toString()],queryFn:()=>api<Page<AccessRequest>>(`/admin/access-requests?${params({status,page:sp.get('page')||1,per_page:25})}`)})
  const overview=useQuery({queryKey:['admin','overview'],queryFn:()=>api<AdminOverview>('/admin/overview')})
  const setParam=(key:string,value:string)=>{const next=new URLSearchParams(sp);if(value)next.set(key,value);else next.delete(key);if(key!=='page')next.delete('page');setSp(next)}
  const refresh=()=>{qc.invalidateQueries({queryKey:['admin','access-requests']});qc.invalidateQueries({queryKey:['admin','overview']});qc.invalidateQueries({queryKey:['admin','workspaces']})}
  return <><div className="page-heading"><div><h1>Solicitações de acesso</h1><p className="subtle">Acompanhe contatos e crie workspaces a partir dos pedidos recebidos.</p></div></div><div className="admin-tabs" role="group" aria-label="Filtrar solicitações por status">{statuses.map(s=><button key={s.value} className={`btn ${status===s.value?'admin-tab-active':''}`} aria-pressed={status===s.value} onClick={()=>setParam('status',s.value)}>{s.label}{s.value==='new'&&overview.data&&<span className="admin-tab-count">{overview.data.access_requests.new}</span>}</button>)}</div>
    {q.isLoading?<Skeleton/>:q.isError?<ErrorState error={q.error} retry={()=>q.refetch()}/>:q.data?.data.length?<><div className="admin-requests">{q.data.data.map(request=><RequestCard key={`${request.id}-${request.status}-${request.notes}`} request={request} onUpdated={refresh}/>)}</div><div className="table-footer"><span className="subtle">{q.data.meta.total} registros · Página {q.data.meta.current_page} de {q.data.meta.last_page}</span><div className="row"><button className="btn btn-sm" disabled={q.data.meta.current_page<=1} onClick={()=>setParam('page',String(q.data!.meta.current_page-1))}>Anterior</button><button className="btn btn-sm" disabled={q.data.meta.current_page>=q.data.meta.last_page} onClick={()=>setParam('page',String(q.data!.meta.current_page+1))}>Próxima</button></div></div></>:<div className="panel panel-pad"><p className="subtle">Nenhuma solicitação encontrada.</p></div>}
  </>
}

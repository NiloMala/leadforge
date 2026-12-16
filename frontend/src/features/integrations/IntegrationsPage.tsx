import {useState} from 'react'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {api,date,json,ws} from '../../lib/api'
import type {Workspace} from '../../lib/types'
import {Badge,ConfirmDialog,EmptyState,ErrorState,Modal,Skeleton,useApiError,useToast} from '../../components/ui'
import './integrations.css'

type Integration={id:number;name:string;status:'active'|'revoked';created_at:string;last_used_at:string|null;revoked_at:string|null}
type CreatedIntegration={id:number;name:string;token:string;warning:string}
const rawBase=(import.meta.env.VITE_API_URL as string|undefined)?.replace(/\/$/,'')||'http://localhost:8000/api/v1'
const apiBase=rawBase.startsWith('/')?`${window.location.origin}${rawBase}`:rawBase

export function IntegrationsPage({slug,workspace}:{slug:string;workspace:Workspace}){
  const [open,setOpen]=useState(false)
  const [name,setName]=useState('Muse')
  const [created,setCreated]=useState<CreatedIntegration|null>(null)
  const [revoke,setRevoke]=useState<Integration|null>(null)
  const [busy,setBusy]=useState(false)
  const qc=useQueryClient(),toast=useToast(),onError=useApiError()
  const allowed=workspace.permissions.includes('integrations.manage')
  const query=useQuery({queryKey:['integrations',slug],queryFn:()=>api<{data:Integration[]}>(ws(slug,'/integrations')),enabled:allowed})
  const base=`${apiBase}/workspaces/${encodeURIComponent(slug)}`
  const curl=`curl -X POST '${base}/prospeccao/lote' \\\n  -H 'Authorization: Bearer SEU_TOKEN' \\\n  -H 'Accept: application/json' \\\n  -H 'Content-Type: application/json' \\\n  -d '{"origem":"muse","campanha":"Minha campanha","empresas":[{"nome":"Empresa Exemplo"}]}'`
  const close=()=>{setOpen(false);setCreated(null);setName('Muse')}
  const copy=async()=>{if(!created)return;try{await navigator.clipboard.writeText(created.token);toast('Token copiado. Guarde-o em um local seguro.')}catch{toast('Não foi possível copiar. Selecione o token e copie manualmente.',true)}}
  const create=async()=>{setBusy(true);try{const result=await api<CreatedIntegration>(ws(slug,'/integrations'),json('POST',{name:name.trim()||'Muse'}));setCreated(result);qc.invalidateQueries({queryKey:['integrations',slug]});toast('Token criado.')}catch(e){onError(e)}finally{setBusy(false)}}
  const destroy=async()=>{if(!revoke)return;setBusy(true);try{await api(ws(slug,`/integrations/${revoke.id}`),{method:'DELETE'});toast('Acesso revogado.');setRevoke(null);qc.invalidateQueries({queryKey:['integrations',slug]})}catch(e){onError(e)}finally{setBusy(false)}}
  if(!allowed)return <ErrorState error={new Error('Você não tem permissão para acessar integrações.')}/>
  return <div className="stack integrations-page"><div className="page-heading"><div><h1>Integrações</h1><p className="subtle">Gerencie o acesso de agentes de prospecção ao workspace.</p></div><button className="btn btn-primary" onClick={()=>setOpen(true)}>Novo token</button></div>
    {query.isLoading?<Skeleton/>:query.isError?<ErrorState error={query.error} retry={()=>query.refetch()}/>:query.data?.data.length?<div className="panel integrations-table-wrap"><table className="data-table integrations-table"><thead><tr><th>Nome</th><th>Situação</th><th>Criada em</th><th>Último uso</th><th>Ação</th></tr></thead><tbody>{query.data.data.map(item=><tr key={item.id}><td><b>{item.name}</b></td><td><Badge tone={item.status==='active'?'success':'neutral'}>{item.status==='active'?'Ativa':'Revogada'}</Badge></td><td>{date(item.created_at)}</td><td>{item.last_used_at?date(item.last_used_at):'Nunca usado'}</td><td>{item.status==='active'&&<button className="btn btn-sm btn-danger" onClick={()=>setRevoke(item)}>Revogar</button>}</td></tr>)}</tbody></table></div>:<div className="panel"><EmptyState text="Nenhuma integração criada ainda."/></div>}
    <section className="panel panel-pad stack"><h2>Conectar o Muse</h2><p className="subtle">Endereço base</p><code className="integrations-code">{base}</code><p className="subtle">Exemplo de envio de um lote</p><pre className="integrations-code"><code>{curl}</code></pre><p className="subtle">Substitua SEU_TOKEN pelo token copiado ao criar a integração.</p></section>
    {open&&<Modal title={created?'Token criado':'Novo token'} onClose={close}>{created?<div className="stack"><p className="field-error">{created.warning}</p><div className="field"><label htmlFor="integration-token">Token de {created.name}</label><input id="integration-token" className="input" value={created.token} readOnly onFocus={e=>e.currentTarget.select()}/></div><div className="row" style={{flexWrap:'wrap'}}><button className="btn btn-primary" onClick={copy}>Copiar</button><button className="btn" onClick={close}>Fechar</button></div></div>:<form className="stack" onSubmit={e=>{e.preventDefault();create()}}><div className="field"><label htmlFor="integration-name">Nome</label><input id="integration-name" className="input" value={name} maxLength={80} onChange={e=>setName(e.target.value)}/></div><p className="subtle">Este token só permite cadastrar e consultar prospecções. Ele não acessa financeiro, usuários nem configurações.</p><button className="btn btn-primary" disabled={busy}>{busy?'Criando…':'Criar token'}</button></form>}</Modal>}
    {revoke&&<ConfirmDialog title={`Revogar ${revoke.name}?`} onClose={()=>setRevoke(null)} confirm={destroy} working={busy} destructive>O agente perde o acesso imediatamente. Esta ação não pode ser desfeita.</ConfirmDialog>}
  </div>
}

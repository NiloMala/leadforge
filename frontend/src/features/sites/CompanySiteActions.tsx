import {useState} from 'react'
import {useNavigate} from 'react-router-dom'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {api,json,ws} from '../../lib/api'
import type {Company,Workspace} from '../../lib/types'
import {Badge,ConfirmDialog,useApiError,useToast} from '../../components/ui'
import type {Site} from './types'

export function CompanySiteActions({slug,workspace,company}:{slug:string;workspace:Workspace;company:Company}){
  const [confirm,setConfirm]=useState(false),[confirmGenerate,setConfirmGenerate]=useState(false),[busy,setBusy]=useState(false)
  const navigate=useNavigate(),qc=useQueryClient(),toast=useToast(),onError=useApiError()
  const credits=useQuery({queryKey:['top-credits',slug],queryFn:()=>api<{available:number}>(ws(slug,'/credits')),enabled:confirmGenerate})
  const generate=async()=>{if(busy)return;setBusy(true);try{const site=await api<Site>(ws(slug,'/sites'),json('POST',{company_id:company.id}));qc.invalidateQueries({queryKey:['sites',slug]});qc.invalidateQueries({queryKey:['top-credits',slug]});toast(site.content?.ai_generated?'Site criado com textos da IA':'Site criado com textos padrão');setConfirmGenerate(false);navigate(`/${slug}/sites/${site.id}`)}catch(error){onError(error)}finally{setBusy(false)}}
  const optOut=async()=>{setBusy(true);try{await api(ws(slug,`/companies/${company.id}/opt-out`),{method:'POST'});qc.invalidateQueries({queryKey:['company',slug,company.id]});qc.invalidateQueries({queryKey:['companies',slug]});qc.invalidateQueries({queryKey:['sites',slug]});setConfirm(false);toast('Empresa marcada como não contatar. Seus sites foram retirados do ar.')}catch(error){onError(error)}finally{setBusy(false)}}
  return <section className="panel panel-pad stack"><h3>Contato e site</h3>{company.do_not_contact?<Badge tone="danger">Não contatar</Badge>:<p className="subtle">Crie um rascunho de site para esta empresa ou registre um pedido de descadastro.</p>}{!company.do_not_contact&&workspace.permissions.includes('sites.manage')&&<button className="btn btn-primary" disabled={busy} onClick={()=>setConfirmGenerate(true)}>Gerar site</button>}{!company.do_not_contact&&workspace.permissions.includes('companies.manage')&&<button className="btn btn-danger" disabled={busy} onClick={()=>setConfirm(true)}>Marcar como não contatar</button>}{confirmGenerate&&<ConfirmDialog title="Gerar site" onClose={()=>setConfirmGenerate(false)} confirm={generate} working={busy||credits.isLoading} workingLabel={busy?'Escrevendo os textos…':undefined}>Cada site escrito com IA custa 2 créditos. No lote, só os 3 primeiros usam IA. Saldo disponível: {credits.isLoading?'carregando…':credits.isError?'não foi possível consultar':`${credits.data?.available} créditos`}.</ConfirmDialog>}{confirm&&<ConfirmDialog title="Marcar como não contatar" onClose={()=>setConfirm(false)} confirm={optOut} working={busy} destructive>Os sites desta empresa sairão do ar e novas mensagens serão bloqueadas. Confirma?</ConfirmDialog>}</section>
}

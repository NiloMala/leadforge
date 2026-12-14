import {useState} from 'react'
import {Link} from 'react-router-dom'
import {useQueryClient} from '@tanstack/react-query'
import {api,ApiError,json,ws} from '../../lib/api'
import {labelize} from '../../lib/modules'
import type {Intelligence,Opportunity} from '../../lib/types'
import {Badge,ConfirmDialog,useApiError,useToast} from '../../components/ui'

type Recommendation=Intelligence['recommendations'][number]
const commission=(value:number)=>new Intl.NumberFormat('pt-BR',{maximumFractionDigits:2}).format(value)

export function RecommendationCard({recommendation:r,slug,companyId,companyName,canCreate}:{recommendation:Recommendation;slug:string;companyId:number;companyName:string;canCreate:boolean}){
  const partner=r.product.partner
  const [message,setMessage]=useState(()=>r.approach?.opening||`Olá! Conheça ${r.product.name}${partner?.referral_url?`: ${partner.referral_url}`:'.'}`)
  const phone=r.approach?.whatsapp_url?.match(/wa\.me\/(\d+)/)?.[1]||''
  const [busy,setBusy]=useState(false)
  const [confirmDuplicate,setConfirmDuplicate]=useState(false)
  const [createdId,setCreatedId]=useState<number|null>(null)
  const toast=useToast(),onError=useApiError(),qc=useQueryClient()
  const copyMessage=async()=>{try{await navigator.clipboard.writeText(message);toast('Mensagem copiada.')}catch{toast('Não foi possível copiar a mensagem. Verifique a permissão do navegador.',true)}}
  const copy=async()=>{if(!partner?.referral_url)return;try{await navigator.clipboard.writeText(partner.referral_url);toast('Link de indicação copiado.')}catch{toast('Não foi possível copiar o link. Verifique a permissão do navegador.',true)}}
  const create=async(confirmed=false)=>{setBusy(true);try{const opportunity=await api<Opportunity>(ws(slug,'/opportunities'),json('POST',{company_id:companyId,product_id:r.product.id,title:`${companyName} · ${r.product.name}`,source:'recommendation',confirm_duplicate:confirmed}));setCreatedId(opportunity.id);setConfirmDuplicate(false);toast('Oportunidade criada.');qc.invalidateQueries({queryKey:['opportunities',slug]})}catch(e){if(e instanceof ApiError&&e.status===409&&e.payload.code==='duplicate_open_opportunity')setConfirmDuplicate(true);else onError(e)}finally{setBusy(false)}}
  return <div className="list-row">
    {partner?<><div className="row between" style={{flexWrap:'wrap'}}><div><Badge tone="info">Sistema pronto para oferecer</Badge><h3 style={{margin:'8px 0 0'}}>{r.product.name}</h3></div><Badge>Comissão de {commission(partner.commission_percent)}%</Badge></div></>:<div className="row between" style={{flexWrap:'wrap'}}><b>{r.product.name}</b><Badge>Confiança {labelize(r.confidence)}</Badge></div>}
    <p style={{margin:'10px 0'}}>{r.rationale}</p>
    {r.next_action&&<p className="subtle">Próxima ação: {r.next_action}</p>}
    {r.missing_information?.length>0&&<p className="subtle">Informações faltantes: {r.missing_information.join(', ')}</p>}
    <><div className="field" style={{margin:'12px 0'}}><label htmlFor={`whatsapp-${r.id}`}>Mensagem de abordagem (WhatsApp)</label><textarea id={`whatsapp-${r.id}`} className="textarea" rows={8} value={message} onChange={e=>setMessage(e.target.value)}/><small className="subtle">Primeiro contato sem link, com pergunta curta e saída para quem não quer receber. Edite à vontade. O envio é feito por você.</small></div><div className="row" style={{flexWrap:'wrap'}}><a className="btn btn-sm btn-primary" href={`https://wa.me/${phone}?text=${encodeURIComponent(message)}`} target="_blank" rel="noopener noreferrer">{phone?'Abrir WhatsApp da empresa':'Abrir WhatsApp (escolher contato)'}</a><button className="btn btn-sm" onClick={copyMessage}>Copiar mensagem</button>{partner&&<button className="btn btn-sm" onClick={copy}>Copiar link de indicação</button>}{partner?.demo_url&&<a className="btn btn-sm" href={partner.demo_url} target="_blank" rel="noopener noreferrer">Ver demonstração</a>}</div></>
    {canCreate&&<div style={{marginTop:12}}>{createdId?<Link className="btn btn-sm" to={`/${slug}/crm?opportunity_id=${createdId}`}>Ver oportunidade criada</Link>:<button className="btn btn-sm btn-primary" disabled={busy} onClick={()=>create()}>{busy?'Criando…':'Criar oportunidade'}</button>}</div>}
    {confirmDuplicate&&<ConfirmDialog title="Oportunidade semelhante" onClose={()=>setConfirmDuplicate(false)} confirm={()=>create(true)} working={busy}>Já existe uma oportunidade aberta para esta empresa e produto. Criar outra mesmo assim?</ConfirmDialog>}
  </div>
}

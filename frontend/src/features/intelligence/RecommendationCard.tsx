import {useState} from 'react'
import {Link} from 'react-router-dom'
import {useQueryClient} from '@tanstack/react-query'
import {api,ApiError,json,ws} from '../../lib/api'
import {labelize} from '../../lib/modules'
import type {AiMessage,Intelligence,Opportunity,Showcase} from '../../lib/types'
import {Badge,ConfirmDialog,useApiError,useToast} from '../../components/ui'
import {sendingNotice} from '../engagement/format'

type Recommendation=Intelligence['recommendations'][number]
const commission=(value:number)=>new Intl.NumberFormat('pt-BR',{maximumFractionDigits:2}).format(value)

export function RecommendationCard({recommendation:r,slug,companyId,companyName,canCreate,doNotContact=false}:{recommendation:Recommendation;slug:string;companyId:number;companyName:string;canCreate:boolean;doNotContact?:boolean}){
  const partner=r.product.partner
  const senderKey=`leadforge.senderPhone.${slug}`
  const [senderPhone,setSenderPhone]=useState(()=>{try{return localStorage.getItem(senderKey)||''}catch{return ''}})
  const [message,setMessage]=useState(()=>r.approach?.opening||`Olá! Conheça ${r.product.name}${partner?.referral_url?`: ${partner.referral_url}`:'.'}`)
  const [showcase,setShowcase]=useState<Showcase|null>(null)
  const [aiResult,setAiResult]=useState<AiMessage|null>(null)
  const [aiAvailable,setAiAvailable]=useState(true)
  const [busy,setBusy]=useState<'showcase'|'video'|'ai'|'opportunity'|null>(null)
  const [confirmDuplicate,setConfirmDuplicate]=useState(false)
  const [videoAuthorized,setVideoAuthorized]=useState(false)
  const [createdId,setCreatedId]=useState<number|null>(null)
  const toast=useToast(),onError=useApiError(),qc=useQueryClient()
  const phone=r.approach?.whatsapp_url?.match(/wa\.me\/(\d+)/)?.[1]||showcase?.whatsapp_url?.match(/wa\.me\/(\d+)/)?.[1]||''
  const whatsappUrl=`https://wa.me/${phone}?text=${encodeURIComponent(message)}`
  const copyText=async(value:string,label:string)=>{try{await navigator.clipboard.writeText(value);toast(`${label} ${label==='Mensagem'?'copiada':'copiado'}.`)}catch{toast('Não foi possível copiar. Verifique a permissão do navegador.',true)}}
  const rememberPhone=(value:string)=>{setSenderPhone(value);try{localStorage.setItem(senderKey,value)}catch{/* campo continua editável sem armazenamento */}}
  const sendShowcase=async()=>{setBusy('showcase');try{const created=await api<Showcase>(ws(slug,`/companies/${companyId}/showcases`),json('POST',{product_id:r.product.id,sender_phone:senderPhone.trim()||null,ai:false}));setShowcase(created);setMessage(created.message);setAiResult(null);toast('Apresentação pronta para enviar.');qc.invalidateQueries({queryKey:['engagement',slug,companyId]});qc.invalidateQueries({queryKey:['engagement-hot',slug]})}catch(e){onError(e)}finally{setBusy(null)}}
  const sendVideo=async()=>{setBusy('video');try{const created=await api<Showcase>(ws(slug,`/companies/${companyId}/showcases`),json('POST',{product_id:r.product.id,sender_phone:senderPhone.trim()||null,ai:false,video:true,authorized:true}));setShowcase(created);setMessage(created.message);setAiResult(null);toast('Vídeo pronto para enviar. Abra o WhatsApp para mandar a mensagem.');qc.invalidateQueries({queryKey:['engagement',slug,companyId]});qc.invalidateQueries({queryKey:['engagement-hot',slug]})}catch(e){onError(e)}finally{setBusy(null)}}
  const improve=async()=>{setBusy('ai');try{const result=await api<AiMessage>(ws(slug,`/companies/${companyId}/ai-message`),json('POST',{goal:showcase?'showcase':'opening',product_id:r.product.id,...(showcase?{link:showcase.url}:{})}));setMessage(result.message);setAiResult(result);setAiAvailable(result.ai_available);if(result.credits)qc.invalidateQueries({queryKey:['top-credits',slug]});toast(result.source==='ai'?'Mensagem escrita com IA.':'Mensagem do modelo padrão carregada.')}catch(e){onError(e)}finally{setBusy(null)}}
  const create=async(confirmed=false)=>{setBusy('opportunity');try{const opportunity=await api<Opportunity>(ws(slug,'/opportunities'),json('POST',{company_id:companyId,product_id:r.product.id,title:`${companyName} · ${r.product.name}`,source:'recommendation',confirm_duplicate:confirmed}));setCreatedId(opportunity.id);setConfirmDuplicate(false);toast('Oportunidade criada.');qc.invalidateQueries({queryKey:['opportunities',slug]})}catch(e){if(e instanceof ApiError&&e.status===409&&e.payload.code==='duplicate_open_opportunity')setConfirmDuplicate(true);else onError(e)}finally{setBusy(null)}}
  return <div className="list-row">
    {partner?<div className="row between" style={{flexWrap:'wrap'}}><div><Badge tone="info">Sistema pronto para oferecer</Badge><h3 style={{margin:'8px 0 0'}}>{r.product.name}</h3></div><Badge>Comissão de {commission(partner.commission_percent)}%</Badge></div>:<div className="row between" style={{flexWrap:'wrap'}}><b>{r.product.name}</b><Badge>Confiança {labelize(r.confidence)}</Badge></div>}
    <p style={{margin:'10px 0'}}>{r.rationale}</p>
    {r.next_action&&<p className="subtle">Próxima ação: {r.next_action}</p>}
    {r.missing_information?.length>0&&<p className="subtle">Informações faltantes: {r.missing_information.join(', ')}</p>}
    {canCreate&&<div className="field" style={{margin:'12px 0'}}><label htmlFor={`sender-${r.id}`}>Seu WhatsApp para o botão da apresentação</label><input id={`sender-${r.id}`} className="input" type="tel" inputMode="tel" placeholder="DDD + número" value={senderPhone} onChange={e=>rememberPhone(e.target.value)} maxLength={20}/></div>}
    <div className="field" style={{margin:'12px 0'}}><div className="row between" style={{flexWrap:'wrap'}}><label htmlFor={`whatsapp-${r.id}`}>Mensagem de abordagem (WhatsApp)</label>{canCreate&&<button className="btn btn-sm" disabled={Boolean(busy)||!aiAvailable||doNotContact} title={!aiAvailable?'IA ainda não ativada neste servidor':undefined} onClick={improve}>{busy==='ai'?'Melhorando…':'Melhorar com IA · 1 crédito'}</button>}</div><textarea id={`whatsapp-${r.id}`} className="textarea" rows={7} value={message} onChange={e=>setMessage(e.target.value)}/>{aiResult&&<small className="subtle"><Badge tone={aiResult.source==='ai'?'success':'neutral'}>{aiResult.source==='ai'?'Escrita com IA':'Modelo padrão'}</Badge> {aiResult.note}</small>}<small className="subtle">1) Primeiro contato sem link → 2) apresentação (link) → 3) proposta.</small></div>
    <div className="row" style={{flexWrap:'wrap'}}>{!doNotContact&&<a className="btn btn-sm btn-primary" href={whatsappUrl} target="_blank" rel="noopener noreferrer">{phone?'Abrir WhatsApp da empresa':'Abrir WhatsApp (escolher contato)'}</a>}{canCreate&&!doNotContact&&<button className="btn btn-sm" disabled={Boolean(busy)} onClick={sendShowcase}>{busy==='showcase'?'Preparando…':'Enviar apresentação'}</button>}{showcase&&<><a className="btn btn-sm" href={showcase.url} target="_blank" rel="noopener noreferrer">Abrir apresentação</a><button className="btn btn-sm" onClick={()=>copyText(showcase.url,'Link')}>Copiar link</button></>}<button className="btn btn-sm" onClick={()=>copyText(message,'Mensagem')}>Copiar mensagem</button>{!doNotContact&&r.approach?.instagram_dm_url&&<a className="btn btn-sm" href={r.approach.instagram_dm_url} target="_blank" rel="noopener noreferrer">Chamar no Instagram</a>}{!doNotContact&&r.approach?.audio_script&&<button className="btn btn-sm" title="Texto para gravar um áudio de 20 a 30 segundos" onClick={()=>copyText(r.approach!.audio_script!,'Roteiro de áudio')}>Copiar roteiro de áudio</button>}{partner&&<button className="btn btn-sm" onClick={()=>copyText(partner.referral_url,'Link de indicação')}>Copiar link de indicação</button>}{partner?.demo_url&&<a className="btn btn-sm" href={partner.demo_url} target="_blank" rel="noopener noreferrer">Ver demonstração</a>}</div>
    {canCreate&&!doNotContact&&partner?.video_url&&<div className="panel panel-pad stack" style={{marginTop:12}}><b>Vídeo de demonstração</b><p className="subtle" style={{margin:0}}>Mande o vídeo só depois que o cliente disser que quer receber. O link abre uma página com o vídeo e mede quanto ele assistiu.</p><label className="row" style={{alignItems:'flex-start'}}><input type="checkbox" checked={videoAuthorized} onChange={e=>setVideoAuthorized(e.target.checked)}/><span>O cliente autorizou receber o vídeo do {r.product.name}.</span></label><div className="row" style={{flexWrap:'wrap'}}><button className="btn btn-sm btn-primary" disabled={!videoAuthorized||Boolean(busy)} onClick={sendVideo}>{busy==='video'?'Preparando…':'Enviar vídeo'}</button><a className="btn btn-sm" href={partner.video_url} target="_blank" rel="noopener noreferrer">Assistir antes</a></div></div>}
    {showcase?.note&&<p className="subtle" style={{margin:'8px 0'}}>{showcase.note}</p>}
    <small className="subtle" style={{display:'block',marginTop:10}}>{sendingNotice}</small>
    {canCreate&&<div style={{marginTop:12}}>{createdId?<Link className="btn btn-sm" to={`/${slug}/crm?opportunity_id=${createdId}`}>Ver oportunidade criada</Link>:<button className="btn btn-sm btn-primary" disabled={Boolean(busy)} onClick={()=>create()}>{busy==='opportunity'?'Criando…':'Criar oportunidade'}</button>}</div>}
    {confirmDuplicate&&<ConfirmDialog title="Oportunidade semelhante" onClose={()=>setConfirmDuplicate(false)} confirm={()=>create(true)} working={Boolean(busy)}>Já existe uma oportunidade aberta para esta empresa e produto. Criar outra mesmo assim?</ConfirmDialog>}
  </div>
}

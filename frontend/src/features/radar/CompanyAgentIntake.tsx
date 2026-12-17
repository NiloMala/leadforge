import {useState} from 'react'
import {date} from '../../lib/api'
import type {Company,ProspectIntake} from '../../lib/types'
import {Badge,useToast} from '../../components/ui'

function instagramUrl(value:string){
  const raw=value.trim()
  if(/^@?[a-zA-Z0-9._]+$/.test(raw))return `https://www.instagram.com/${raw.replace(/^@/,'')}/`
  try{const url=new URL(/^https?:\/\//i.test(raw)?raw:`https://${raw}`);return ['http:','https:'].includes(url.protocol)&&['instagram.com','www.instagram.com'].includes(url.hostname)?`https://${url.host}${url.pathname}${url.search}`:null}catch{return null}
}
function whatsappUrl(intake:ProspectIntake,company:Company,message:string){
  if(company.do_not_contact)return null
  const digits=(intake.whatsapp||(company.whatsapp_likely?company.phone:'')||'').replace(/\D/g,'')
  const phone=digits.length<=11?`55${digits}`:digits
  return /^55\d{10,11}$/.test(phone)?`https://wa.me/${phone}?text=${encodeURIComponent(message)}`:null
}
function AgentNote({intake,company}:{intake:ProspectIntake;company:Company}){
  const [message,setMessage]=useState(intake.suggested_message||'')
  const toast=useToast()
  const link=whatsappUrl(intake,company,message)
  const copy=async()=>{try{await navigator.clipboard.writeText(message);toast('Mensagem copiada.')}catch{toast('Não foi possível copiar a mensagem.',true)}}
  return <div className="list-row agent-note"><div className="row between" style={{flexWrap:'wrap'}}><b>{intake.campaign}</b><small className="subtle">{date(intake.created_at)}</small></div><p className="subtle">Origem: {intake.origin}</p><div className="grid-2"><div><small className="subtle">Diagnóstico informado</small><p>{intake.diagnosis||'Não informado'}</p></div><div><small className="subtle">Oportunidade informada</small><p>{intake.opportunity||'Não informada'}</p></div></div><p>Score do Muse: <b>{intake.external_score==null?'Não informado':`${intake.external_score}/100`}</b></p><div className="field"><div className="row between agent-message-head"><label htmlFor={`agent-message-${intake.id}`}>Mensagem sugerida pelo agente</label><Badge tone="warning">Texto do agente, não verificado pelo LeadForge</Badge></div><textarea id={`agent-message-${intake.id}`} className="textarea" rows={4} value={message} onChange={e=>setMessage(e.target.value)}/></div><div className="agent-actions">{link?<a className="btn btn-primary" href={link} target="_blank" rel="noopener noreferrer">Abrir WhatsApp da empresa</a>:<button className="btn" disabled title={company.do_not_contact?'Empresa marcada como não contatar':'WhatsApp válido não informado'}>WhatsApp indisponível</button>}<button className="btn" disabled={!message.trim()} onClick={copy}>Copiar mensagem</button></div></div>
}
export function CompanyAgentIntake({company}:{company:Company}){
  if(!company.intakes?.length)return null
  return <section className="panel panel-pad stack"><h3>Informado pelo agente (Muse)</h3>{company.intakes.map(intake=><AgentNote key={intake.id} intake={intake} company={company}/>)}</section>
}
export function CompanyInstagram({instagram}:{instagram?:string|null}){
  if(!instagram)return null
  const url=instagramUrl(instagram)
  return <p>Instagram: {url?<a href={url} target="_blank" rel="noopener noreferrer">{instagram}</a>:instagram}</p>
}

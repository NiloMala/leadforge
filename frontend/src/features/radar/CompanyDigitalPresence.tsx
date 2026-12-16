import {CalendarDays,Facebook,Globe2,Instagram,Link2,MapPin,Phone,Star,Tags} from 'lucide-react'
import type {ReactNode} from 'react'
import type {Company} from '../../lib/types'
import {Badge} from '../../components/ui'

function externalUrl(value:string|null|undefined){
  if(!value)return null
  try{const url=new URL(/^https?:\/\//i.test(value)?value:`https://${value}`);return ['http:','https:'].includes(url.protocol)&&url.hostname.includes('.')&&!url.username&&!url.password?url.href:null}catch{return null}
}
function facebookUrl(value:string|null|undefined){
  if(!value)return null
  const handle=value.trim()
  return /^@[a-zA-Z0-9.]+$/.test(handle)?`https://www.facebook.com/${handle.slice(1)}`:externalUrl(value)
}
function ExternalLink({value,label}:{value:string|null|undefined;label?:string}){
  const url=externalUrl(value)
  return url?<a href={url} target="_blank" rel="noopener noreferrer">{label||value}</a>:<span>{value||'Não informado'}</span>
}
function digitalLine(icon:ReactNode,label:string,content:ReactNode){return <div className="digital-line"><span className="digital-line-icon" aria-hidden="true">{icon}</span><div><strong>{label}</strong><div className="digital-line-content">{content}</div></div></div>}
export function instagramDays(value:string|null|undefined){
  if(!value)return null
  const posted=new Date(`${value}T12:00:00`)
  if(Number.isNaN(posted.getTime()))return null
  const today=new Date(),current=new Date(today.getFullYear(),today.getMonth(),today.getDate(),12)
  return Math.max(0,Math.floor((current.getTime()-posted.getTime())/86400000))
}
function followers(value:number){return value>=1000?`${new Intl.NumberFormat('pt-BR',{maximumFractionDigits:1}).format(value/1000)} mil`:new Intl.NumberFormat('pt-BR').format(value)}
function channelName(tipo:string){return ({youtube:'YouTube',tiktok:'TikTok',doctoralia:'Doctoralia',ifood:'iFood',site_declarado:'Site declarado'} as Record<string,string>)[tipo.toLowerCase()]||tipo}

export function CompanyDigitalPresence({company}:{company:Company}){
  const days=instagramDays(company.instagram_last_post_on)
  const handle=company.instagram?.replace(/^@/,'')
  const instagramUrl=handle&&/^[a-zA-Z0-9._]{1,30}$/.test(handle)?`https://instagram.com/${handle}`:null
  const instagram=<>{instagramUrl?<a href={instagramUrl} target="_blank" rel="noopener noreferrer">{company.instagram}</a>:'Não informado'}{company.instagram_followers!=null&&<span> · {followers(company.instagram_followers)} seguidores</span>}{days!=null&&<span> · último post há {days} {days===1?'dia':'dias'} <Badge tone={days<=30?'success':'warning'}>{days<=30?'Ativo':'Parado'}</Badge></span>}</>
  const site=<>{company.site_type==='rede_social'&&<Badge tone="warning">Sem site próprio (só rede social)</Badge>}{company.website&&<ExternalLink value={company.website}/>}{!company.website&&company.site_type!=='rede_social'&&'Não informado'}{company.site_quality==='atualizado'&&<Badge tone="success">Atualizado</Badge>}{company.site_quality==='defasado'&&<Badge tone="warning">Defasado</Badge>}{company.site_quality==='nao_avaliado'&&<Badge>Não avaliado</Badge>}</>
  const facebook=facebookUrl(company.facebook)
  const maps=<><ExternalLink value={company.google_maps_url} label="Abrir Google Maps"/>{company.rating!=null&&<span> · nota {new Intl.NumberFormat('pt-BR',{maximumFractionDigits:1}).format(company.rating)}</span>}{company.review_count!=null&&<span> · {new Intl.NumberFormat('pt-BR').format(company.review_count)} avaliações</span>}</>
  return <section className="panel panel-pad digital-presence"><h3>Presença digital</h3>
    {digitalLine(<Globe2 size={17}/>, 'Site', site)}
    {digitalLine(<Instagram size={17}/>, 'Instagram', instagram)}
    {digitalLine(<Facebook size={17}/>, 'Facebook', facebook?<a href={facebook} target="_blank" rel="noopener noreferrer">{company.facebook}</a>:company.facebook||'Não informado')}
    {digitalLine(<MapPin size={17}/>, 'Google Maps', maps)}
    {digitalLine(<CalendarDays size={17}/>, 'Agendamento online', company.online_booking==null?'Não verificado':company.online_booking?<Badge tone="success">Sim</Badge>:<Badge tone="warning">Não</Badge>)}
    {digitalLine(<Phone size={17}/>, 'Telefones', <><span>WhatsApp: {company.whatsapp_likely&&company.phone?company.phone:'Não informado'}</span><span> · Fixo: {company.landline||'Não informado'}</span></>)}
    {digitalLine(<Tags size={17}/>, 'Especialidades', company.specialties?.length?<div className="digital-chips">{company.specialties.map((s,i)=><Badge key={`${s}-${i}`}>{s}</Badge>)}</div>:'Não informado')}
    {digitalLine(<Link2 size={17}/>, 'Canais', company.channels?.length?<div className="digital-chips">{company.channels.map((c,i)=><ExternalLink key={`${c.url}-${i}`} value={c.url} label={channelName(c.tipo)}/>)}</div>:'Não informado')}
    {(company.neighborhood||company.legal_name||company.cnpj)&&digitalLine(<Star size={17}/>, 'Dados do negócio', <>{company.neighborhood&&<span>Bairro: {company.neighborhood} · </span>}{company.legal_name&&<span>Razão social: {company.legal_name} · </span>}{company.cnpj&&<span>CNPJ: {company.cnpj}</span>}</>)}
    <details className="digital-summary"><summary>Resumo da identidade digital</summary><p>{company.digital_identity||'Não informado'}</p></details>
    <p className="subtle digital-disclaimer">Informado pelo agente. O LeadForge não verificou estes dados.</p>
  </section>
}

export function DigitalSignals({company}:{company:Company}){
  const days=instagramDays(company.instagram_last_post_on)
  const site=company.site_type==='rede_social'?'Só rede social':company.website?'Site próprio':'Sem site'
  const instagram=days==null?company.instagram?'Atividade do Instagram não verificada':'Instagram não informado':days<=30?'Instagram ativo':'Instagram parado'
  const booking=company.online_booking==null?'Agendamento não verificado':company.online_booking?'Agendamento online':'Sem agendamento online'
  return <div className="digital-signals"><span title={site} aria-label={site} className={company.website?'good':company.site_type==='rede_social'?'warn':'muted'}><Globe2 size={16}/></span><span title={instagram} aria-label={instagram} className={days==null?'muted':days<=30?'good':'warn'}><Instagram size={16}/></span><span title={booking} aria-label={booking} className={company.online_booking==null?'muted':company.online_booking?'good':'warn'}><CalendarDays size={16}/></span></div>
}

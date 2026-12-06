import {useEffect,useState} from 'react'
import {Link,useLocation,useNavigate,useSearchParams} from 'react-router-dom'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {ArrowRight,ExternalLink,Globe2,Plus,Search} from 'lucide-react'
import {api,ApiError,date,json,number,params,ws} from '../../lib/api'
import {segments,labelize} from '../../lib/modules'
import type {Company,Page,Workspace} from '../../lib/types'
import {Badge,ErrorState,Modal,Skeleton,useApiError,useToast} from '../../components/ui'
import {SiteDetailPage} from './SiteDetailPage'
import type {BulkResult,Site,SiteTemplate} from './types'
import {skipLabels,statusLabels} from './types'
import './sites.css'

const tone=(s:Site['status'])=>s==='published'?'success':s==='unpublished'?'warning':'neutral'
const senderKey=(slug:string)=>`leadforge.siteSender.${slug}`

function GenerateSites({slug,onClose}:{slug:string;onClose:()=>void}){
  const qc=useQueryClient(),onError=useApiError(),toast=useToast()
  const navigate=useNavigate()
  const [search,setSearch]=useState(''),[debounced,setDebounced]=useState(''),[segment,setSegment]=useState(''),[page,setPage]=useState(1)
  const [selected,setSelected]=useState<number[]>([])
  const [template,setTemplate]=useState('')
  const [senderName,setSenderName]=useState(()=>{try{return JSON.parse(localStorage.getItem(senderKey(slug))||'{}').name||''}catch{return ''}})
  const [senderPhone,setSenderPhone]=useState(()=>{try{return JSON.parse(localStorage.getItem(senderKey(slug))||'{}').phone||''}catch{return ''}})
  const [result,setResult]=useState<BulkResult|null>(null),[busy,setBusy]=useState(false),[errors,setErrors]=useState<Record<string,string[]>>({})
  useEffect(()=>{const timer=setTimeout(()=>{setDebounced(search);setPage(1)},350);return()=>clearTimeout(timer)},[search])
  const companies=useQuery({queryKey:['sites','companies',slug,debounced,segment,page],queryFn:()=>api<Page<Company>>(ws(slug,`/companies?${params({q:debounced,segment,page,per_page:25})}`))})
  const templates=useQuery({queryKey:['site-templates',slug],queryFn:()=>api<{data:SiteTemplate[]}>(ws(slug,'/site-templates'))})
  const toggle=(id:number)=>setSelected(current=>current.includes(id)?current.filter(x=>x!==id):current.length<10?[...current,id]:current)
  const submit=async()=>{if(!selected.length||busy)return;setBusy(true);setErrors({});try{const response=await api<BulkResult>(ws(slug,'/sites/bulk'),json('POST',{company_ids:selected,template_key:template||undefined,sender_name:senderName.trim()||undefined,sender_phone:senderPhone.trim()||undefined}));setResult(response);localStorage.setItem(senderKey(slug),JSON.stringify({name:senderName,phone:senderPhone}));qc.invalidateQueries({queryKey:['sites',slug]});toast(response.created.length?'Rascunhos criados.':'Nenhum rascunho criado.')}catch(error){if(error instanceof ApiError&&error.status===422)setErrors(error.fieldErrors);else onError(error)}finally{setBusy(false)}}
  return <Modal title={result?'Resultado da geração':'Gerar sites'} onClose={onClose}>{result?<div className="stack"><p>{result.created.length} criado(s) · {result.skipped.length} ignorado(s)</p>{result.created.map(site=><div className="site-result" key={site.id}><b>{site.company?.name||`Empresa ${site.company_id}`}</b><span className="subtle">{site.subdomain}</span><button className="btn btn-sm" onClick={()=>{onClose();navigate(`/${slug}/sites/${site.id}`)}}>Abrir rascunho <ArrowRight size={15}/></button></div>)}{result.skipped.map(item=><p className="site-skipped" key={item.company_id}>Empresa #{item.company_id}: {skipLabels[item.reason]||item.reason}</p>)}<button className="btn" onClick={onClose}>Concluir</button></div>:<div className="stack"><p className="subtle">Selecione até 10 empresas. Será criado um rascunho para cada uma.</p><div className="grid-2"><div className="field"><label>Buscar empresa</label><input className="input" value={search} onChange={e=>setSearch(e.target.value)} placeholder="Nome da empresa"/></div><div className="field"><label>Segmento</label><select className="select" value={segment} onChange={e=>{setSegment(e.target.value);setPage(1)}}><option value="">Todos</option>{segments.map(s=><option value={s} key={s}>{labelize(s)}</option>)}</select></div></div>
    <div className="site-company-select" role="group" aria-label="Selecionar empresas">{companies.isLoading?<Skeleton/>:companies.isError?<ErrorState error={companies.error} retry={()=>companies.refetch()}/>:companies.data?.data.length?companies.data.data.map(company=><label className="site-company-option" key={company.id}><input type="checkbox" checked={selected.includes(company.id)} disabled={Boolean(company.do_not_contact)||!selected.includes(company.id)&&selected.length>=10} onChange={()=>toggle(company.id)}/><span><b>{company.name}</b><small>{company.city||'Cidade não informada'}{company.segment?` · ${labelize(company.segment)}`:''}{company.do_not_contact?' · Não contatar':''}</small></span></label>):<p className="subtle">Nenhuma empresa encontrada.</p>}</div>
    {companies.data&&companies.data.meta.last_page>1&&<div className="row between"><button className="btn btn-sm" disabled={page<=1} onClick={()=>setPage(page-1)}>Anterior</button><span className="subtle">Página {page} de {companies.data.meta.last_page}</span><button className="btn btn-sm" disabled={page>=companies.data.meta.last_page} onClick={()=>setPage(page+1)}>Próxima</button></div>}
    <p className="subtle site-selection-count">{selected.length} de 10 empresas selecionadas</p>{errors.company_ids?.map((m,i)=><span className="field-error" key={i}>{m}</span>)}
    <div className="field"><label>Template</label><select className="select" value={template} onChange={e=>setTemplate(e.target.value)}><option value="">Automático pelo segmento</option>{templates.data?.data.map(t=><option value={t.key} key={t.key}>{t.name}</option>)}</select>{templates.isError&&<ErrorState error={templates.error} retry={()=>templates.refetch()}/ >}{errors.template_key?.map((m,i)=><span className="field-error" key={i}>{m}</span>)}</div>
    <div className="grid-2"><div className="field"><label>Seu nome</label><input className="input" maxLength={120} value={senderName} onChange={e=>setSenderName(e.target.value)}/>{errors.sender_name?.map((m,i)=><span className="field-error" key={i}>{m}</span>)}</div><div className="field"><label>Seu WhatsApp</label><input className="input" type="tel" maxLength={20} value={senderPhone} onChange={e=>setSenderPhone(e.target.value)} placeholder="DDD + número"/>{errors.sender_phone?.map((m,i)=><span className="field-error" key={i}>{m}</span>)}</div></div><button className="btn btn-primary" disabled={busy||!selected.length} onClick={submit}>{busy?'Gerando…':`Gerar ${selected.length} site(s)`}</button></div>}</Modal>
}

function SiteList({slug,workspace}:{slug:string;workspace:Workspace}){
  const [sp,setSp]=useSearchParams(),[search,setSearch]=useState(sp.get('q')||''),[generating,setGenerating]=useState(false)
  const canManage=workspace.permissions.includes('sites.manage')
  useEffect(()=>{const timer=setTimeout(()=>{if(search===(sp.get('q')||''))return;const next=new URLSearchParams(sp);if(search)next.set('q',search);else next.delete('q');next.delete('page');setSp(next)},350);return()=>clearTimeout(timer)},[search,sp,setSp])
  const q=useQuery({queryKey:['sites',slug,sp.toString()],queryFn:()=>api<Page<Site>>(ws(slug,`/sites?${params({q:sp.get('q'),status:sp.get('status'),page:sp.get('page')||1,per_page:24})}`))})
  const setParam=(key:string,value:string)=>{const next=new URLSearchParams(sp);if(value)next.set(key,value);else next.delete(key);if(key!=='page')next.delete('page');setSp(next)}
  return <><div className="page-heading"><div><div className="site-page-kicker"><Globe2 size={16}/>Fábrica de Sites</div><h1>Sites</h1><p className="subtle">Rascunhos, publicações e visitas dos sites de proposta.</p></div>{canManage&&<button className="btn btn-primary" onClick={()=>setGenerating(true)}><Plus size={17}/>Gerar sites</button>}</div><div className="filters site-list-filters"><div className="field"><label>Buscar endereço</label><div className="site-search"><Search size={16}/><input className="input" value={search} onChange={e=>setSearch(e.target.value)} placeholder="Subdomínio"/></div></div><div className="field"><label>Status</label><select className="select" value={sp.get('status')||''} onChange={e=>setParam('status',e.target.value)}><option value="">Todos</option><option value="draft">Rascunho</option><option value="published">No ar</option><option value="unpublished">Fora do ar</option></select></div></div>
    {q.isLoading?<Skeleton/>:q.isError?<ErrorState error={q.error} retry={()=>q.refetch()}/>:q.data?.data.length?<><div className="site-card-grid">{q.data.data.map(site=><article className="panel site-card" key={site.id}><div className="site-card-top"><span className="site-card-symbol"><Globe2 size={21}/></span><Badge tone={tone(site.status)}>{statusLabels[site.status]}</Badge></div><h2>{site.company?.name||`Empresa #${site.company_id}`}</h2><p className="site-address">{site.subdomain}.teatende.online</p><dl><div><dt>Template</dt><dd>{site.template_key}</dd></div><div><dt>Visitas</dt><dd>{number(site.views_count)}</dd></div><div><dt>Última visita</dt><dd>{date(site.last_viewed_at)}</dd></div></dl><Link className="btn site-card-link" to={`/${slug}/sites/${site.id}`}>Abrir site <ArrowRight size={16}/></Link></article>)}</div>{q.data.meta.last_page>1&&<div className="table-footer"><span>Página {q.data.meta.current_page} de {q.data.meta.last_page}</span><div className="row"><button className="btn btn-sm" disabled={q.data.meta.current_page<=1} onClick={()=>setParam('page',String(q.data!.meta.current_page-1))}>Anterior</button><button className="btn btn-sm" disabled={q.data.meta.current_page>=q.data.meta.last_page} onClick={()=>setParam('page',String(q.data!.meta.current_page+1))}>Próxima</button></div></div>}</>:<div className="panel site-empty"><Globe2 size={34}/><h2>Nenhum site nesta seleção</h2><p>Escolha empresas no radar para criar rascunhos de proposta.</p>{canManage&&<button className="btn btn-primary" onClick={()=>setGenerating(true)}>Gerar sites <ExternalLink size={16}/></button>}</div>}
    {generating&&<GenerateSites slug={slug} onClose={()=>setGenerating(false)}/>}</>
}

export default function SitesPage(props:{slug:string;workspace:Workspace}){
  const location=useLocation()
  const match=location.pathname.match(/\/sites\/(\d+)\/?$/)
  return match?<SiteDetailPage {...props} id={Number(match[1])}/>:<SiteList {...props}/>
}

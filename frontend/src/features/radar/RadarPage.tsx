import {useEffect,useState} from 'react'
import {Link,useLocation,useNavigate,useSearchParams} from 'react-router-dom'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {api,ApiError,json,params,ws} from '../../lib/api'
import {labelize,segments} from '../../lib/modules'
import type {Company,Page,Search,Workspace} from '../../lib/types'
import {Badge,DataTable,DemoBadge,ErrorState,Modal,Skeleton,useApiError,useToast} from '../../components/ui'
import {DigitalSignals} from './CompanyDigitalPresence'
import {CompanyPage} from './CompanyPage'
import {BlockedLeads} from './BlockedLeads'
import './radar.css'

const statusTone=(s:string)=>s==='succeeded'||s==='qualified'||s==='created'?'success':s==='failed'||s==='disqualified'?'danger':s==='running'||s==='review'?'warning':'neutral'
const scoreTone=(band:string)=>band==='high'?'success':band==='medium'?'warning':'neutral'
const inferredHint='Deduzido da categoria do Google. Edite para confirmar.'
const partialHint='Só dados observados; faça o diagnóstico para completar.'
const filterNames:Record<string,string>={q:'Nome',city:'Cidade',state:'UF',source:'Origem',campaign:'Campanha',min_score:'Score mínimo',complete:'Score completo',segment:'Segmento',status:'Status',has_website:'Site próprio',whatsapp:'WhatsApp',is_demo:'Dados demo',instagram_active:'Instagram',has_instagram:'Instagram',online_booking:'Agendamento',min_rating:'Nota mínima',min_reviews:'Avaliações mínimas',min_followers:'Seguidores mínimos',site_quality:'Qualidade do site'}
function filterValue(key:string,value:string){if(key==='has_website')return value==='0'?'Sem site próprio':'Com site próprio';if(key==='instagram_active')return 'Ativo nos últimos 30 dias';if(key==='has_instagram')return value==='0'?'Sem Instagram':'Com Instagram';if(key==='online_booking')return value==='0'?'Sem agendamento (confirmado)':value==='unknown'?'Não verificado':'Com agendamento';if(key==='min_rating')return value.replace('.',',');if(key==='site_quality')return ({atualizado:'Atualizado',defasado:'Defasado',nao_avaliado:'Não avaliado'} as Record<string,string>)[value]||value;if(key==='segment'||key==='status')return labelize(value);if(key==='complete')return 'Sim';if(key==='whatsapp')return 'Só celulares';if(key==='is_demo')return value==='1'?'Sim':'Não';return value}

export function RadarPage({slug,workspace}:{slug:string;workspace:Workspace}){
  const location=useLocation(),companyId=location.pathname.split('/').filter(Boolean)[2]
  return companyId?<CompanyPage slug={slug} workspace={workspace} companyId={companyId}/>:<RadarListPage slug={slug} workspace={workspace}/>
}

function RadarListPage({slug,workspace}:{slug:string;workspace:Workspace}){
  const [sp,setSp]=useSearchParams()
  const navigate=useNavigate()
  const [newCompany,setNewCompany]=useState(false)
  const [importOpen,setImportOpen]=useState(false)
  const [blockedOpen,setBlockedOpen]=useState(false)
  const [searchOpen,setSearchOpen]=useState(false)
  const [busy,setBusy]=useState(false)
  const [activeSearch,setActiveSearch]=useState<{id:number;autoAudit:boolean;startedAt:number}|null>(null)
  const [importResult,setImportResult]=useState<{created:number;merged:number;review:number;invalid:number;errors:Array<{line:number;message:string}>;search_id:number}|null>(null)
  const toast=useToast(),onError=useApiError(),qc=useQueryClient()
  const can=workspace.permissions.includes('companies.manage')
  const q=useQuery({queryKey:['companies',slug,sp.toString()],queryFn:()=>api<Page<Company>>(ws(slug,`/companies?${params({...Object.fromEntries(sp),per_page:25})}`))})
  const update=(key:string,value:string)=>{const p=new URLSearchParams(sp);if(value)p.set(key,value);else p.delete(key);p.delete('page');setSp(p)}
  useEffect(()=>{
    if(!activeSearch)return
    const timer=window.setInterval(async()=>{
      if(Date.now()-activeSearch.startedAt>=120000){setActiveSearch(null);return}
      try{
        const search=await api<Search>(ws(slug,`/searches/${activeSearch.id}`))
        qc.invalidateQueries({queryKey:['companies',slug]})
        if(!['queued','running'].includes(search.status)&&!activeSearch.autoAudit)setActiveSearch(null)
      }catch{setActiveSearch(null)}
    },5000)
    return()=>window.clearInterval(timer)
  },[activeSearch,slug,qc])
  const saveCompany=async(form:FormData)=>{setBusy(true);try{const body=Object.fromEntries(form.entries());const c=await api<Company>(ws(slug,'/companies'),json('POST',body));toast('Empresa cadastrada.');setNewCompany(false);qc.invalidateQueries({queryKey:['companies',slug]});navigate(`/${slug}/radar/${c.id}`,{state:{radarSearch:sp.toString()}})}catch(e){if(e instanceof ApiError&&e.status===409&&e.payload.company_id){setNewCompany(false);toast('Empresa já cadastrada. Exibindo registro existente.',true);navigate(`/${slug}/radar/${Number(e.payload.company_id)}`,{state:{radarSearch:sp.toString()}})}else onError(e)}finally{setBusy(false)}}
  const importCsv=async(file:File)=>{setBusy(true);try{const body=new FormData();body.set('file',file);const r=await api<typeof importResult>(ws(slug,'/companies/import'),{method:'POST',body});setImportResult(r);toast('Importação processada.');qc.invalidateQueries({queryKey:['companies',slug]})}catch(e){onError(e)}finally{setBusy(false)}}
  const ready=sp.get('min_score')==='60'&&sp.get('complete')==='1'
  const toggleReady=()=>{const p=new URLSearchParams(sp);if(ready){p.delete('min_score');p.delete('complete');p.delete('sort')}else{p.set('min_score','60');p.set('complete','1');p.set('sort','score')}p.delete('page');setSp(p)}
  const presenceReady=sp.get('has_website')==='0'&&sp.get('instagram_active')==='1'&&sp.get('min_rating')==='4'
  const togglePresence=()=>{const p=new URLSearchParams(sp);if(presenceReady){p.delete('has_website');p.delete('instagram_active');p.delete('min_rating')}else{p.set('has_website','0');p.set('instagram_active','1');p.set('min_rating','4')}p.delete('page');setSp(p)}
  const activeFilters=Array.from(sp.entries()).filter(([key])=>key!=='page'&&key!=='sort'&&key in filterNames)
  return <>
    <div className="page-heading"><div><h1>Radar de empresas</h1><p className="subtle">Encontre e qualifique negócios com base nos dados disponíveis.</p></div><div className="row" style={{flexWrap:'wrap'}}>{workspace.permissions.includes('searches.run')&&<button className="btn btn-primary" onClick={()=>setSearchOpen(true)}>Nova pesquisa</button>}{can&&<><button className="btn" onClick={()=>setImportOpen(true)}>Importar CSV</button><button className="btn" onClick={()=>setNewCompany(true)}>Nova empresa</button><button className="btn" onClick={()=>setBlockedOpen(true)}>Leads bloqueados</button></>}</div></div>
    <div className="filters">
      {[['q','Nome'],['city','Cidade'],['state','UF'],['source','Origem']].map(([k,label])=><div className="field" key={k}><label>{label}</label><input className="input" value={sp.get(k)||''} onChange={e=>update(k,e.target.value)} placeholder={k==='source'?'Ex.: muse':undefined}/></div>)}
      <div className="field"><label>Score mínimo</label><input className="input" type="number" min="0" max="100" value={sp.get('min_score')||''} onChange={e=>update('min_score',e.target.value)}/></div>
      <div className="field"><label>Segmento</label><select className="select" value={sp.get('segment')||''} onChange={e=>update('segment',e.target.value)}><option value="">Todos</option>{segments.map(s=><option key={s} value={s}>{labelize(s)}</option>)}</select></div>
      <div className="field"><label>Status</label><select className="select" value={sp.get('status')||''} onChange={e=>update('status',e.target.value)}><option value="">Todos</option>{['new','qualified','disqualified'].map(s=><option key={s} value={s}>{labelize(s)}</option>)}</select></div>
      <div className="field"><label>Site próprio</label><select className="select" value={sp.get('has_website')||''} onChange={e=>update('has_website',e.target.value)}><option value="">Todos</option><option value="1">Com site próprio</option><option value="0">Sem site próprio</option></select></div>
      <div className="field"><label>Instagram</label><select className="select" value={sp.get('has_instagram')==='1'?'has':sp.get('has_instagram')==='0'?'no':sp.get('instagram_active')?'active':''} onChange={e=>{const v=new URLSearchParams(sp);v.delete('has_instagram');v.delete('instagram_active');v.delete('page');if(e.target.value==='has')v.set('has_instagram','1');if(e.target.value==='no')v.set('has_instagram','0');if(e.target.value==='active')v.set('instagram_active','1');setSp(v)}}><option value="">Todos</option><option value="has">Com Instagram</option><option value="no">Sem Instagram</option><option value="active">Ativo nos últimos 30 dias</option></select></div>
      <div className="field"><label>Agendamento online</label><select className="select" value={sp.get('online_booking')||''} onChange={e=>update('online_booking',e.target.value)}><option value="">Todos</option><option value="0">Sem agendamento (confirmado)</option><option value="unknown">Não verificado</option><option value="1">Com agendamento online</option></select></div>
      <div className="field"><label>Nota mínima</label><select className="select" value={sp.get('min_rating')||''} onChange={e=>update('min_rating',e.target.value)}><option value="">Qualquer</option><option value="3.5">3,5</option><option value="4">4</option><option value="4.5">4,5</option></select></div>
      <div className="field"><label>Avaliações mínimas</label><input className="input" type="number" min="0" step="1" value={sp.get('min_reviews')||''} onChange={e=>update('min_reviews',e.target.value)}/></div>
      <div className="field"><label>Seguidores mínimos</label><input className="input" type="number" min="0" step="1" value={sp.get('min_followers')||''} onChange={e=>update('min_followers',e.target.value)}/></div>
      <div className="field"><label>Qualidade do site</label><select className="select" value={sp.get('site_quality')||''} onChange={e=>update('site_quality',e.target.value)}><option value="">Qualquer</option><option value="atualizado">Atualizado</option><option value="defasado">Defasado</option><option value="nao_avaliado">Não avaliado</option></select></div>
      <div className="field"><label>Campanha (nome exato)</label><input className="input" value={sp.get('campaign')||''} onChange={e=>update('campaign',e.target.value)}/></div>
      <div className="field"><label>WhatsApp</label><select className="select" value={sp.get('whatsapp')||''} onChange={e=>update('whatsapp',e.target.value)}><option value="">Todos</option><option value="1">Só celulares</option></select></div>
      <div className="field"><label>Dados demo</label><select className="select" value={sp.get('is_demo')||''} onChange={e=>update('is_demo',e.target.value)}><option value="">Todos</option><option value="1">Demo</option><option value="0">Reais</option></select></div>
      <div className="field"><label>Ordenar</label><select className="select" value={sp.get('sort')||''} onChange={e=>update('sort',e.target.value)}><option value="">Mais recentes</option><option value="score">Maior score</option></select></div>
    </div>
    <div className="radar-toolbar"><div className="row" style={{flexWrap:'wrap'}}><button className={`btn btn-sm ${ready?'btn-primary':''}`} aria-pressed={ready} onClick={toggleReady} title="Score 60 ou mais, só com cobertura completa, maiores notas primeiro">Prontas para abordar · 60+</button><button className={`btn btn-sm ${presenceReady?'btn-primary':''}`} aria-pressed={presenceReady} onClick={togglePresence}>Oportunidade de presença digital</button></div><strong>{q.isLoading?'Carregando resultados…':q.isError?'Resultados indisponíveis':`${q.data?.meta.total??0} resultados`}</strong></div>
    {activeFilters.length>0&&<div className="radar-active-filters" aria-label="Filtros ativos">{activeFilters.map(([key,value])=><button key={key} className="radar-filter-chip" onClick={()=>update(key,'')} aria-label={`Remover filtro ${filterNames[key]}: ${filterValue(key,value)}`}>{filterNames[key]}: {filterValue(key,value)} <span aria-hidden="true">×</span></button>)}</div>}
    {ready&&q.data&&q.data.data.length===0&&<p className="subtle">Nenhuma empresa com score completo ainda. Rode o diagnóstico (ou ative o diagnóstico automático na pesquisa) para completar a análise.</p>}{activeSearch&&<p className="subtle">Atualizando scores da pesquisa #{activeSearch.id} a cada 5 segundos…</p>}
    <div className="radar-results">{q.isLoading?<Skeleton/>:q.isError?<ErrorState error={q.error} retry={()=>q.refetch()}/>:<DataTable page={q.data} headers={['Empresa','Local','Segmento','Digital','Fonte','Status','Score']} onPage={p=>{const v=new URLSearchParams(sp);v.set('page',String(p));setSp(v)}} render={c=><tr key={c.id} className="radar-company-row" onClick={e=>{if((e.target as HTMLElement).closest('a,button,input,select,textarea'))return;navigate(`/${slug}/radar/${c.id}`,{state:{radarSearch:sp.toString()}})}}>
      <td><Link className="radar-company-name" to={`/${slug}/radar/${c.id}`} state={{radarSearch:sp.toString()}}>{c.name}</Link> <DemoBadge demo={c.is_demo}/> {c.do_not_contact&&<Badge tone="danger">Não contatar</Badge>} {c.whatsapp_likely&&<Badge tone="success">WhatsApp</Badge>}<br/><small className="subtle">{c.category||'—'}</small></td>
      <td>{c.city||'—'}{c.state?` · ${c.state}`:''}</td>
      <td>{c.segment?labelize(c.segment):'Sem segmento'} {c.segment_inferred&&<span title={inferredHint}><Badge>inferido</Badge></span>}</td>
      <td><DigitalSignals company={c}/></td>
      <td>{c.source||'Não informada'}</td>
      <td><Badge tone={statusTone(c.status)}>{labelize(c.status)}</Badge></td>
      <td>{c.latest_score?<div title="Score não é probabilidade de venda"><b>{c.latest_score.score}/100</b> <Badge tone={scoreTone(c.latest_score.band)}>{labelize(c.latest_score.band)}</Badge><br/><small className="subtle">cobertura {c.latest_score.coverage}%</small> {c.latest_score.incomplete&&<span title={partialHint}><Badge tone="warning">parcial</Badge></span>}</div>:<span className="subtle">Sem score</span>}</td>
    </tr>}/>}</div>
    {newCompany&&<Modal title="Nova empresa" onClose={()=>setNewCompany(false)}><form className="stack" onSubmit={e=>{e.preventDefault();saveCompany(new FormData(e.currentTarget))}}><div className="grid-2">{['name','category','website','phone','email','address','neighborhood','city','state','cnpj'].map(k=><div className="field" key={k}><label>{({name:'Nome *',category:'Categoria',website:'Site',phone:'Telefone',email:'E-mail',address:'Endereço',neighborhood:'Bairro',city:'Cidade',state:'UF',cnpj:'CNPJ'} as Record<string,string>)[k]}</label><input name={k} className="input" required={k==='name'} maxLength={k==='state'?2:undefined}/></div>)}</div><div className="field"><label>Segmento</label><select name="segment" className="select"><option value="">Não informado</option>{segments.map(s=><option key={s} value={s}>{labelize(s)}</option>)}</select></div><button className="btn btn-primary" disabled={busy}>Cadastrar empresa</button></form></Modal>}
    {blockedOpen&&<BlockedLeads slug={slug} onClose={()=>setBlockedOpen(false)}/>}
    {importOpen&&<Modal title="Importar empresas por CSV" onClose={()=>{setImportOpen(false);setImportResult(null)}}><p className="subtle">Colunas: name,category,segment,city,state,phone,email,website,address,cnpj.</p><form className="stack" onSubmit={e=>{e.preventDefault();const file=(e.currentTarget.elements.namedItem('file') as HTMLInputElement).files?.[0];if(file)importCsv(file)}}><input name="file" aria-label="Arquivo CSV" className="input" type="file" accept=".csv,.txt" required/><button className="btn btn-primary" disabled={busy}>Importar CSV</button></form>{importResult&&<div className="panel panel-pad" style={{marginTop:16}}><p>Criadas: {importResult.created} · Mescladas: {importResult.merged} · Revisar: {importResult.review} · Inválidas: {importResult.invalid}</p>{importResult.errors?.map((e,i)=><p key={i} className="field-error">Linha {e.line}: {e.message}</p>)}<Link className="btn" to={`/${slug}/searches?search_id=${importResult.search_id}`}>Ver resultados</Link></div>}</Modal>}
    {searchOpen&&<SearchModal slug={slug} close={()=>setSearchOpen(false)} onCreated={(id,autoAudit)=>{setActiveSearch({id,autoAudit,startedAt:Date.now()});qc.invalidateQueries({queryKey:['companies',slug]})}}/>}
  </>
}

type Estimate={estimated_credits:number;auto_audit_max_credits:number;available_credits:number;provider:{key:string;label:string;is_demo:boolean}}
function SearchModal({slug,close,onCreated}:{slug:string;close:()=>void;onCreated:(id:number,autoAudit:boolean)=>void}){
  const [form,setForm]=useState({city:'',state:'',category:'',custom_category:'',provider:'serpapi_maps',keyword:'',limit:'20',has_website:'0',has_whatsapp:'1',auto_audit:false})
  const [estimate,setEstimate]=useState<Estimate|null>(null)
  const [created,setCreated]=useState<Search|null>(null)
  const [busy,setBusy]=useState(false)
  const onError=useApiError(),qc=useQueryClient()
  const change=<K extends keyof typeof form>(key:K,value:(typeof form)[K])=>{setForm(v=>({...v,[key]:value}));setEstimate(null)}
  const body={city:form.city,state:form.state||undefined,category:(form.category==='outro'?form.custom_category:form.category)||undefined,provider:form.provider,keyword:form.keyword||undefined,limit:Number(form.limit),has_website:form.has_website===''?undefined:form.has_website==='1',has_whatsapp:form.has_whatsapp===''?undefined:form.has_whatsapp==='1',auto_audit:form.auto_audit}
  const estimateNow=async()=>{setBusy(true);try{setEstimate(await api<Estimate>(ws(slug,'/searches/estimate'),json('POST',body)))}catch(e){onError(e)}finally{setBusy(false)}}
  const start=async()=>{if(!estimate||estimate.estimated_credits>estimate.available_credits)return;setBusy(true);try{const s=await api<Search>(ws(slug,'/searches'),json('POST',body,{'Idempotency-Key':crypto.randomUUID()}));setCreated(s);onCreated(s.id,form.auto_audit);qc.invalidateQueries({queryKey:['searches',slug]})}catch(e){onError(e)}finally{setBusy(false)}}
  const poll=useQuery({queryKey:['search',slug,created?.id],queryFn:()=>api<Search>(ws(slug,`/searches/${created!.id}`)),enabled:!!created,refetchInterval:q=>['queued','running'].includes(q.state.data?.status||'queued')?2000:false})
  return <Modal title="Nova pesquisa" onClose={close}><div className="stack">{!created?<>
    <div className="grid-2">{(['city','state','keyword','limit'] as const).map(k=><div className="field" key={k}><label>{({city:'Cidade *',state:'UF',keyword:'Palavra-chave',limit:'Limite'} as Record<string,string>)[k]}</label><input className="input" type={k==='limit'?'number':'text'} min={k==='limit'?1:undefined} max={k==='limit'?50:undefined} maxLength={k==='state'?2:undefined} value={form[k]} onChange={e=>change(k,e.target.value)}/></div>)}</div>
    <div className="grid-2"><div className="field"><label>Categoria</label><select className="select" value={form.category} onChange={e=>change('category',e.target.value)}><option value="">Todas</option>{segments.map(s=><option key={s} value={s}>{labelize(s)}</option>)}<option value="outro">Outro (digitar)</option></select>{form.category==='outro'&&<input className="input" aria-label="Outra categoria" placeholder="Digite a categoria" maxLength={60} value={form.custom_category} onChange={e=>change('custom_category',e.target.value)}/>}</div><div className="field"><label>Fonte</label><select className="select" value={form.provider} onChange={e=>change('provider',e.target.value)}><option value="serpapi_maps">Google Maps (SerpApi) · dados reais</option><option value="demo">Demonstração</option></select></div></div>
    <div className="grid-2"><div className="field"><label>Site</label><select className="select" value={form.has_website} onChange={e=>change('has_website',e.target.value)}><option value="">Qualquer</option><option value="1">Com site</option><option value="0" disabled={form.auto_audit}>Sem site informado</option></select></div><div className="field"><label>WhatsApp</label><select className="select" value={form.has_whatsapp} onChange={e=>change('has_whatsapp',e.target.value)}><option value="1">Só celulares (provável WhatsApp)</option><option value="">Qualquer telefone</option></select></div></div>
    <label className="row" style={{flexWrap:'wrap'}}><input type="checkbox" role="switch" checked={form.auto_audit} onChange={e=>{setForm(v=>({...v,auto_audit:e.target.checked,has_website:e.target.checked&&v.has_website==='0'?'':v.has_website}));setEstimate(null)}}/>Diagnosticar automaticamente as empresas com site</label>
    <button className="btn" onClick={estimateNow} disabled={!form.city||busy}>{busy?'Calculando…':'Calcular custo'}</button>
    {estimate&&<div className="panel panel-pad stack"><div className="row between"><span>Pesquisa</span><b>{estimate.estimated_credits} créditos</b></div><div className="row between"><span>Teto do diagnóstico automático</span><b>{estimate.auto_audit_max_credits} créditos</b></div><div className="row between"><span>Total máximo</span><b>{estimate.estimated_credits+estimate.auto_audit_max_credits} créditos</b></div><p>Saldo disponível: {estimate.available_credits} créditos</p><p>Fonte: {estimate.provider.label} {estimate.provider.is_demo&&<Badge tone="warning">DEMO</Badge>}</p>{form.auto_audit&&<p className="subtle">O diagnóstico só roda enquanto houver saldo.</p>}{estimate.estimated_credits>estimate.available_credits&&<p className="field-error">Saldo insuficiente para iniciar a pesquisa.</p>}<button className="btn btn-primary" disabled={busy||estimate.estimated_credits>estimate.available_credits} onClick={start}>Confirmar pesquisa</button></div>}
  </>:<div className="panel panel-pad stack"><h3>Pesquisa #{created.id}</h3>{poll.isError?<ErrorState error={poll.error} retry={()=>poll.refetch()}/>:<><p>Status: <Badge tone={statusTone(poll.data?.status||created.status)}>{labelize(poll.data?.status||created.status)}</Badge></p>{['queued','running'].includes(poll.data?.status||created.status)&&<p className="subtle">Aguardando processamento. Atualização a cada 2 segundos…</p>}{poll.data?.error&&<p className="field-error">{poll.data.error}</p>}{poll.data?.status==='succeeded'&&<Link className="btn btn-primary" to={`/${slug}/searches?search_id=${created.id}`} onClick={close}>Ver resultados</Link>}</>}</div>}</div></Modal>
}

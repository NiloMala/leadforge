import {useState} from 'react'
import {Link,useSearchParams} from 'react-router-dom'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {api,json,params,ws} from '../../lib/api'
import {labelize} from '../../lib/modules'
import type {Page,Search,SearchResult,Workspace} from '../../lib/types'
import {Badge,ConfirmDialog,DataTable,DemoBadge,EmptyState,ErrorState,Skeleton,useApiError,useToast} from '../../components/ui'

const tone=(status:string)=>status==='succeeded'||status==='created'||status==='merged'?'success':status==='failed'?'danger':status==='review'||status==='running'?'warning':'neutral'

export function SearchesPage({slug,workspace}:{slug:string;workspace:Workspace}){
  const [sp,setSp]=useSearchParams()
  const [review,setReview]=useState<SearchResult|null>(null)
  const [busy,setBusy]=useState(false)
  const onError=useApiError(),toast=useToast(),qc=useQueryClient()
  const selected=Number(sp.get('search_id'))||null
  const page=Number(sp.get('page'))||1
  const resultPage=Number(sp.get('result_page'))||1
  const outcome=sp.get('outcome')||''
  const setParam=(name:string,value:string)=>{const next=new URLSearchParams(sp);if(value)next.set(name,value);else next.delete(name);if(name==='search_id'||name==='outcome')next.delete('result_page');setSp(next)}
  const list=useQuery({queryKey:['searches',slug,page],queryFn:()=>api<Page<Search>>(ws(slug,`/searches?${params({page,per_page:25})}`))})
  const detail=useQuery({queryKey:['search',slug,selected],queryFn:()=>api<Search>(ws(slug,`/searches/${selected}`)),enabled:!!selected,refetchInterval:q=>['queued','running'].includes(q.state.data?.status||'')?2000:false})
  const results=useQuery({queryKey:['results',slug,selected,outcome,resultPage],queryFn:()=>api<Page<SearchResult>>(ws(slug,`/searches/${selected}/results?${params({outcome,page:resultPage,per_page:25})}`)),enabled:!!selected&&detail.data?.status==='succeeded'})
  const resolve=async(action:'merge'|'create')=>{if(!review||!selected)return;setBusy(true);try{await api(ws(slug,`/searches/${selected}/results/${review.id}/resolve`),json('POST',{action}));toast('Duplicidade resolvida.');setReview(null);qc.invalidateQueries({queryKey:['results',slug,selected]});qc.invalidateQueries({queryKey:['search',slug,selected]})}catch(e){onError(e)}finally{setBusy(false)}}
  return <>
    <div className="page-heading"><div><h1>Pesquisas</h1><p className="subtle">Execuções e resultados do radar.</p></div><Link className="btn" to={`/${slug}/radar`}>Voltar ao radar</Link></div>
    {list.isLoading?<Skeleton/>:list.isError?<ErrorState error={list.error} retry={()=>list.refetch()}/>:<DataTable page={list.data} headers={['Pesquisa','Fonte','Status','Resultados','Créditos','']} onPage={p=>setParam('page',String(p))} render={search=><tr key={search.id}><td>#{search.id} · {String(search.filters?.city||search.filters?.filename||'—')}</td><td>{search.provider}</td><td><Badge tone={tone(search.status)}>{labelize(search.status)}</Badge></td><td>{search.results_count??'—'}</td><td>{search.charged_credits??search.estimated_credits??'—'}</td><td><button className="btn btn-sm" onClick={()=>setParam('search_id',String(search.id))}>Resultados</button></td></tr>}/>}
    {selected!==null&&<aside className="drawer" role="dialog" aria-modal="true" aria-label={`Resultados da pesquisa ${selected}`}><div className="row between"><h2>Pesquisa #{selected}</h2><button className="btn btn-sm" onClick={()=>setParam('search_id','')}>Fechar</button></div>
      {detail.isLoading?<Skeleton/>:detail.isError?<ErrorState error={detail.error} retry={()=>detail.refetch()}/>:detail.data&&<div className="stack"><p>Status: <Badge tone={tone(detail.data.status)}>{labelize(detail.data.status)}</Badge></p><p>Estimativa: {detail.data.estimated_credits??'—'} créditos · Cobrado: {detail.data.charged_credits??'—'}</p>{detail.data.error&&<p className="field-error">{detail.data.error}</p>}{['queued','running'].includes(detail.data.status)&&<p className="subtle">Atualizando a cada 2 segundos…</p>}
        {detail.data.status==='succeeded'&&<><div className="field"><label>Resultado</label><select className="select" value={outcome} onChange={e=>setParam('outcome',e.target.value)}><option value="">Todos</option><option value="created">Criados</option><option value="merged">Mesclados</option><option value="review">Revisar</option><option value="blocked">Bloqueados</option></select></div>
          {results.isLoading?<Skeleton/>:results.isError?<ErrorState error={results.error} retry={()=>results.refetch()}/>:results.data?.data.length?results.data.data.map(result=>{const found=result.payload?.row as Record<string,unknown>|undefined;return <div className="panel panel-pad" key={result.id}><div className="row between"><b>{result.company?<Link to={`/${slug}/radar/${result.company.id}`}>{result.company.name}</Link>:String(found?.name||'Resultado')}</b><span className="row"><DemoBadge demo={result.company?.is_demo||Boolean(result.payload?.is_demo)}/><Badge tone={tone(result.outcome)}>{labelize(result.outcome)}</Badge></span></div>{result.outcome==='review'&&<><p className="subtle">Possível duplicidade: {result.match_company?<Link to={`/${slug}/radar/${result.match_company.id}`}>{result.match_company.name}</Link>:'—'} <DemoBadge demo={result.match_company?.is_demo}/></p>{workspace.permissions.includes('companies.manage')&&<button className="btn btn-sm" onClick={()=>setReview(result)}>Comparar e resolver</button>}</>}</div>}):<EmptyState text="Nenhum resultado neste filtro."/>}
          {results.data&&results.data.meta.last_page>1&&<div className="row between"><span className="subtle">Página {results.data.meta.current_page} de {results.data.meta.last_page} · {results.data.meta.total} resultados</span><div className="row"><button className="btn btn-sm" disabled={resultPage<=1} onClick={()=>setParam('result_page',String(resultPage-1))}>Anterior</button><button className="btn btn-sm" disabled={resultPage>=results.data.meta.last_page} onClick={()=>setParam('result_page',String(resultPage+1))}>Próxima</button></div></div>}
        </>}
      </div>}
    </aside>}
    {review&&<ConfirmDialog title="Resolver duplicidade" onClose={()=>setReview(null)} confirm={()=>resolve('merge')} working={busy}><div className="grid-2"><div><b>Encontrada</b><p>{String((review.payload?.row as Record<string,unknown>)?.name||'—')}</p><p>{String((review.payload?.row as Record<string,unknown>)?.website||'—')}</p></div><div><b>Cadastrada</b><p>{review.match_company?.name||'—'}</p><p>{review.match_company?.website||'—'}</p></div></div><p>Confirmar mesclagem com a empresa cadastrada?</p><button className="btn" disabled={busy} onClick={()=>resolve('create')}>Criar como nova empresa</button></ConfirmDialog>}
  </>
}

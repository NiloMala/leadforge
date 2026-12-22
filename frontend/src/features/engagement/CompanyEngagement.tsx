import {useQuery} from '@tanstack/react-query'
import {api,ws} from '../../lib/api'
import type {Engagement} from '../../lib/types'
import {Badge,ErrorState,Skeleton} from '../../components/ui'
import {duration,lastSeen} from './format'

export function CompanyEngagement({slug,companyId,canView}:{slug:string;companyId:number;canView:boolean}){
  const query=useQuery({queryKey:['engagement',slug,companyId],queryFn:()=>api<{data:Engagement[]}>(ws(slug,`/companies/${companyId}/engagement`)),enabled:canView,refetchInterval:()=>document.visibilityState==='visible'?30000:false})
  if(!canView)return null
  return <section className="panel panel-pad"><h3>Atividade do cliente</h3>
    {query.isLoading?<Skeleton/>:query.isError?<ErrorState error={query.error} retry={()=>query.refetch()}/>:query.data?.data.length?query.data.data.map(item=><div className="list-row" key={item.showcase_id}>
      <div className="row between" style={{flexWrap:'wrap'}}><b>{item.product.name}</b>{item.hot&&<Badge tone="warning">Quente</Badge>}</div>
      {item.views_count?<p style={{margin:'8px 0'}}>Abriu {item.views_count} {item.views_count===1?'vez':'vezes'} · {duration(item.total_seconds)} no total · rolou até {item.max_scroll}% ·{item.video_authorized_at&&<> {item.video_plays?`assistiu ${duration(item.video_seconds||0)} do vídeo`:'vídeo enviado, ainda não assistiu'} ·</>} clicou em {item.cta_clicks} {item.cta_clicks===1?'botão':'botões'} · última visita {lastSeen(item.last_viewed_at)}</p>:<p className="subtle" style={{margin:'8px 0'}}>Ainda não abriu</p>}
      <a href={item.url} target="_blank" rel="noopener noreferrer" className="btn btn-sm">Abrir apresentação</a>
    </div>):<p className="subtle">Nenhuma apresentação criada para esta empresa.</p>}
  </section>
}

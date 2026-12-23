import {useState,type ReactNode} from 'react'
import {Link} from 'react-router-dom'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {api,date,json,ws} from '../../lib/api'
import {labelize} from '../../lib/modules'
import type {Workspace} from '../../lib/types'
import {Badge,ErrorState,Skeleton,useApiError,useToast} from '../../components/ui'
import './today.css'

type Item={type:'hot'|'followup'|'new';company:{id:number;name:string;city:string|null;segment:string|null;phone:string|null;score:number|null};message:string;whatsapp_url:string|null;instagram_dm_url:string|null;task_id?:number;step?:number|null;due_at?:string|null;product?:string;showcase?:{views_count:number;total_seconds:number;video_seconds:number;last_viewed_at:string|null}|null}
type Queue={hot:Item[];followups:Item[];new:Item[];progress:{goal:number;contacted_today:number;messages_today:number;replied_today:number}}
const steps=['','Enviar o diagnóstico','Oferecer o vídeo','Oferecer ajuda ou demonstração','Encerrar com gentileza']
const time=(s:number)=>s>=60?`${Math.floor(s/60)} min`:`${s} s`
const tomorrow=()=>{const d=new Date();d.setDate(d.getDate()+1);d.setHours(9,0,0,0);return d.toISOString()}

function reason(i:Item){
  if(i.type==='hot'){const s=i.showcase;return s?`Abriu a apresentação ${s.views_count===1?'1 vez':`${s.views_count} vezes`}${s.total_seconds?`, ficou ${time(s.total_seconds)}`:''}${s.video_seconds?`, viu ${time(s.video_seconds)} do vídeo`:''}. Última visita: ${date(s.last_viewed_at)}`:'Abriu a apresentação'}
  if(i.type==='followup')return `${steps[i.step||0]||'Follow-up'} · previsto para ${date(i.due_at)}`
  return `Primeiro contato · oferecer ${i.product}`
}

function QueueCard({slug,item,can,canManage,onDone}:{slug:string;item:Item;can:boolean;canManage:boolean;onDone:()=>Promise<unknown>}){
  const [text,setText]=useState(item.message),[editing,setEditing]=useState(false),[opened,setOpened]=useState<'whatsapp'|'instagram'|'telefone'|null>(null),[busy,setBusy]=useState(false)
  const toast=useToast(),onError=useApiError(),c=item.company
  const whats=item.whatsapp_url?.replace(/\?text=.*$/,`?text=${encodeURIComponent(text)}`)
  const act=async(run:()=>Promise<unknown>,done:string)=>{setBusy(true);try{await run();toast(done);await onDone()}catch(e){onError(e)}finally{setBusy(false)}}
  const sent=()=>act(()=>item.type==='new'?api(ws(slug,`/companies/${c.id}/contacted`),json('POST',{channel:opened||(item.whatsapp_url?'whatsapp':item.instagram_dm_url?'instagram':'telefone')})):api(ws(slug,`/tasks/${item.task_id}`),json('PATCH',{completed:true})),item.type==='new'?'Contato registrado. Follow-ups agendados.':'Mensagem registrada.')
  const copy=async()=>{try{await navigator.clipboard.writeText(text);toast('Mensagem copiada.')}catch{toast('Não foi possível copiar.',true)}}
  return <article className="today-card">
    <div className="today-head"><div><Link className="today-name" to={`/${slug}/radar/${c.id}`}>{c.name}</Link><div className="subtle">{[c.city,c.segment&&labelize(c.segment)].filter(Boolean).join(' · ')}</div></div>{c.score!==null&&<Badge tone={c.score>=70?'success':'neutral'}>Score {c.score}</Badge>}</div>
    <p className="today-reason">{reason(item)}</p>
    {editing?<textarea className="textarea" rows={7} aria-label={`Mensagem para ${c.name}`} value={text} onChange={e=>setText(e.target.value)}/>:<p className="today-message">{text}</p>}
    <div className="row today-actions">
      {whats&&<a className={`btn btn-sm ${opened?'':'btn-primary'}`} href={whats} target="_blank" rel="noopener noreferrer" onClick={()=>setOpened('whatsapp')}>Abrir WhatsApp</a>}
      {item.instagram_dm_url&&<a className={`btn btn-sm ${whats||opened?'':'btn-primary'}`} href={item.instagram_dm_url} target="_blank" rel="noopener noreferrer" title="O Instagram não aceita texto pronto: a mensagem é copiada para você colar" onClick={()=>{setOpened('instagram');copy()}}>Copiar e abrir Instagram</a>}
      {!whats&&c.phone&&<a className={`btn btn-sm ${item.instagram_dm_url||opened?'':'btn-primary'}`} href={`tel:+55${c.phone}`} onClick={()=>setOpened('telefone')}>Ligar {c.phone}</a>}
      <button className="btn btn-sm" onClick={copy}>Copiar</button>
      <button className="btn btn-sm" onClick={()=>setEditing(!editing)}>{editing?'Pronto':'Editar'}</button>
    </div>
    {can&&<div className="row today-actions today-result">
      <button className={`btn btn-sm ${opened?'btn-primary':''}`} disabled={busy} onClick={sent}>Já enviei</button>
      <button className="btn btn-sm" disabled={busy} onClick={()=>act(()=>api(ws(slug,`/companies/${c.id}/replied`),json('POST',{})),'Resposta registrada. Follow-ups encerrados.')}>Cliente respondeu</button>
      {item.type==='followup'&&<button className="btn btn-sm" disabled={busy} onClick={()=>act(()=>api(ws(slug,`/tasks/${item.task_id}`),json('PATCH',{due_at:tomorrow()})),'Adiado para amanhã.')}>Adiar para amanhã</button>}
      {item.type==='new'&&canManage&&<button className="btn btn-sm" disabled={busy} onClick={()=>act(()=>api(ws(slug,`/companies/${c.id}`),json('PATCH',{status:'disqualified'})),'Lead desqualificado.')}>Desqualificar</button>}
    </div>}
  </article>
}

function QueueSection({title,hint,items,empty,children}:{title:string;hint:string;items:Item[];empty:string;children:(i:Item)=>ReactNode}){
  return <section className="stack"><div><h2 className="today-title">{title} <span className="subtle">{items.length}</span></h2><p className="subtle today-hint">{hint}</p></div>{items.length?<div className="today-grid">{items.map(children)}</div>:<p className="today-empty">{empty}</p>}</section>
}

export function TodayPage({slug,workspace}:{slug:string;workspace:Workspace}){
  const [goal,setGoal]=useState(10),qc=useQueryClient()
  const q=useQuery({queryKey:['today',slug,goal],queryFn:()=>api<Queue>(ws(slug,`/today?goal=${goal}`)),placeholderData:previous=>previous})
  const can=workspace.permissions.includes('crm.manage'),canManage=workspace.permissions.includes('companies.manage')
  const refresh=()=>Promise.all(['today','tasks','company','companies','opportunities','funnel'].map(k=>qc.invalidateQueries({queryKey:[k,slug]})))
  const card=(i:Item)=><QueueCard key={`${i.type}-${i.task_id||i.company.id}`} slug={slug} item={i} can={can} canManage={canManage} onDone={refresh}/>
  const p=q.data?.progress,reached=!!p&&p.contacted_today>=goal
  return <div className="stack today-page">
    <div className="page-heading"><div><h1>Abordar hoje</h1><p className="subtle">Comece de cima para baixo. Abra a conversa, envie a mensagem e clique em “Já enviei”.</p></div></div>
    {q.isLoading?<Skeleton/>:q.isError?<ErrorState error={q.error} retry={()=>q.refetch()}/>:q.data&&p&&<>
      <div className="panel panel-pad today-progress"><div><b>{p.contacted_today} de {goal}</b> primeiros contatos hoje<progress max={goal} value={Math.min(p.contacted_today,goal)} aria-label="Primeiros contatos feitos hoje"/></div><span>{p.messages_today} {p.messages_today===1?'follow-up concluído':'follow-ups concluídos'}</span><span>{p.replied_today} {p.replied_today===1?'resposta':'respostas'}</span></div>
      <QueueSection title="Leads quentes" hint="Abriram a apresentação e ainda não responderam. Fale com eles primeiro." items={q.data.hot} empty="Ninguém abriu a apresentação sem responder.">{card}</QueueSection>
      <QueueSection title="Follow-ups de hoje" hint="Previstos para hoje ou atrasados, no máximo um por empresa por dia." items={q.data.followups} empty="Nenhum follow-up para hoje.">{card}</QueueSection>
      <QueueSection title="Novos contatos" hint="Os melhores leads com quem você ainda não falou." items={q.data.new} empty={reached?'Meta de hoje cumprida.':'Nenhum lead novo pronto para abordar. Faça uma pesquisa no Radar ou defina o segmento dos leads que já tem.'}>{card}</QueueSection>
      {goal<50&&(reached||q.data.new.length+p.contacted_today>=goal)&&<div><button className="btn" onClick={()=>setGoal(Math.min(50,goal+10))}>Mostrar mais 10 leads</button></div>}
    </>}
  </div>
}

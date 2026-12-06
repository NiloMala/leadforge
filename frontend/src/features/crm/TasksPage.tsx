import {useState} from 'react'
import {useQuery,useQueryClient} from '@tanstack/react-query'
import {useSearchParams} from 'react-router-dom'
import {api,ApiError,date,day,json,params,ws} from '../../lib/api'
import type {Member,Page,Task,Workspace} from '../../lib/types'
import {Badge,DataTable,EmptyState,ErrorState,Modal,Skeleton,useApiError,useToast} from '../../components/ui'

type TaskForm={title:string;due_at:string;assigned_to:string;opportunity_id:string;company_id:string}
const toLocal=(iso?:string|null)=>{if(!iso)return '';const d=new Date(iso);const local=new Date(d.getTime()-d.getTimezoneOffset()*60000);return local.toISOString().slice(0,16)}
const initial=(task?:Task|null,opportunityId=''):TaskForm=>({title:task?.title||'',due_at:toLocal(task?.due_at),assigned_to:'',opportunity_id:task?.opportunity_id?String(task.opportunity_id):opportunityId,company_id:task?.company_id?String(task.company_id):''})

export function TasksPage({slug,workspace}:{slug:string;workspace:Workspace}){
  const [sp,setSp]=useSearchParams()
  const [view,setView]=useState<'agenda'|'table'>('agenda')
  const [editing,setEditing]=useState<Task|null|undefined>()
  const [form,setForm]=useState<TaskForm>(()=>initial())
  const [errors,setErrors]=useState<Record<string,string[]>>({})
  const [busy,setBusy]=useState(false)
  const qc=useQueryClient(),toast=useToast(),onError=useApiError()
  const can=workspace.permissions.includes('crm.manage')
  const q=useQuery({queryKey:['tasks',slug,sp.toString()],queryFn:()=>api<Page<Task>>(ws(slug,`/tasks?${params({...Object.fromEntries(sp),per_page:25})}`))})
  const members=useQuery({queryKey:['members',slug],queryFn:()=>api<{data:Member[]}>(ws(slug,'/members'))})
  const update=(k:string,v:string)=>{const p=new URLSearchParams(sp);if(v)p.set(k,v);else p.delete(k);if(k!=='page')p.delete('page');setSp(p)}
  const open=(task:Task|null)=>{setEditing(task);setForm(initial(task,sp.get('opportunity_id')||''));setErrors({})}
  const close=()=>setEditing(undefined)
  const save=async()=>{setBusy(true);setErrors({});try{const body={title:form.title.trim(),due_at:form.due_at?new Date(form.due_at).toISOString():null,...(editing?{}:{assigned_to:form.assigned_to?Number(form.assigned_to):undefined,opportunity_id:form.opportunity_id?Number(form.opportunity_id):undefined,company_id:form.company_id?Number(form.company_id):undefined})};await api(ws(slug,editing?`/tasks/${editing.id}`:'/tasks'),json(editing?'PATCH':'POST',body));toast(editing?'Tarefa atualizada.':'Tarefa criada.');close();qc.invalidateQueries({queryKey:['tasks',slug]})}catch(e){if(e instanceof ApiError&&e.status===422)setErrors(e.fieldErrors);else onError(e)}finally{setBusy(false)}}
  const toggle=async(t:Task)=>{setBusy(true);try{await api(ws(slug,`/tasks/${t.id}`),json('PATCH',{completed:!t.completed_at}));toast('Tarefa atualizada.');qc.invalidateQueries({queryKey:['tasks',slug]})}catch(e){onError(e)}finally{setBusy(false)}}
  const tasks=q.data?.data||[]
  const groups=tasks.reduce<Record<string,Task[]>>((acc,t)=>{const key=t.due_at?day(t.due_at):'Sem prazo';(acc[key]??=[]).push(t);return acc},{})
  const actions=(t:Task)=><div className="row">{can&&<><button className="btn btn-sm" onClick={()=>open(t)}>Editar</button><button className="btn btn-sm" disabled={busy} onClick={()=>toggle(t)}>{t.completed_at?'Reabrir':'Concluir'}</button></>}</div>
  return <>
    <div className="page-heading"><div><h1>Tarefas</h1><p className="subtle">Prazos e ações do CRM.</p></div>{can&&<button className="btn btn-primary" onClick={()=>open(null)}>Nova tarefa</button>}</div>
    <div className="filters">
      <div className="field"><label>Situação</label><select className="select" value={sp.get('completed')||''} onChange={e=>update('completed',e.target.value)}><option value="">Todas</option><option value="0">Pendentes</option><option value="1">Concluídas</option></select></div>
      <div className="field"><label>Prazo</label><select className="select" value={sp.get('overdue')||''} onChange={e=>update('overdue',e.target.value)}><option value="">Todos</option><option value="1">Vencidas</option></select></div>
      <div className="field"><label>Oportunidade (ID)</label><input className="input" type="number" value={sp.get('opportunity_id')||''} onChange={e=>update('opportunity_id',e.target.value)}/></div>
      <div className="field"><label>Responsável</label><select className="select" value={sp.get('assigned_to')||''} onChange={e=>update('assigned_to',e.target.value)}><option value="">Todos</option>{members.data?.data.map(m=><option key={m.id} value={m.id}>{m.name}</option>)}</select></div>
      <div className="row"><button className={`btn ${view==='agenda'?'btn-primary':''}`} onClick={()=>setView('agenda')}>Agenda</button><button className={`btn ${view==='table'?'btn-primary':''}`} onClick={()=>setView('table')}>Tabela</button></div>
    </div>
    {q.isLoading?<Skeleton/>:q.isError?<ErrorState error={q.error} retry={()=>q.refetch()}/>:view==='table'?
      <DataTable page={q.data} headers={['Tarefa','Prazo','Oportunidade','Responsável','Situação','']} onPage={p=>update('page',String(p))} render={t=><tr key={t.id}><td><b>{t.title}</b></td><td>{date(t.due_at)}</td><td>{t.opportunity?.title||'—'}</td><td>{t.assignee?.name||'—'}</td><td><Badge tone={t.completed_at?'success':'warning'}>{t.completed_at?'Concluída':'Pendente'}</Badge></td><td>{actions(t)}</td></tr>}/>
      :<div className="panel panel-pad">{tasks.length?Object.entries(groups).map(([dayLabel,items])=><section key={dayLabel}><h2>{dayLabel}</h2>{items.map(t=><div className="list-row row between" key={t.id}><div><b>{t.title}</b><br/><small className="subtle">{date(t.due_at)} · {t.opportunity?.title||'Tarefa geral'} · {t.assignee?.name||'Sem responsável'}</small></div><div className="row"><Badge tone={t.completed_at?'success':'warning'}>{t.completed_at?'Concluída':'Pendente'}</Badge>{actions(t)}</div></div>)}</section>):<EmptyState text="Nenhuma tarefa encontrada."/>}{q.data&&q.data.meta.last_page>1&&<div className="row" style={{justifyContent:'flex-end',marginTop:14}}><button className="btn btn-sm" disabled={q.data.meta.current_page<=1} onClick={()=>update('page',String(q.data!.meta.current_page-1))}>Anterior</button><button className="btn btn-sm" disabled={q.data.meta.current_page>=q.data.meta.last_page} onClick={()=>update('page',String(q.data!.meta.current_page+1))}>Próxima</button></div>}</div>}
    {editing!==undefined&&<Modal title={editing?'Editar tarefa':'Nova tarefa'} onClose={close}><form className="stack" onSubmit={e=>{e.preventDefault();save()}}><div className="field"><label>Título *</label><input className="input" maxLength={190} value={form.title} onChange={e=>setForm(v=>({...v,title:e.target.value}))} required/>{errors.title?.map((e,i)=><span className="field-error" key={i}>{e}</span>)}</div><div className="field"><label>Prazo</label><input className="input" type="datetime-local" value={form.due_at} onChange={e=>setForm(v=>({...v,due_at:e.target.value}))}/>{errors.due_at?.map((e,i)=><span className="field-error" key={i}>{e}</span>)}</div>{!editing&&<div className="grid-2"><div className="field"><label>Responsável</label><select className="select" value={form.assigned_to} onChange={e=>setForm(v=>({...v,assigned_to:e.target.value}))}><option value="">Usuário atual</option>{members.data?.data.map(m=><option key={m.id} value={m.id}>{m.name}</option>)}</select>{errors.assigned_to?.map((e,i)=><span className="field-error" key={i}>{e}</span>)}</div><div className="field"><label>Oportunidade (ID)</label><input className="input" type="number" min="1" value={form.opportunity_id} onChange={e=>setForm(v=>({...v,opportunity_id:e.target.value}))}/>{errors.opportunity_id?.map((e,i)=><span className="field-error" key={i}>{e}</span>)}</div><div className="field"><label>Empresa (ID)</label><input className="input" type="number" min="1" value={form.company_id} onChange={e=>setForm(v=>({...v,company_id:e.target.value}))}/>{errors.company_id?.map((e,i)=><span className="field-error" key={i}>{e}</span>)}</div></div>}<button className="btn btn-primary" disabled={busy||!form.title.trim()}>{editing?'Salvar tarefa':'Criar tarefa'}</button></form></Modal>}
  </>
}

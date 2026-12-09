import {useEffect,useState} from 'react'
import {Link} from 'react-router-dom'
import {useQuery} from '@tanstack/react-query'
import {api,ApiError,date,json,money,ws} from '../../lib/api'
import {labelize} from '../../lib/modules'
import type {Company,Member,Opportunity,Page,Product} from '../../lib/types'
import {Badge,ConfirmDialog,DemoBadge,ErrorState,Modal,useApiError,useToast} from '../../components/ui'
import type {Proposal} from '../sales/types'
import {proposalLabels,statusTone} from '../sales/types'

type FormValues={company_id:number;product_id:string;owner_id:string;title:string;estimated_value_cents:string;probability:string;expected_close_date:string;next_action:string;source:string}
const fields=(item?:Opportunity,companyId?:number,productId?:number):FormValues=>({company_id:companyId||item?.company_id||0,product_id:String(productId||item?.product_id||''),owner_id:String(item?.owner?.id||''),title:item?.title||'',estimated_value_cents:item?.estimated_value_cents==null?'':String(item.estimated_value_cents),probability:item?.probability==null?'':String(item.probability),expected_close_date:item?.expected_close_date?.slice(0,10)||'',next_action:item?.next_action||'',source:item?.source||''})
const payload=(v:FormValues,creating:boolean)=>({...(creating?{company_id:v.company_id}:{}),product_id:v.product_id?Number(v.product_id):null,owner_id:v.owner_id?Number(v.owner_id):null,title:v.title.trim(),estimated_value_cents:v.estimated_value_cents===''?null:Number(v.estimated_value_cents),probability:v.probability===''?null:Number(v.probability),expected_close_date:v.expected_close_date||null,next_action:v.next_action||null,source:v.source||null})
function FormFields({values,setValues,errors,creating,companies,products,members}:{values:FormValues;setValues:(v:FormValues)=>void;errors:Record<string,string[]>;creating:boolean;companies?:Company[];products?:Product[];members?:Member[]}){
  const update=(key:keyof FormValues,value:string)=>setValues({...values,[key]:key==='company_id'?Number(value):value})
  const field=(key:keyof FormValues,label:string,child:React.ReactNode)=><div className="field"><label>{label}</label>{child}{errors[key]?.map((e,i)=><span className="field-error" key={i}>{e}</span>)}</div>
  return <>
    {creating&&field('company_id','Empresa *',<select className="select" value={values.company_id} onChange={e=>update('company_id',e.target.value)} required><option value="0">Selecione</option>{companies?.map(c=><option key={c.id} value={c.id}>{c.name}</option>)}{values.company_id>0&&!companies?.some(c=>c.id===values.company_id)&&<option value={values.company_id}>Empresa #{values.company_id}</option>}</select>)}
    <div className="grid-2">{field('product_id','Produto',<select className="select" value={values.product_id} onChange={e=>update('product_id',e.target.value)}><option value="">Sem produto</option>{products?.map(p=><option key={p.id} value={p.id}>{p.name}</option>)}{values.product_id&&!products?.some(p=>String(p.id)===values.product_id)&&<option value={values.product_id}>Produto #{values.product_id}</option>}</select>)}{field('owner_id','Responsável',<select className="select" value={values.owner_id} onChange={e=>update('owner_id',e.target.value)}><option value="">Sem responsável</option>{members?.map(m=><option key={m.id} value={m.id}>{m.name}</option>)}</select>)}</div>
    {field('title','Título *',<input className="input" maxLength={190} required value={values.title} onChange={e=>update('title',e.target.value)}/>)}
    <div className="grid-2">{field('estimated_value_cents','Valor estimado (centavos)',<input className="input" type="number" min="0" value={values.estimated_value_cents} onChange={e=>update('estimated_value_cents',e.target.value)}/>)}{field('probability','Probabilidade (%)',<input className="input" type="number" min="0" max="100" value={values.probability} onChange={e=>update('probability',e.target.value)}/>)}{field('expected_close_date','Fechamento previsto',<input className="input" type="date" value={values.expected_close_date} onChange={e=>update('expected_close_date',e.target.value)}/>)}{field('source','Origem',<input className="input" maxLength={40} value={values.source} onChange={e=>update('source',e.target.value)}/>)}</div>
    {field('next_action','Próxima ação',<input className="input" maxLength={190} value={values.next_action} onChange={e=>update('next_action',e.target.value)}/>)}
  </>
}

export function OpportunityForm({slug,close,initialCompany,initialProduct,onCreated}:{slug:string;close:()=>void;initialCompany?:number;initialProduct?:number;onCreated:(id:number)=>void}){
  const [values,setValues]=useState(()=>fields(undefined,initialCompany,initialProduct))
  const [errors,setErrors]=useState<Record<string,string[]>>({})
  const [confirmDuplicate,setConfirmDuplicate]=useState(false)
  const [busy,setBusy]=useState(false)
  const onError=useApiError()
  const companies=useQuery({queryKey:['company-options',slug],queryFn:()=>api<Page<Company>>(ws(slug,'/companies?per_page=100'))})
  const products=useQuery({queryKey:['product-options',slug],queryFn:()=>api<Page<Product>>(ws(slug,'/catalog/products?available=1&per_page=100'))})
  const members=useQuery({queryKey:['members',slug],queryFn:()=>api<{data:Member[]}>(ws(slug,'/members'))})
  const submit=async(confirmed=false)=>{setBusy(true);setErrors({});try{const created=await api<Opportunity>(ws(slug,'/opportunities'),json('POST',{...payload(values,true),confirm_duplicate:confirmed}));onCreated(created.id)}catch(e){if(e instanceof ApiError&&e.status===409&&e.payload.code==='duplicate_open_opportunity')setConfirmDuplicate(true);else if(e instanceof ApiError&&e.status===422)setErrors(e.fieldErrors);else onError(e)}finally{setBusy(false)}}
  return <><Modal title="Nova oportunidade" onClose={close}><form className="stack" onSubmit={e=>{e.preventDefault();submit()}}><FormFields values={values} setValues={setValues} errors={errors} creating companies={companies.data?.data} products={products.data?.data} members={members.data?.data}/><button className="btn btn-primary" disabled={busy||!values.company_id||!values.title.trim()}>Criar oportunidade</button></form></Modal>{confirmDuplicate&&<ConfirmDialog title="Oportunidade aberta semelhante" onClose={()=>setConfirmDuplicate(false)} confirm={()=>{setConfirmDuplicate(false);submit(true)}} working={busy}>Já existe uma oportunidade aberta para esta empresa e produto. Criar outra?</ConfirmDialog>}</>
}

export function OpportunityDetail({slug,item,can,canViewProposals,canManageProposals,refresh}:{slug:string;item:Opportunity;can:boolean;canViewProposals:boolean;canManageProposals:boolean;close:()=>void;refresh:()=>void}){
  const [note,setNote]=useState(''),[busy,setBusy]=useState(false),[edit,setEdit]=useState(false)
  const [values,setValues]=useState(()=>fields(item))
  const [errors,setErrors]=useState<Record<string,string[]>>({})
  const products=useQuery({queryKey:['product-options',slug],queryFn:()=>api<Page<Product>>(ws(slug,'/catalog/products?per_page=100')),enabled:edit})
  const members=useQuery({queryKey:['members',slug],queryFn:()=>api<{data:Member[]}>(ws(slug,'/members')),enabled:edit})
  const proposals=useQuery({queryKey:['opportunity-proposals',slug,item.id],queryFn:()=>api<Page<Proposal>>(ws(slug,`/proposals?opportunity_id=${item.id}`)),enabled:canViewProposals})
  const onError=useApiError(),toast=useToast()
  useEffect(()=>{if(!edit)setValues(fields(item))},[item,edit])
  const save=async()=>{setBusy(true);setErrors({});try{await api(ws(slug,`/opportunities/${item.id}`),json('PATCH',payload(values,false)));toast('Oportunidade atualizada.');setEdit(false);refresh()}catch(e){if(e instanceof ApiError&&e.status===422)setErrors(e.fieldErrors);else onError(e)}finally{setBusy(false)}}
  const addNote=async()=>{setBusy(true);try{await api(ws(slug,`/opportunities/${item.id}/notes`),json('POST',{body:note}));toast('Nota adicionada.');setNote('');refresh()}catch(e){onError(e)}finally{setBusy(false)}}
  return <div className="stack"><div><h1>{item.title} <DemoBadge demo={item.company?.is_demo}/></h1><p className="subtle">{item.company?.name} · {item.stage?.name}</p></div>
    <div className="panel panel-pad stack"><div>Produto: {item.product?.name||'—'}</div><div>Responsável: {item.owner?.name||'—'}</div><div>Valor estimado: {money(item.estimated_value_cents)}</div><div>Probabilidade: {item.probability??'—'}%</div><div>Fechamento previsto: {item.expected_close_date||'—'}</div><div>Origem: {item.source||'—'}</div><div>Próxima ação: {item.next_action||'—'}</div>{can&&<button className="btn" onClick={()=>setEdit(!edit)}>{edit?'Cancelar edição':'Editar oportunidade'}</button>}{edit&&<form className="stack" onSubmit={e=>{e.preventDefault();save()}}><FormFields values={values} setValues={setValues} errors={errors} creating={false} products={products.data?.data} members={members.data?.data}/><button className="btn btn-primary" disabled={busy||!values.title.trim()}>Salvar alterações</button></form>}</div>
    {canViewProposals&&<div className="panel panel-pad stack"><div className="row between"><h3>Propostas</h3>{canManageProposals&&<Link className="btn btn-sm btn-primary" to={`/${slug}/proposals/new?company_id=${item.company_id}&opportunity_id=${item.id}`}>Criar proposta</Link>}</div>{proposals.isLoading?<p className="subtle">Carregando propostas…</p>:proposals.isError?<ErrorState error={proposals.error} retry={()=>proposals.refetch()}/>:proposals.data?.data.length?proposals.data.data.map(p=><div className="list-row row between" key={p.id}><Link to={`/${slug}/proposals/${p.id}`}>{p.number} · {p.title}</Link><Badge tone={statusTone(p.status)}>{proposalLabels[p.status]}</Badge></div>):<p className="subtle">Nenhuma proposta para esta oportunidade.</p>}</div>}
    <div className="panel panel-pad"><h3>Notas</h3>{item.notes?.length?item.notes.map(n=><div className="list-row" key={n.id}><p>{n.body}</p><small className="subtle">{n.author?.name||'—'} · {date(n.created_at)}</small></div>):<p className="subtle">Sem notas.</p>}{can&&<div className="stack"><textarea className="textarea" value={note} onChange={e=>setNote(e.target.value)} aria-label="Nova nota" placeholder="Escreva uma nota"/><button className="btn" disabled={busy||!note.trim()} onClick={addNote}>Adicionar nota</button></div>}</div>
    <div className="panel panel-pad"><h3>Tarefas</h3>{item.tasks?.length?item.tasks.map(t=><div className="list-row" key={t.id}>{t.title} · {date(t.due_at)}</div>):<p className="subtle">Sem tarefas.</p>}<Link className="btn btn-sm" to={`/${slug}/tasks?opportunity_id=${item.id}`}>Ver tarefas</Link></div>
    <div className="panel panel-pad"><h3>Histórico</h3>{item.events?.length?item.events.map(e=><div className="list-row" key={e.id}>{labelize(e.type)} · <small className="subtle">{date(e.created_at)}</small></div>):<p className="subtle">Sem eventos.</p>}</div>
  </div>
}

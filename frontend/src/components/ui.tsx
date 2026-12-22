import {createContext,useContext,useEffect,useId,useRef,useState,type ComponentType,type ReactNode} from 'react'
import {ApiError,message} from '../lib/api'
import type {Page} from '../lib/types'

export function Badge({children,tone='neutral'}:{children:ReactNode;tone?:'neutral'|'success'|'warning'|'danger'|'info'}){return <span className={`badge ${tone}`}>{children}</span>}
export function DemoBadge({demo}:{demo?:boolean}){return demo?<Badge tone="warning">DEMO</Badge>:null}
export function EmptyState({text}:{text:string}){return <div className="empty">{text}</div>}
export function Skeleton(){return <div className="panel panel-pad stack">{[1,2,3,4].map(i=><div key={i} className="skeleton" style={{width:`${90-i*12}%`}}/>)}</div>}
export function ErrorState({error,retry}:{error:unknown;retry?:()=>void}){return <div className="panel error-state"><p>{message(error)}</p>{retry&&<button className="btn" onClick={retry}>Tentar novamente</button>}</div>}
export function StatCard({label,value,detail,icon:Icon,to}:{label:string;value:string|number;detail?:string;icon:ComponentType<{size?:number}>;to?:string}){const inner=<><div className="stat-icon"><Icon size={22}/></div><div><div className="subtle">{label}</div><strong>{value}</strong>{detail&&<small className="subtle">{detail}</small>}</div></>;return to?<a className="panel stat-card" href={to}>{inner}</a>:<div className="panel stat-card">{inner}</div>}
export function DataTable<T>({page,headers,render,onPage,empty='Nenhum registro encontrado.'}:{page:Page<T>|undefined;headers:string[];render:(item:T)=>ReactNode;onPage:(page:number)=>void;empty?:string}){if(!page||!page.data.length)return <div className="panel"><EmptyState text={empty}/></div>;return <div className="panel table-wrap"><table className="data-table"><thead><tr>{headers.map(h=><th key={h}>{h}</th>)}</tr></thead><tbody>{page.data.map(render)}</tbody></table><div className="table-footer"><span className="subtle">{page.meta.total} registros · Página {page.meta.current_page} de {page.meta.last_page}</span><div className="row"><button className="btn btn-sm" disabled={page.meta.current_page<=1} onClick={()=>onPage(page.meta.current_page-1)}>Anterior</button><button className="btn btn-sm" disabled={page.meta.current_page>=page.meta.last_page} onClick={()=>onPage(page.meta.current_page+1)}>Próxima</button></div></div></div>}

function DialogFrame({title,children,onClose,confirm=false}:{title:string;children:ReactNode;onClose:()=>void;confirm?:boolean}){
  const ref=useRef<HTMLDivElement>(null)
  const closeRef=useRef(onClose)
  closeRef.current=onClose
  const titleId=useId()
  useEffect(()=>{
    const previous=document.activeElement instanceof HTMLElement?document.activeElement:null
    const dialog=ref.current
    if(!dialog)return
    const focusable=()=>Array.from(dialog.querySelectorAll<HTMLElement>('a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])')).filter(el=>el.offsetParent!==null)
    ;(focusable()[0]||dialog).focus()
    const keydown=(event:KeyboardEvent)=>{
      if(event.key==='Escape'){event.preventDefault();closeRef.current();return}
      if(event.key!=='Tab')return
      const items=focusable();if(!items.length){event.preventDefault();dialog.focus();return}
      const first=items[0],last=items[items.length-1]
      if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus()}
      else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus()}
    }
    dialog.addEventListener('keydown',keydown)
    return()=>{dialog.removeEventListener('keydown',keydown);previous?.focus()}
  },[])
  return <div className="modal-backdrop" onMouseDown={e=>{if(e.target===e.currentTarget)onClose()}}><div ref={ref} className="modal" role={confirm?'alertdialog':'dialog'} aria-modal="true" aria-labelledby={titleId} tabIndex={-1}><div className="row between"><h2 id={titleId}>{title}</h2>{!confirm&&<button className="btn btn-sm" onClick={onClose} aria-label="Fechar">Fechar</button>}</div>{children}</div></div>
}
export function ConfirmDialog({title,children,confirm,onClose,working=false,workingLabel='Aguarde…',destructive=false}:{title:string;children:ReactNode;confirm:()=>void;onClose:()=>void;working?:boolean;workingLabel?:string;destructive?:boolean}){return <DialogFrame title={title} onClose={working?()=>{}:onClose} confirm><div className="subtle" style={{marginBottom:18}}>{children}</div><div className="row" style={{justifyContent:'flex-end'}}><button className="btn" disabled={working} onClick={onClose}>Cancelar</button><button className={`btn ${destructive?'btn-danger':'btn-primary'}`} disabled={working} onClick={confirm}>{working?workingLabel:'Confirmar'}</button></div></DialogFrame>}
export function Modal({title,children,onClose}:{title:string;children:ReactNode;onClose:()=>void}){return <DialogFrame title={title} onClose={onClose}>{children}</DialogFrame>}

type Toast={id:number;text:string;error:boolean};const ToastContext=createContext<(text:string,error?:boolean)=>void>(()=>{})
export function ToastProvider({children}:{children:ReactNode}){const [items,setItems]=useState<Toast[]>([]);const show=(text:string,error=false)=>{const id=Date.now()+Math.random();setItems(v=>[...v,{id,text,error}]);setTimeout(()=>setItems(v=>v.filter(x=>x.id!==id)),6000)};return <ToastContext.Provider value={show}>{children}<div className="toast-host" role="status">{items.map(t=><div className={`toast ${t.error?'error':''}`} key={t.id}>{t.text}</div>)}</div></ToastContext.Provider>}
export const useToast=()=>useContext(ToastContext)
export function useApiError(){const toast=useToast();return (error:unknown)=>{toast(message(error),true);if(error instanceof ApiError&&error.status===401)location.assign('/login')}}

// Associa os rótulos existentes aos controles, inclusive em formulários abertos dinamicamente.
export function useFieldLabels(){useEffect(()=>{let next=0;const apply=()=>{document.querySelectorAll<HTMLElement>('.field').forEach(field=>{const label=field.querySelector<HTMLLabelElement>(':scope > label');const input=field.querySelector<HTMLInputElement|HTMLSelectElement|HTMLTextAreaElement>(':scope > input, :scope > select, :scope > textarea');if(!label||!input||label.htmlFor)return;input.id ||= `lf-field-${++next}`;label.htmlFor=input.id})};apply();const observer=new MutationObserver(apply);observer.observe(document.body,{childList:true,subtree:true});return()=>observer.disconnect()},[])}

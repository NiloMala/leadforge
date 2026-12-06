import {useEffect,useRef,useState} from 'react'
import {ChevronDown,UserRound} from 'lucide-react'
import {Link} from 'react-router-dom'

export function UserMenu({name,role,onLogout,isSuperadmin=false}:{name:string;role:string;onLogout:()=>void;isSuperadmin?:boolean}){
  const [open,setOpen]=useState(false)
  const ref=useRef<HTMLDivElement>(null)
  const trigger=useRef<HTMLButtonElement>(null)
  useEffect(()=>{if(!open)return;const outside=(e:MouseEvent)=>{if(!ref.current?.contains(e.target as Node))setOpen(false)};const escape=(e:KeyboardEvent)=>{if(e.key==='Escape'){setOpen(false);trigger.current?.focus()}else if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();ref.current?.querySelector<HTMLButtonElement>('[role="menuitem"]')?.focus()}};document.addEventListener('pointerdown',outside);document.addEventListener('keydown',escape);return()=>{document.removeEventListener('pointerdown',outside);document.removeEventListener('keydown',escape)}},[open])
  return <div className="user-menu" ref={ref}><button ref={trigger} className="user-trigger" type="button" aria-expanded={open} aria-haspopup="menu" onKeyDown={e=>{if(e.key==='ArrowDown'){e.preventDefault();setOpen(true);requestAnimationFrame(()=>ref.current?.querySelector<HTMLElement>('[role="menuitem"]')?.focus())}}} onClick={()=>setOpen(v=>!v)}><UserRound size={18}/><span className="user-caption"><b>{name}</b><small>{role}</small></span><ChevronDown size={15}/></button>{open&&<div className="user-popover" role="menu"><div className="user-popover-heading">{name}<small>{role}</small></div>{isSuperadmin&&<Link role="menuitem" className="btn" to="/admin" onClick={()=>setOpen(false)}>Administração</Link>}<Link role="menuitem" className="btn" to="/conta/senha" onClick={()=>setOpen(false)}>Alterar senha</Link><button role="menuitem" className="btn" onClick={()=>{setOpen(false);onLogout()}}>Sair da conta</button></div>}</div>
}
